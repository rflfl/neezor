<?php

namespace App\Http\Controllers\Api;

use App\Events\AppointmentCreated;
use App\Events\AppointmentStatusUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAppointmentSeriesRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Services\PackageService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        $query = Appointment::with(['customer', 'professional', 'service', 'dailyServiceEntry']);

        $hasSingleDay = $request->date || $request->today;
        $hasDateFrom = $request->date_from !== null;
        $hasDateTo = $request->date_to !== null;
        $hasRange = $hasDateFrom || $hasDateTo;

        if ($hasSingleDay && $hasRange) {
            return response()->json([
                'message' => 'Use either date/today or date_from/date_to, not both.',
                'errors' => [
                    'date' => ['Single-day filter and date range are mutually exclusive.'],
                ],
            ], 422);
        }

        if ($hasDateFrom xor $hasDateTo) {
            return response()->json([
                'message' => 'date_from and date_to must be supplied together.',
                'errors' => [
                    'date_from' => ['date_to is required when date_from is set, and vice versa.'],
                ],
            ], 422);
        }

        if ($request->date) {
            $query->whereDate('appointment_date', $request->date);
        } elseif ($request->today) {
            $query->whereDate('appointment_date', today());
        }

        if ($request->date_from && $request->date_to) {
            $query->whereDate('appointment_date', '>=', $request->date_from)
                ->whereDate('appointment_date', '<=', $request->date_to);
        }

        if ($request->professional_id) {
            $query->where('professional_id', $request->professional_id);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->package_purchase_id) {
            $query->where('package_purchase_id', $request->package_purchase_id);
        }

        $appointments = $query->orderBy('starts_at')->paginate(50);
        $appointments->getCollection()->loadSessionNumbers();
        $appointments->getCollection()->loadHasConflict();

        return $appointments;
    }

    public function store(Request $request)
    {
        $this->authorize('create', Appointment::class);

        if ($request->boolean('auto_schedule')) {
            return $this->storeSeries($request);
        }

        $tenantId = TenantManager::getTenantId();

        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id,organization_id,'.$tenantId],
            'professional_id' => ['required', 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
            'service_id' => ['required', 'integer', 'exists:services,id,organization_id,'.$tenantId],
            'appointment_date' => 'required|date',
            'starts_at' => 'required|date_format:H:i',
        ]);
        $service = Service::findOrFail($validated['service_id']);

        $appointment = new Appointment($validated);
        $appointment->fill($this->buildServiceSnapshot($appointment, $service, setStatus: true));
        $appointment->save();

        $customer = $appointment->customer;
        $purchase = PackageService::getActivePurchaseForCustomer($customer);

        $packageSuggestion = null;
        if ($purchase !== null && $purchase->template !== null) {
            $packageSuggestion = [
                'purchase_id' => $purchase->id,
                'template_name' => $purchase->template->name,
                'sessions_remaining' => $purchase->sessions_remaining,
            ];
        }

        $appointment->load(['customer', 'professional', 'service']);
        $appointment->package_suggestion = $packageSuggestion;

        event(new AppointmentCreated($appointment));

        return response()->json($appointment, 201);
    }

    public function show(Appointment $appointment)
    {
        $this->authorize('view', $appointment);

        $appointment->load(['customer', 'professional', 'service', 'dailyServiceEntry']);
        (new Collection([$appointment]))->loadSessionNumbers();
        (new Collection([$appointment]))->loadHasConflict();

        return $appointment;
    }

    public function update(Request $request, Appointment $appointment)
    {
        $this->authorize('update', $appointment);

        $tenantId = TenantManager::getTenantId();

        $validated = $request->validate([
            'customer_id' => ['sometimes', 'integer', 'exists:customers,id,organization_id,'.$tenantId],
            'professional_id' => ['sometimes', 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
            'service_id' => ['sometimes', 'integer', 'exists:services,id,organization_id,'.$tenantId],
            'appointment_date' => 'sometimes|date',
            'starts_at' => 'sometimes|date_format:H:i',
            'status' => 'sometimes|string|in:scheduled,confirmed,in_progress,completed,cancelled,no_show',
        ]);

        $oldStatus = $appointment->status;

        DB::transaction(function () use ($appointment, $validated) {
            $appointment->fill($validated);

            if (array_key_exists('service_id', $validated) || array_key_exists('starts_at', $validated)) {
                $service = Service::findOrFail($validated['service_id'] ?? $appointment->service_id);
                $appointment->fill($this->buildServiceSnapshot($appointment, $service));
            }

            $appointment->save();
        });

        if (isset($validated['status']) && $validated['status'] !== $oldStatus) {
            event(new AppointmentStatusUpdated($appointment, $oldStatus, $validated['status']));
        }

        (new Collection([$appointment]))->loadSessionNumbers();
        (new Collection([$appointment]))->loadHasConflict();

        return response()->json($appointment->load(['customer', 'professional', 'service']));
    }

    public function destroy(Appointment $appointment)
    {
        $this->authorize('delete', $appointment);
        $appointment->delete();

        return response()->json(null, 204);
    }

    private function storeSeries(Request $request)
    {
        $formRequest = StoreAppointmentSeriesRequest::createFrom($request, new StoreAppointmentSeriesRequest);
        $formRequest->setContainer(app());
        $formRequest->setRedirector(app('redirect'));
        $formRequest->validateResolved();
        $validated = $formRequest->validated();

        $service = Service::findOrFail($validated['service_id']);
        $purchase = ServicePackagePurchase::findOrFail($validated['package_purchase_id']);
        $session1Date = Carbon::parse($validated['appointment_date']);
        $startsAt = $validated['starts_at'];
        $sessionCount = (int) $purchase->sessions_total;

        if ($sessionCount <= 0) {
            throw ValidationException::withMessages([
                'package_purchase_id' => 'A compra de pacote não possui sessões totais configuradas.',
            ]);
        }

        try {
            [$sessions, $conflicts] = DB::transaction(function () use ($validated, $service, $purchase, $session1Date, $startsAt, $sessionCount) {
                $created = new Collection;

                for ($i = 1; $i <= $sessionCount; $i++) {
                    $sessionDate = $session1Date->copy()->addDays(7 * ($i - 1))->toDateString();

                    $session = new Appointment([
                        'customer_id' => $validated['customer_id'],
                        'professional_id' => $validated['professional_id'],
                        'service_id' => $validated['service_id'],
                        'appointment_date' => $sessionDate,
                        'starts_at' => $startsAt,
                        'package_purchase_id' => $purchase->id,
                        'package_session_used' => true,
                    ]);

                    $session->fill($this->buildServiceSnapshot($session, $service, setStatus: true));
                    $session->save();

                    $created->push($session);
                }

                PackageService::useSession($purchase, $created->first()->id);

                $created->loadHasConflict();

                $conflicts = $created->values()->map(function (Appointment $session, int $index) {
                    $hasConflict = (bool) $session->getAttribute('has_conflict');

                    return [
                        'session_index' => $index + 1,
                        'appointment_id' => $session->id,
                        'has_conflict' => $hasConflict,
                        'reason' => $hasConflict ? 'professional_slot_occupied' : null,
                    ];
                })->all();

                return [$created, $conflicts];
            });
        } catch (\Throwable $e) {
            Log::warning('appointment.series_creation_blocked', [
                'organization_id' => TenantManager::getTenantId(),
                'package_purchase_id' => $validated['package_purchase_id'],
                'reason' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'package_purchase_id' => $e->getMessage(),
            ]);
        }

        $conflictsCount = count(array_filter($conflicts, fn ($c) => $c['has_conflict']));

        Log::info('appointment.series_created', [
            'organization_id' => TenantManager::getTenantId(),
            'package_purchase_id' => $purchase->id,
            'appointment_count' => $sessions->count(),
            'conflicts_count' => $conflictsCount,
        ]);

        $sessions->loadSessionNumbers();
        $sessions->load(['customer', 'professional', 'service']);

        foreach ($sessions as $index => $session) {
            $conflict = $conflicts[$index] ?? null;
            $session->setAttribute('has_conflict', (bool) ($conflict['has_conflict'] ?? false));
            event(new AppointmentCreated($session));
        }

        return response()->json([
            'data' => $sessions->values(),
            'conflicts' => $conflicts,
        ], 201);
    }

    private function buildServiceSnapshot(Appointment $appointment, Service $service, bool $setStatus = false): array
    {
        $startsAt = $appointment->starts_at instanceof \DateTimeInterface
            ? Carbon::instance($appointment->starts_at)
            : Carbon::createFromFormat('H:i', $appointment->starts_at);
        $endsAt = $startsAt->copy()->addMinutes((int) $service->duration_minutes);

        $professionalAmount = round($service->price * $service->professional_percentage / 100, 2);
        $salonAmount = $service->price - $professionalAmount;

        $payload = [
            'ends_at' => $endsAt->format('H:i'),
            'service_price' => $service->price,
            'professional_percentage' => $service->professional_percentage,
            'professional_amount' => $professionalAmount,
            'salon_amount' => $salonAmount,
        ];

        if ($setStatus) {
            $payload['status'] = 'scheduled';
        }

        return $payload;
    }
}
