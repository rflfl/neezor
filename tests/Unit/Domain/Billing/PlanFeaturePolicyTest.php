<?php

namespace Tests\Unit\Domain\Billing;

use App\Domain\Billing\PlanFeaturePolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlanFeaturePolicyTest extends TestCase
{
    public static function legacyCaps(): array
    {
        return [[0], [100], [1000], [null]];
    }

    #[DataProvider('legacyCaps')]
    public function test_customers_are_always_unlimited(?int $legacyCap): void
    {
        $this->assertNull(PlanFeaturePolicy::cap('customers', $legacyCap));
    }

    public function test_other_resource_caps_are_preserved(): void
    {
        $this->assertSame(5, PlanFeaturePolicy::cap('professionals', 5));
        $this->assertSame(3, PlanFeaturePolicy::cap('users', 3));
        $this->assertSame(20, PlanFeaturePolicy::cap('services', 20));
        $this->assertNull(PlanFeaturePolicy::cap('services', null));
    }
}
