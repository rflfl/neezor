<?php

namespace App\Mail;

use App\Models\CashRegister;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CashRegisterClosed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly CashRegister $cashRegister
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Caixa Fechado - ' . config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.cash-register.closed',
        );
    }
}