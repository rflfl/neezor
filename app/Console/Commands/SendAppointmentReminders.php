<?php

namespace App\Console\Commands;

use App\Mail\AppointmentReminder;
use App\Models\Appointment;
use App\Multitenancy\TenantManager;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendAppointmentReminders extends Command
{
    protected $signature = 'app:send-appointment-reminders';

    protected $description = 'Send appointment reminders for tomorrow';

    public function handle(): int
    {
        $tomorrow = Carbon::tomorrow()->toDateString();

        $appointments = Appointment::with(['customer', 'professional', 'service', 'organization'])
            ->whereDate('appointment_date', $tomorrow)
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->get();

        foreach ($appointments as $appointment) {
            $customer = $appointment->customer;

            if (! $customer->email) {
                continue;
            }

            TenantManager::setCurrentTenant($appointment->organization);

            Mail::to($customer->email)->queue(new AppointmentReminder($appointment));
        }

        $this->info("Enviados {$appointments->count()} lembretes de agendamento para amanha.");

        return Command::SUCCESS;
    }
}
