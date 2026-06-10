<?php

namespace App\Listeners;

use App\Events\AppointmentCreated;
use App\Mail\AppointmentConfirmation;
use Illuminate\Support\Facades\Mail;

class SendAppointmentConfirmation
{
    public function handle(AppointmentCreated $event): void
    {
        $customer = $event->appointment->customer;

        if (! $customer->email) {
            return;
        }

        Mail::to($customer->email)->queue(new AppointmentConfirmation($event->appointment));
    }
}
