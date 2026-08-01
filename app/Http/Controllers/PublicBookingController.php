<?php

namespace App\Http\Controllers;

use App\Events\AppointmentCreated;
use App\Http\Controllers\Concerns\BuildsAppointmentSnapshot;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Services\AvailabilityChecker;
use App\Services\AvailableSlotFinder;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PublicBookingController extends Controller
{
    use BuildsAppointmentSnapshot;

    public function show(string $slug)
    {
        $organization = $this->resolveOrganization($slug);

        $services = Service::where('active', true)->orderBy('name')->get(['id', 'name', 'price', 'duration_minutes']);
        $professionals = Professional::where('active', true)->orderBy('name')->get(['id', 'name']);

        return Inertia::render('PublicBooking/Show', [
            'organization' => [
                'name' => $organization->name,
                'logo_url' => $organization->logo_url,
            ],
            'services' => $services,
            'professionals' => $professionals,
        ]);
    }

    public function availability(Request $request, string $slug): JsonResponse
    {
        $this->resolveOrganization($slug);

        $validated = $request->validate([
            'professional_id' => ['required', 'integer', 'exists:professionals,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $professional = Professional::findOrFail($validated['professional_id']);
        $service = Service::findOrFail($validated['service_id']);

        $slots = (new AvailableSlotFinder)->forDate($professional, $service, $validated['date']);

        return response()->json(['slots' => $slots]);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $organization = $this->resolveOrganization($slug);

        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'professional_id' => ['required', 'integer', 'exists:professionals,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'starts_at' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'consent' => ['required', 'accepted'],
        ]);

        $professional = Professional::findOrFail($validated['professional_id']);
        $service = Service::findOrFail($validated['service_id']);

        $endsAt = Carbon::createFromFormat('H:i', $validated['starts_at'])
            ->addMinutes((int) $service->duration_minutes)
            ->format('H:i');

        $available = (new AvailabilityChecker)->isAvailable(
            $professional,
            $validated['date'],
            $validated['starts_at'],
            $endsAt,
        );

        if (! $available) {
            abort(422, 'Este horário não está mais disponível. Escolha outro.');
        }

        $appointment = DB::transaction(function () use ($validated, $service, $request) {
            $customer = Customer::where('phone', $validated['phone'])
                ->orderByDesc('created_at')
                ->first();

            if (! $customer) {
                $customer = Customer::create([
                    'name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'email' => $validated['email'] ?? null,
                ]);
            }

            $appointment = new Appointment([
                'customer_id' => $customer->id,
                'professional_id' => $validated['professional_id'],
                'service_id' => $validated['service_id'],
                'appointment_date' => $validated['date'],
                'starts_at' => $validated['starts_at'],
            ]);
            $appointment->fill($this->buildServiceSnapshot($appointment, $service, setStatus: true));
            $appointment->save();

            CustomerConsent::create([
                'customer_id' => $customer->id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'accepted_at' => now(),
            ]);

            return $appointment;
        });

        // Needed by AppointmentCreated's listeners (confirmation e-mail, admin notification), not
        // by the HTTP response below — this is a public, unauthenticated endpoint, and the
        // response must never leak an existing Customer's real name/e-mail back to whoever
        // submitted the phone number (which may not be theirs).
        $appointment->load(['customer', 'professional', 'service']);

        event(new AppointmentCreated($appointment));

        return response()->json([
            'id' => $appointment->id,
            'appointment_date' => $appointment->appointment_date->format('Y-m-d'),
            'starts_at' => $appointment->starts_at->format('H:i'),
            'ends_at' => $appointment->ends_at->format('H:i'),
            'service' => ['name' => $appointment->service->name],
            'professional' => ['name' => $appointment->professional->name],
        ], 201);
    }

    private function resolveOrganization(string $slug): Organization
    {
        $organization = Organization::where('slug', $slug)
            ->whereIn('status', ['active', 'trial'])
            ->first();

        abort_if(! $organization, 404);

        TenantManager::setCurrentTenant($organization);

        return $organization;
    }
}
