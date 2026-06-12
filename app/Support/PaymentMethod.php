<?php

namespace App\Support;

final class PaymentMethod
{
    public const ALL = ['cash', 'pix', 'credit', 'debit', 'mixed'];

    public const LABELS = [
        'cash'   => 'Dinheiro',
        'pix'    => 'PIX',
        'credit' => 'Cartão de Crédito',
        'debit'  => 'Cartão de Débito',
        'mixed'  => 'Misto',
    ];

    public static function isValid(string $method): bool
    {
        return in_array($method, self::ALL, true);
    }

    public static function label(string $method): ?string
    {
        return self::LABELS[$method] ?? null;
    }
}
