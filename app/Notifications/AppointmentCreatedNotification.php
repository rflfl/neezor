<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Notification;

class AppointmentCreatedNotification extends Notification
{
    public function __construct(
        public readonly Appointment $appointment
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Novo agendamento',
            'message' => sprintf(
                '%s agendado para %s com %s',
                $this->appointment->service?->name ?? 'Serviço',
                $this->appointment->customer?->name ?? 'cliente',
                $this->appointment->professional?->name ?? 'profissional'
            ),
            'url' => '/agenda?date='.$this->appointment->appointment_date->format('Y-m-d'),
        ];
    }
}
