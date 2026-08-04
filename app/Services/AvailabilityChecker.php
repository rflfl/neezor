<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use Carbon\Carbon;

class AvailabilityChecker
{
    public function isAvailable(
        Professional $professional,
        string $date,
        string $startsAt,
        string $endsAt,
        ?int $excludeAppointmentId = null,
    ): bool {
        return $this->unavailabilityReason($professional, $date, $startsAt, $endsAt, $excludeAppointmentId) === null;
    }

    public function unavailabilityReason(
        Professional $professional,
        string $date,
        string $startsAt,
        string $endsAt,
        ?int $excludeAppointmentId = null,
    ): ?string {
        $dayOfWeek = Carbon::parse($date)->dayOfWeek;

        $businessHour = BusinessHour::where('day_of_week', $dayOfWeek)->first();

        if (! $businessHour || $businessHour->is_closed) {
            return 'salon_closed';
        }

        if ($startsAt < $businessHour->opens_at->format('H:i') || $endsAt > $businessHour->closes_at->format('H:i')) {
            return 'outside_business_hours';
        }

        $isBlocked = ProfessionalTimeBlock::where('professional_id', $professional->id)
            ->whereDate('date', $date)
            ->where(function ($query) use ($startsAt, $endsAt) {
                $query->whereNull('starts_at')
                    ->orWhere(function ($q) use ($startsAt, $endsAt) {
                        $q->where('starts_at', '<', $endsAt)
                            ->where('ends_at', '>', $startsAt);
                    });
            })
            ->exists();

        if ($isBlocked) {
            return 'professional_blocked';
        }

        $isBooked = Appointment::where('professional_id', $professional->id)
            ->whereDate('appointment_date', $date)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($excludeAppointmentId, fn ($query) => $query->where('id', '!=', $excludeAppointmentId))
            ->exists();

        if ($isBooked) {
            return 'professional_booked';
        }

        return null;
    }
}
