<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CashRegister;
use App\Models\DailyServiceEntry;
use App\Services\CashRegisterStatus;
use App\Services\PackageService;
use App\Services\TenantManager;
use App\Support\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DailyServiceEntryController extends Controller
{
    public function index(Request $request)
    {
        $query = DailyServiceEntry::with(['customer', 'professional', 'service']);

        if (($request->start_date && !$request->end_date) || (!$request->start_date && $request->end_date)) {
            return response()->json([
                'message' => 'Os parâmetros "start_date" e "end_date" devem ser informados juntos.',
                'errors' => [
                    'start_date' => 'Informe start_date e end_date juntos, ou nenhum dos dois.',
                ],
            ], 422);
        }

        if ($request->start_date && $request->end_date) {
            $errors = [];

            $startValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->start_date) === 1;
            if ($startValid) {
                [$year, $month, $day] = explode('-', $request->start_date);
                $startValid = checkdate((int) $month, (int) $day, (int) $year);
            }
            if (! $startValid) {
                $errors['start_date'] = 'Parâmetro "start_date" inválido. Use o formato YYYY-MM-DD.';
            }

            $endValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->end_date) === 1;
            if ($endValid) {
                [$year, $month, $day] = explode('-', $request->end_date);
                $endValid = checkdate((int) $month, (int) $day, (int) $year);
            }
            if (! $endValid) {
                $errors['end_date'] = 'Parâmetro "end_date" inválido. Use o formato YYYY-MM-DD.';
            }

            if ($startValid && $endValid && $request->end_date < $request->start_date) {
                $errors['end_date'] = 'A data final deve ser maior ou igual à data inicial.';
            }

            if ($errors) {
                return response()->json([
                    'message' => reset($errors),
                    'errors' => $errors,
                ], 422);
            }

            $query->whereBetween('service_date', [$request->start_date, $request->end_date]);
        } elseif ($request->date) {
            $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date) === 1;
            if ($valid) {
                [$year, $month, $day] = explode('-', $request->date);
                $valid = checkdate((int) $month, (int) $day, (int) $year);
            }
            if (! $valid) {
                $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';

                return response()->json([
                    'message' => $msg,
                    'errors' => ['date' => [$msg]],
                ], 422);
            }
            $query->where('service_date', Carbon::parse($request->date));
        } elseif ($request->today) {
            $query->where('service_date', Carbon::today());
        }

        if ($request->professional_id) {
            $query->where('professional_id', $request->professional_id);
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
            'notes' => 'nullable|string',
        ]);

        if (! empty($validated['appointment_id'])) {
            $appointment = Appointment::where('id', $validated['appointment_id'])
                ->where('organization_id', TenantManager::getTenantId())
                ->first();

            if (! $appointment || $appointment->status !== 'completed') {
                throw ValidationException::withMessages([
                    'appointment_id' => ['Apenas agendamentos concluídos podem gerar lançamento.'],
                ]);
            }

            if ($this->appointmentEntryExists($validated['appointment_id'])) {
                throw ValidationException::withMessages([
                    'appointment_id' => ['Já existe um lançamento para este agendamento.'],
                ]);
            }

            $validated['original_appointment_price'] = $appointment->service_price;
        }

        if ($validated['payment_status'] === 'paid') {
            $status = CashRegisterStatus::current();

            if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
                Log::channel('security')->warning('cash_register.write_blocked', [
                    'endpoint' => 'daily-service-entries.store',
                    'method' => 'POST',
                    'actor_id' => $request->user()->id,
                    'organization_id' => TenantManager::getTenantId(),
                    'cash_register_state' => $status['state'],
                    'cash_register_id' => $status['register']->id ?? null,
                ]);

                return response()->json([
                    'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
                    'errors' => ['cash_register' => ['Não há caixa aberto']],
                    'cash_register_state' => $status,
                ], 422);
            }

            $validated['cash_register_id'] = $status['register']->id;
        }

        $professionalAmount = round($validated['gross_amount'] * $validated['professional_percentage'] / 100, 2);
        $salonAmount = $validated['gross_amount'] - $professionalAmount;

        try {
            $entry = DB::transaction(function () use ($validated, $professionalAmount, $salonAmount) {
                $entry = DailyServiceEntry::create(array_merge($validated, [
                    'professional_amount' => $professionalAmount,
                    'salon_amount' => $salonAmount,
                ]));

                if ($entry->payment_status === 'paid' && $entry->cash_register_id) {
                    $this->adjustCashRegisterExpectedAmount(
                        (int) $entry->cash_register_id,
                        'increment',
                        (float) $salonAmount,
                    );
                }

                if ($entry->appointment_id) {
                    Appointment::where('id', $entry->appointment_id)
                        ->update(['daily_service_entry_id' => $entry->id]);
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

        $customer = $entry->customer;
        $purchase = PackageService::getActivePurchaseForCustomer($customer);

        $packageSuggestion = null;
        if ($purchase !== null && $purchase->template !== null) {
            $packageSuggestion = [
                'purchase_id' => $purchase->id,
                'template_name' => $purchase->template->name,
                'sessions_remaining' => $purchase->sessions_remaining,
            ];
        }

        $entry->load(['customer', 'professional', 'service']);
        $entry->package_suggestion = $packageSuggestion;

        return response()->json($entry, 201);
    }

    public function show(DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('view', $dailyServiceEntry);

        return $dailyServiceEntry->load(['customer', 'professional', 'service', 'cashRegister']);
    }

    public function update(Request $request, DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('update', $dailyServiceEntry);

        $wasPaid = $dailyServiceEntry->payment_status === 'paid';
        $willBePaid = $request->get('payment_status') === 'paid';

        $validated = $request->validate([
            'service_date' => 'sometimes|date',
            'gross_amount' => 'sometimes|numeric|min:0',
            'professional_percentage' => 'sometimes|numeric|min:0|max:100',
            'payment_status' => 'sometimes|in:pending,paid',
            'payment_method' => ['sometimes', 'string', Rule::in(PaymentMethod::ALL)],
            'notes' => 'nullable|string',
        ]);

        if (isset($validated['gross_amount']) || isset($validated['professional_percentage'])) {
            $grossAmount = $validated['gross_amount'] ?? $dailyServiceEntry->gross_amount;
            $percentage = $validated['professional_percentage'] ?? $dailyServiceEntry->professional_percentage;
            $validated['professional_amount'] = round($grossAmount * $percentage / 100, 2);
            $validated['salon_amount'] = $grossAmount - $validated['professional_amount'];
        }

        if (! $wasPaid && $willBePaid) {
            $status = CashRegisterStatus::current();

            if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
                Log::channel('security')->warning('cash_register.write_blocked', [
                    'endpoint' => 'daily-service-entries.update',
                    'method' => 'PUT',
                    'actor_id' => $request->user()->id,
                    'organization_id' => TenantManager::getTenantId(),
                    'cash_register_state' => $status['state'],
                    'cash_register_id' => $status['register']->id ?? null,
                ]);

                return response()->json([
                    'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
                    'errors' => ['cash_register' => ['Não há caixa aberto']],
                    'cash_register_state' => $status,
                ], 422);
            }

            $validated['cash_register_id'] = $status['register']->id;
        }

        $dailyServiceEntry->update($validated);

        return response()->json($dailyServiceEntry->load(['customer', 'professional', 'service']));
    }

    public function destroy(DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('delete', $dailyServiceEntry);

        $appointmentId = $dailyServiceEntry->appointment_id;
        $cashRegisterId = $dailyServiceEntry->cash_register_id;
        $salonAmount = (float) $dailyServiceEntry->salon_amount;
        $isPaid = $dailyServiceEntry->payment_status === 'paid';

        DB::transaction(function () use ($dailyServiceEntry, $cashRegisterId, $salonAmount, $isPaid, $appointmentId) {
            if ($cashRegisterId && $isPaid) {
                $this->adjustCashRegisterExpectedAmount(
                    $cashRegisterId,
                    'decrement',
                    $salonAmount,
                );
            }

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
    // The pre-existing `update()` already has a latent bug for `expected_amount` recompute
    // on paid entries (see ADR-003 / TechSpec Open Question 5). Deferred.

    private function adjustCashRegisterExpectedAmount(
        int $cashRegisterId,
        string $operation,
        float $amount,
    ): void {
        DB::transaction(function () use ($cashRegisterId, $operation, $amount) {
            $register = CashRegister::whereKey($cashRegisterId)
                ->where('status', CashRegister::STATE_OPEN)
                ->lockForUpdate()
                ->first();

            if (! $register) {
                return;
            }

            $delta = $operation === 'increment' ? $amount : -$amount;
            $register->expected_amount = round(((float) $register->expected_amount) + $delta, 2);
            $register->save();
        });
    }
}
