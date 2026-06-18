<?php

namespace App\Listeners;

use App\Events\CashRegisterOpened;
use App\Mail\CashRegisterOpened as CashRegisterOpenedMail;
use Illuminate\Support\Facades\Mail;

class SendCashRegisterOpenedNotification
{
    public function handle(CashRegisterOpened $event): void
    {
        $organization = $event->cashRegister->organization;

        if (! $organization) {
            return;
        }

        $admins = $organization->users()->wherePivot('role', 'admin')->get();

        foreach ($admins as $admin) {
            Mail::to($admin->email)->queue(new CashRegisterOpenedMail($event->cashRegister));
        }
    }
}
