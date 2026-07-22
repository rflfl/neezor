<?php

namespace App\Listeners;

use App\Events\AppointmentCreated;
use App\Notifications\AppointmentCreatedNotification;

class NotifyAdminsOfNewAppointment
{
    public function handle(AppointmentCreated $event): void
    {
        $organization = $event->appointment->organization;

        if (! $organization) {
            return;
        }

        $admins = $organization->users()->wherePivot('role', 'admin')->get();

        foreach ($admins as $admin) {
            $admin->notify(new AppointmentCreatedNotification($event->appointment));
        }
    }
}
