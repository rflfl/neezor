<?php

namespace App\Enums\Billing;

enum PaymentMethod: string
{
    case PixAutomatico = 'pix_automatico';
    case Cartao = 'cartao';
    case Boleto = 'boleto';

    /**
     * Map this PaymentMethod to the Asaas `billingType` string used in
     * POST /subscriptions. Pix Automático doesn't use this endpoint — it
     * uses the dedicated /pix/automatic/authorizations flow — but the
     * method is kept for symmetry and future use.
     */
    public function asaasBillingType(): string
    {
        return match ($this) {
            self::PixAutomatico => 'PIX',
            self::Cartao => 'CREDIT_CARD',
            self::Boleto => 'BOLETO',
        };
    }

    /**
     * Short human label in pt-BR for the UI (e.g. radio buttons in
     * SubscribeModal).
     */
    public function label(): string
    {
        return match ($this) {
            self::PixAutomatico => 'Pix Automático',
            self::Cartao => 'Cartão de Crédito',
            self::Boleto => 'Boleto Bancário',
        };
    }
}
