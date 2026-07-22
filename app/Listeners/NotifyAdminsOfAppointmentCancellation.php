<?php

namespace App\Listeners;

use App\Events\AppointmentStatusUpdated;
use App\Notifications\AppointmentCancelledNotification;

class NotifyAdminsOfAppointmentCancellation
{
    public function handle(AppointmentStatusUpdated $event): void
    {
        if ($event->newStatus !== 'cancelled') {
            return;
        }

        $organization = $event->appointment->organization;

        if (! $organization) {
            return;
        }

        $admins = $organization->users()->wherePivot('role', 'admin')->get();

        foreach ($admins as $admin) {
            $admin->notify(new AppointmentCancelledNotification($event->appointment));
        }
    }
}
