<?php

namespace App\Domain\Billing;

final class PlanFeaturePolicy
{
    public static function cap(string $resource, mixed $value): ?int
    {
        return $resource === 'customers' || $value === null ? null : (int) $value;
    }
}
