<?php

namespace App\Listeners;

use App\Events\AppointmentStatusUpdated;
use App\Mail\AppointmentStatusNotification;
use Illuminate\Support\Facades\Mail;

class SendAppointmentStatusNotification
{
    public function handle(AppointmentStatusUpdated $event): void
    {
        $customer = $event->appointment->customer;

        if (! $customer->email) {
            return;
        }

        $shouldNotify = in_array($event->newStatus, ['confirmed', 'cancelled', 'no_show']);

        if (! $shouldNotify) {
            return;
        }

        Mail::to($customer->email)->queue(new AppointmentStatusNotification($event->appointment, $event->oldStatus, $event->newStatus));
    }
}
