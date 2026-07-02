<?php

namespace Tests\Unit\Services\Billing;

use App\Services\Billing\CapDecision;
use PHPUnit\Framework\TestCase;

class CapDecisionTest extends TestCase
{
    public function test_allowed_factory_populates_allowed_true_with_cap_and_used(): void
    {
        $decision = CapDecision::allowed(100, 42);

        $this->assertTrue($decision->allowed);
        $this->assertSame(100, $decision->cap);
        $this->assertSame(42, $decision->used);
    }

    public function test_blocked_factory_populates_allowed_false_with_cap_and_used(): void
    {
        $decision = CapDecision::blocked(5, 5);

        $this->assertFalse($decision->allowed);
        $this->assertSame(5, $decision->cap);
        $this->assertSame(5, $decision->used);
    }

    public function test_unlimited_factory_populates_null_cap_and_zero_used(): void
    {
        $decision = CapDecision::unlimited();

        $this->assertTrue($decision->allowed);
        $this->assertNull($decision->cap);
        $this->assertSame(0, $decision->used);
    }

    public function test_blocked_decision_always_has_int_cap_so_constructors_typecheck(): void
    {
        $decision = CapDecision::blocked(2, 2);

        $this->assertIsInt($decision->cap);
        $this->assertIsInt($decision->used);
        $this->assertNotNull($decision->cap);
    }
}
