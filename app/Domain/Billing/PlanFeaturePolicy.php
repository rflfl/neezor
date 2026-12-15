<?php

namespace App\Domain\Billing;

final class PlanFeaturePolicy
{
    public static function normalize(?iterable $features): array
    {
        $normalized = $features === null ? [] : (is_array($features) ? $features : iterator_to_array($features));
        $normalized['max_customers'] = null;

        return $normalized;
    }

    public static function cap(string $resource, mixed $value): ?int
    {
        return $resource === 'customers' || $value === null ? null : (int) $value;
    }
}
