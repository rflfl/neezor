<?php

namespace Tests\Unit\Support;

use App\Support\PaymentMethod;
use PHPUnit\Framework\TestCase;

class PaymentMethodTest extends TestCase
{
    public function test_all_values_are_unique(): void
    {
        $this->assertSame(PaymentMethod::ALL, array_unique(PaymentMethod::ALL));
    }

    public function test_labels_match_all_keys(): void
    {
        $this->assertSame(
            array_keys(PaymentMethod::LABELS),
            PaymentMethod::ALL
        );
    }

    public function test_is_valid_accepts_known_values(): void
    {
        foreach (PaymentMethod::ALL as $method) {
            $this->assertTrue(PaymentMethod::isValid($method));
        }
    }

    public function test_is_valid_rejects_unknown(): void
    {
        $this->assertFalse(PaymentMethod::isValid('card'));
        $this->assertFalse(PaymentMethod::isValid('bitcoin'));
        $this->assertFalse(PaymentMethod::isValid(''));
    }

    public function test_label_returns_pt_br_for_known_values(): void
    {
        $this->assertSame('Cartão de Crédito', PaymentMethod::label('credit'));
        $this->assertSame('Cartão de Débito', PaymentMethod::label('debit'));
        $this->assertSame('Dinheiro', PaymentMethod::label('cash'));
        $this->assertSame('PIX', PaymentMethod::label('pix'));
        $this->assertSame('Misto', PaymentMethod::label('mixed'));
    }

    public function test_label_returns_null_for_unknown(): void
    {
        $this->assertNull(PaymentMethod::label('bitcoin'));
        $this->assertNull(PaymentMethod::label('card'));
    }
}
