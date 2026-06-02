<?php

namespace App\Mail;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AppointmentStatusNotification extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Appointment $appointment,
        public readonly string $oldStatus,
        public readonly string $newStatus
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.appointment.status-notification',
        );
    }

    private function subjectLine(): string
    {
        return match ($this->newStatus) {
            'confirmed' => 'Agendamento Confirmado - ' . config('app.name'),
            'cancelled' => 'Agendamento Cancelado - ' . config('app.name'),
            'no_show' => 'Agendamento Não Compareceu - ' . config('app.name'),
            default => 'Atualização de Agendamento - ' . config('app.name'),
        };
    }
}