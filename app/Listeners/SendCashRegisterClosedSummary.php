<?php

namespace App\Listeners;

use App\Events\CashRegisterClosed;
use App\Mail\CashRegisterClosed as CashRegisterClosedMail;
use Illuminate\Support\Facades\Mail;

class SendCashRegisterClosedSummary
{
    public function handle(CashRegisterClosed $event): void
    {
        $organization = $event->cashRegister->organization;

        if (! $organization) {
            return;
        }

        $admins = $organization->users()->wherePivot('role', 'admin')->get();

        foreach ($admins as $admin) {
            Mail::to($admin->email)->queue(new CashRegisterClosedMail($event->cashRegister));
        }
    }
}
