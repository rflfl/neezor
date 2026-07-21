<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Notification;

class AppointmentCancelledNotification extends Notification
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
            'title' => 'Agendamento cancelado',
            'message' => sprintf(
                '%s de %s com %s foi cancelado',
                $this->appointment->service?->name ?? 'Serviço',
                $this->appointment->customer?->name ?? 'cliente',
                $this->appointment->professional?->name ?? 'profissional'
            ),
            'url' => '/agenda?date='.$this->appointment->appointment_date->format('Y-m-d'),
        ];
    }
}
