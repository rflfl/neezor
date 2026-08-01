<?php

namespace App\Http\Controllers\Api;

use App\Events\AppointmentCreated;
use App\Events\AppointmentStatusUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAppointmentWithSessionsRequest;
use App\Models\Appointment;
use App\Models\Service;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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

        if ($request->customer_id) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->series_id) {
            $query->where('series_id', $request->series_id);
        }

        $appointments = $query->orderBy('starts_at')->paginate(50);
        $appointments->getCollection()->loadSessionNumbers();
        $appointments->getCollection()->loadHasConflict();
        $appointments->getCollection()->loadAvailability();

        return $appointments;
    }

    public function store(StoreAppointmentWithSessionsRequest $request)
    {
        $this->authorize('create', Appointment::class);

        $validated = $request->validated();
        $sessionsCount = (int) ($validated['sessions_count'] ?? 1);

        if ($sessionsCount === 1) {
            return $this->storeSingle($request, $validated);
        }

        return $this->storeSeries($validated, $sessionsCount);
    }

    public function show(Appointment $appointment)
    {
        $this->authorize('view', $appointment);

        $appointment->load(['customer', 'professional', 'service', 'dailyServiceEntry']);
        (new Collection([$appointment]))->loadSessionNumbers();
        (new Collection([$appointment]))->loadHasConflict();
        (new Collection([$appointment]))->loadAvailability();

        return $appointment;
    }

    public function update(StoreAppointmentWithSessionsRequest $request, Appointment $appointment)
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
            'notes' => 'nullable|string',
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
        (new Collection([$appointment]))->loadAvailability();

        return response()->json($appointment->load(['customer', 'professional', 'service']));
    }

    public function destroy(Appointment $appointment)
    {
        $this->authorize('delete', $appointment);
        $appointment->delete();

        return response()->json(null, 204);
    }

    private function storeSingle(StoreAppointmentWithSessionsRequest $request, array $validated)
    {
        $service = Service::findOrFail($validated['service_id']);

        $appointment = new Appointment($validated);
        $appointment->fill($this->buildServiceSnapshot($appointment, $service, setStatus: true));
        $appointment->save();

        $appointment->load(['customer', 'professional', 'service']);

        event(new AppointmentCreated($appointment));

        return response()->json($appointment, 201);
    }

    private function storeSeries(array $validated, int $sessionsCount)
    {
        $service = Service::findOrFail($validated['service_id']);
        $seriesId = (string) Str::orderedUuid();
        $startDate = Carbon::parse($validated['appointment_date']);
        $startsAt = $validated['starts_at'];

        try {
            [$sessions, $conflicts] = DB::transaction(function () use ($validated, $service, $seriesId, $startDate, $startsAt, $sessionsCount) {
                $created = new Collection;

                for ($i = 1; $i <= $sessionsCount; $i++) {
                    $sessionDate = $startDate->copy()->addDays(7 * ($i - 1))->toDateString();

                    $session = new Appointment([
                        'customer_id' => $validated['customer_id'],
                        'professional_id' => $validated['professional_id'],
                        'service_id' => $validated['service_id'],
                        'appointment_date' => $sessionDate,
                        'starts_at' => $startsAt,
                        'series_id' => $seriesId,
                    ]);

                    $session->fill($this->buildServiceSnapshot($session, $service, setStatus: true));
                    $session->save();

                    $created->push($session);
                }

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
            Log::warning('appointment.series_creation_failed', [
                'organization_id' => TenantManager::getTenantId(),
                'series_id' => $seriesId,
                'reason' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'series' => $e->getMessage(),
            ]);
        }

        $conflictsCount = count(array_filter($conflicts, fn ($c) => $c['has_conflict']));

        Log::info('appointment.series_created', [
            'organization_id' => TenantManager::getTenantId(),
            'series_id' => $seriesId,
            'appointment_count' => $sessions->count(),
            'conflicts_count' => $conflictsCount,
        ]);

        $sessions->loadSessionNumbers();
        $sessions->loadAvailability();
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
