<?php

namespace App\Domain\Billing;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Subscription;
use App\Services\TenantManager;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use LogicException;

final class CurrentEntitlementSnapshot
{
    private function __construct(
        public readonly Organization $organization,
        public readonly ?Subscription $subscription,
        public readonly ?Plan $plan,
        public readonly array $plans,
        private readonly Connection $connection,
    ) {}

    /** Call only inside OrganizationWriteGuard, before reading an import or catalog. */
    public static function capture(int $organizationId, array $additionalPlanIds = []): self
    {
        if (! OrganizationWriteGuard::isActive($organizationId)) {
            throw new LogicException('entitlement_snapshot_requires_guard');
        }
        $connection = TenantManager::getCurrentTenant()->getConnection();
        $name = $connection->getName();
        $organization = Organization::on($name)->findOrFail($organizationId);
        $subscription = Subscription::on($name)->where('organization_id', $organizationId)->latest('id')->lockForUpdate()->first();
        $ids = $additionalPlanIds;
        if ($subscription !== null) {
            $ids[] = $subscription->plan_id;
            if ($subscription->scheduled_plan_id !== null) {
                $ids[] = $subscription->scheduled_plan_id;
            }
        }
        $plans = Plan::on($name)->where(function ($query) use ($ids, $subscription, $organization) {
            $query->whereIn('id', array_unique($ids));
            if ($subscription === null) {
                // A negative fallback lookup is also a locking read.
                $query->orWhere('slug', $organization->plan);
            }
        })->orderBy('id')->sharedLock()->get();
        $plan = $subscription !== null ? $plans->firstWhere('id', $subscription->plan_id) : $plans->firstWhere('slug', $organization->plan);

        return new self($organization, $subscription, $plan, $plans->keyBy('id')->all(), $connection);
    }

    public function cap(string $resource): ?int
    {
        $this->assertResource($resource);

        return PlanFeaturePolicy::cap($resource, $this->plan?->features?->{'max_'.$resource} ?? null);
    }

    public function usage(string $resource): int
    {
        $this->assertResource($resource);
        $organizationId = $this->organization->id;
        if ($resource === 'users') {
            return $this->connection->table('organization_user')->where('organization_id', $organizationId)->count();
        }
        $model = match ($resource) {
            'customers' => Customer::class,
            'professionals' => Professional::class,
            'services' => Service::class,
        };

        return $model::on($this->connection->getName())->where('organization_id', $organizationId)->count();
    }

    private function assertResource(string $resource): void
    {
        if (! in_array($resource, ['customers', 'professionals', 'users', 'services'], true)) {
            throw new InvalidArgumentException('unknown_entitlement_resource');
        }
    }
}
