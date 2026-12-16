<?php

namespace App\Services\Billing;

use App\Domain\Billing\PlanFeaturePolicy;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class PlanEntitlement
{
    public const RESOURCES = ['customers', 'professionals', 'users', 'services'];

    private ?Plan $plan;

    private ?Subscription $subscription;

    public function __construct(
        private Organization $organization,
    ) {
        $this->subscription = Subscription::where('organization_id', $organization->id)
            ->latest()
            ->first();

        if ($this->subscription) {
            $this->plan = $this->subscription->plan;
        } else {
            $this->plan = Plan::where('slug', $organization->plan)->first();
        }
    }

    public static function for(Organization $organization): self
    {
        return new self($organization);
    }

    public function canAdd(string $resource): bool
    {
        return $this->decision($resource)->allowed;
    }

    public function decision(string $resource): CapDecision
    {
        if (Auth::user()?->is_super_admin === true) {
            return CapDecision::unlimited();
        }

        $cap = $this->cap($resource);

        if ($cap === null) {
            return CapDecision::unlimited();
        }

        $used = $this->usage($resource);

        return $used < $cap
            ? CapDecision::allowed($cap, $used)
            : CapDecision::blocked($cap, $used);
    }

    public function usage(string $resource): int
    {
        $this->assertValidResource($resource);

        return match ($resource) {
            'customers' => Customer::where('organization_id', $this->organization->id)->count(),
            'professionals' => Professional::where('organization_id', $this->organization->id)->count(),
            'users' => User::whereHas('organizations', fn ($q) => $q->where('organizations.id', $this->organization->id))->count(),
            'services' => Service::where('organization_id', $this->organization->id)->count(),
        };
    }

    /**
     * Return usage for every resource in a single round-trip.
     *
     * `snapshot()` calls this once per request instead of looping over `usage()`,
     * which would issue 4 separate COUNT queries. The shape mirrors
     * `usage(string)` per-key so the controller response stays identical.
     *
     * @return array<string, int>
     */
    public function usageAll(): array
    {
        $orgId = (int) $this->organization->id;

        $row = DB::selectOne(
            'SELECT'.
            ' (SELECT COUNT(*) FROM customers WHERE organization_id = ?) AS customers,'.
            ' (SELECT COUNT(*) FROM professionals WHERE organization_id = ?) AS professionals,'.
            ' (SELECT COUNT(*) FROM users WHERE id IN (SELECT user_id FROM organization_user WHERE organization_id = ?)) AS users,'.
            ' (SELECT COUNT(*) FROM services WHERE organization_id = ?) AS services',
            [$orgId, $orgId, $orgId, $orgId]
        );

        return [
            'customers' => (int) $row->customers,
            'professionals' => (int) $row->professionals,
            'users' => (int) $row->users,
            'services' => (int) $row->services,
        ];
    }

    public function remaining(string $resource): ?int
    {
        $this->assertValidResource($resource);

        $cap = $this->cap($resource);

        if ($cap === null) {
            return null;
        }

        return max(0, $cap - $this->usage($resource));
    }

    public function cap(string $resource): ?int
    {
        $this->assertValidResource($resource);

        if ($this->plan === null) {
            return null;
        }

        $features = $this->plan->features;

        if ($features === null) {
            return null;
        }

        $value = $features->{"max_{$resource}"} ?? null;

        return PlanFeaturePolicy::cap($resource, $value);
    }

    public function plan(): ?Plan
    {
        return $this->plan;
    }

    public function subscription(): ?Subscription
    {
        return $this->subscription;
    }

    private function assertValidResource(string $resource): void
    {
        if (! in_array($resource, self::RESOURCES, true)) {
            throw new \InvalidArgumentException(
                "Unknown resource key [{$resource}]. Valid keys are: ".implode(', ', self::RESOURCES)
            );
        }
    }
}
