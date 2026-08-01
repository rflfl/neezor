<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Appointment;
use App\Models\Service;
use Carbon\Carbon;

trait BuildsAppointmentSnapshot
{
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
