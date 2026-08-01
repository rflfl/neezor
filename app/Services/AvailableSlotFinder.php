<?php

namespace App\Services;

use App\Models\BusinessHour;
use App\Models\Professional;
use App\Models\Service;
use Carbon\Carbon;

class AvailableSlotFinder
{
    public function __construct(
        private readonly AvailabilityChecker $availabilityChecker = new AvailabilityChecker,
    ) {}

    public function forDate(Professional $professional, Service $service, string $date): array
    {
        $dayOfWeek = Carbon::parse($date)->dayOfWeek;

        $businessHour = BusinessHour::where('day_of_week', $dayOfWeek)->first();

        if (! $businessHour || $businessHour->is_closed) {
            return [];
        }

        $opensAt = Carbon::createFromFormat('H:i', $businessHour->opens_at->format('H:i'));
        $closesAt = $businessHour->closes_at->format('H:i');
        $durationMinutes = (int) $service->duration_minutes;

        $slots = [];
        $candidateStart = $opensAt->copy();

        while (true) {
            $candidateEnd = $candidateStart->copy()->addMinutes($durationMinutes);

            if ($candidateEnd->format('H:i') > $closesAt) {
                break;
            }

            if ($this->availabilityChecker->isAvailable($professional, $date, $candidateStart->format('H:i'), $candidateEnd->format('H:i'))) {
                $slots[] = $candidateStart->format('H:i');
            }

            $candidateStart->addMinutes($durationMinutes);
        }

        return $slots;
    }
}
