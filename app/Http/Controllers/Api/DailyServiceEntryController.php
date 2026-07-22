<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DailyServiceEntry;
use App\Services\LoyaltyPointService;
use App\Services\TenantManager;
use App\Support\DateRange;
use App\Support\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DailyServiceEntryController extends Controller
{
    public function __construct(private LoyaltyPointService $loyaltyService) {}

    public function index(Request $request)
    {
        $query = DailyServiceEntry::with(['customer', 'professional', 'service']);

        if ($request->start_date || $request->end_date) {
            [$startDate, $endDate] = DateRange::parseOrFail($request);
            $query->whereBetween('service_date', [$startDate, $endDate]);
        } elseif ($request->date) {
            $query->where('service_date', DateRange::parseSingleOrFail('date', $request->date));
        } elseif ($request->today) {
            $query->where('service_date', Carbon::today());
        }

        if ($request->professional_id) {
            $query->where('professional_id', $request->professional_id);
        }

        if ($request->customer_id) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->payment_status) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->payment_method && PaymentMethod::isValid($request->payment_method)) {
            $query->where('payment_method', $request->payment_method);
        }

        return $query->orderBy('created_at', 'desc')->paginate(50);
    }

    public function store(Request $request)
    {
        $this->authorize('create', DailyServiceEntry::class);

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'professional_id' => 'required|exists:professionals,id',
            'service_id' => 'required|exists:services,id',
            'appointment_id' => [
                'nullable',
                'integer',
                'exists:appointments,id,organization_id,'.TenantManager::getTenantId(),
            ],
            'service_date' => 'required|date',
            'gross_amount' => 'required|numeric|min:0',
            'professional_percentage' => 'required|numeric|min:0|max:100',
            'payment_status' => 'sometimes|in:pending,paid',
            'payment_method' => ['sometimes', 'string', Rule::in(PaymentMethod::ALL)],
            'loyalty_points_redeemed' => 'sometimes|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $loyaltyPointsRedeemed = $validated['loyalty_points_redeemed'] ?? null;
        unset($validated['loyalty_points_redeemed']);

        if (! empty($validated['appointment_id'])) {
            $appointment = Appointment::where('id', $validated['appointment_id'])
                ->where('organization_id', TenantManager::getTenantId())
                ->first();

            if (! $appointment || $appointment->status !== 'completed') {
                throw ValidationException::withMessages([
                    'appointment_id' => ['Apenas agendamentos concluídos podem gerar lançamento.'],
                ]);
            }

            if ($appointment->series_id && ! $appointment->is_first_session) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['Apenas a primeira sessão da série pode gerar lançamento.'],
                ]);
            }

            if ($this->appointmentEntryExists($validated['appointment_id'])) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['Já existe um lançamento para este agendamento.'],
                ]);
            }

            $validated['original_appointment_price'] = $appointment->service_price;

            if ($appointment->series_id) {
                $sessionsTotal = (int) Appointment::where('series_id', $appointment->series_id)
                    ->whereNull('deleted_at')
                    ->count();
                $validated['gross_amount'] = round($sessionsTotal * (float) $appointment->service_price, 2);
            }
        }

        $professionalAmount = round($validated['gross_amount'] * $validated['professional_percentage'] / 100, 2);
        $salonAmount = $validated['gross_amount'] - $professionalAmount;

        try {
            $entry = DB::transaction(function () use ($validated, $professionalAmount, $salonAmount, $loyaltyPointsRedeemed) {
                $entry = DailyServiceEntry::create(array_merge($validated, [
                    'professional_amount' => $professionalAmount,
                    'salon_amount' => $salonAmount,
                ]));

                if ($entry->appointment_id) {
                    Appointment::where('id', $entry->appointment_id)
                        ->update(['daily_service_entry_id' => $entry->id]);
                }

                if ($loyaltyPointsRedeemed) {
                    $this->loyaltyService->redeem($entry, $loyaltyPointsRedeemed);

                    $commissionBase = $entry->original_amount ?? $entry->gross_amount;
                    $entry->professional_amount = round($commissionBase * $entry->professional_percentage / 100, 2);
                    $entry->salon_amount = $entry->gross_amount - $entry->professional_amount;
                    $entry->save();
                }

                if ($entry->payment_status === 'paid') {
                    $this->loyaltyService->earn($entry);
                }

                return $entry;
            });
        } catch (QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? null;
            $driverCode = $e->errorInfo[1] ?? null;
            $isUniqueViolation = $sqlState === '23000' && in_array($driverCode, [1062, 19, 23505], true);
            $messageMentionsAppointmentId = str_contains($e->getMessage(), 'appointment_id')
                && (str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'unique'));

            if ($isUniqueViolation && $messageMentionsAppointmentId) {
                return response()->json([
                    'message' => 'Já existe um lançamento para este agendamento.',
                    'errors' => ['appointment_id' => ['Já existe um lançamento para este agendamento.']],
                ], 422);
            }

            throw $e;
        }

        if ($entry->appointment_id) {
            Log::info('daily_service_entry.created_from_appointment', [
                'entry_id' => $entry->id,
                'appointment_id' => $entry->appointment_id,
                'actor_id' => $request->user()->id,
                'organization_id' => TenantManager::getTenantId(),
                'original_appointment_price' => $entry->original_appointment_price,
                'gross_amount' => $entry->gross_amount,
                'payment_status' => $entry->payment_status,
            ]);
        }

        $entry->load(['customer', 'professional', 'service']);

        return response()->json($entry, 201);
    }

    public function show(DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('view', $dailyServiceEntry);

        return $dailyServiceEntry->load(['customer', 'professional', 'service']);
    }

    public function update(Request $request, DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('update', $dailyServiceEntry);

        $validated = $request->validate([
            'service_date' => 'sometimes|date',
            'gross_amount' => 'sometimes|numeric|min:0',
            'professional_percentage' => 'sometimes|numeric|min:0|max:100',
            'payment_status' => 'sometimes|in:pending,paid',
            'payment_method' => ['sometimes', 'string', Rule::in(PaymentMethod::ALL)],
            'loyalty_points_redeemed' => 'sometimes|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        $loyaltyPointsRedeemed = $validated['loyalty_points_redeemed'] ?? null;
        unset($validated['loyalty_points_redeemed']);

        if (isset($validated['gross_amount']) || isset($validated['professional_percentage'])) {
            $grossAmount = $validated['gross_amount'] ?? $dailyServiceEntry->gross_amount;
            $percentage = $validated['professional_percentage'] ?? $dailyServiceEntry->professional_percentage;
            $validated['professional_amount'] = round($grossAmount * $percentage / 100, 2);
            $validated['salon_amount'] = $grossAmount - $validated['professional_amount'];
        }

        $oldPaymentStatus = $dailyServiceEntry->payment_status;
        $oldGrossAmount = (float) $dailyServiceEntry->gross_amount;

        DB::transaction(function () use ($validated, $dailyServiceEntry, $loyaltyPointsRedeemed, $oldPaymentStatus, $oldGrossAmount) {
            $dailyServiceEntry->update($validated);

            if ($loyaltyPointsRedeemed) {
                $this->loyaltyService->redeem($dailyServiceEntry, $loyaltyPointsRedeemed);

                $commissionBase = $dailyServiceEntry->original_amount ?? $dailyServiceEntry->gross_amount;
                $dailyServiceEntry->professional_amount = round($commissionBase * $dailyServiceEntry->professional_percentage / 100, 2);
                $dailyServiceEntry->salon_amount = $dailyServiceEntry->gross_amount - $dailyServiceEntry->professional_amount;
                $dailyServiceEntry->save();
            }

            $newPaymentStatus = $dailyServiceEntry->payment_status;
            $newGrossAmount = (float) $dailyServiceEntry->gross_amount;

            if ($oldPaymentStatus !== 'paid' && $newPaymentStatus === 'paid') {
                $this->loyaltyService->earn($dailyServiceEntry);
            } elseif ($oldPaymentStatus === 'paid' && $newPaymentStatus !== 'paid') {
                $this->loyaltyService->reverseForEntry($dailyServiceEntry);
            } elseif ($oldPaymentStatus === 'paid' && $newPaymentStatus === 'paid' && $newGrossAmount !== $oldGrossAmount) {
                $this->loyaltyService->adjustEarnedDelta($dailyServiceEntry);
            }
        });

        return response()->json($dailyServiceEntry->load(['customer', 'professional', 'service']));
    }

    public function destroy(DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('delete', $dailyServiceEntry);

        $appointmentId = $dailyServiceEntry->appointment_id;

        DB::transaction(function () use ($dailyServiceEntry, $appointmentId) {
            $this->loyaltyService->reverseForEntry($dailyServiceEntry);

            $dailyServiceEntry->delete();

            if ($appointmentId !== null) {
                Appointment::where('id', $appointmentId)
                    ->update(['daily_service_entry_id' => null]);
            }
        });

        return response()->json(null, 204);
    }

    protected function appointmentEntryExists(int $appointmentId): bool
    {
        return DailyServiceEntry::where('appointment_id', $appointmentId)->exists();
    }

    // TODO: Phase 2 — extend `update()` with `appointment_id` support (parity with `store()`).
}
