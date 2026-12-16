<?php

namespace App\Domain\Organizations;

use App\Models\Organization;
use App\Services\TenantManager;
use LogicException;

final class OrganizationWriteGuard
{
    private static array $active = [];

    public static function isActive(int $organizationId): bool
    {
        $tenant = TenantManager::getCurrentTenant();
        if ($tenant === null || (int) $tenant->id !== $organizationId) {
            return false;
        }
        $connection = $tenant->getConnection();

        return $connection->transactionLevel() > 0 && (self::$active[spl_object_id($connection).':'.$organizationId] ?? 0) > 0;
    }

    /** Trusted internal writers (signup/admin/commands) already have an authorized organization. */
    public function runForOrganization(Organization $organization, callable $callback): mixed
    {
        $previous = TenantManager::getCurrentTenant();
        TenantManager::setCurrentTenant($organization);
        try {
            return $this->run((int) $organization->id, $callback);
        } finally {
            if ($previous !== null) {
                TenantManager::setCurrentTenant($previous);
            } else {
                TenantManager::clearCurrentTenant();
            }
        }
    }

    public function run(int $organizationId, callable $callback): mixed
    {
        $tenant = TenantManager::getCurrentTenant();
        if ($tenant === null || (int) $tenant->id !== $organizationId) {
            throw new LogicException('organization_write_tenant_required');
        }
        $connection = $tenant->getConnection();

        return $connection->transaction(function () use ($organizationId, $callback, $connection) {
            $connection->table('organizations')->where('id', $organizationId)->update(['id' => $connection->raw('id')]);
            $organization = Organization::on($connection->getName())->findOrFail($organizationId);

            $key = spl_object_id($connection).':'.$organizationId;
            self::$active[$key] = (self::$active[$key] ?? 0) + 1;
            try {
                return $callback($organization, $connection);
            } finally {
                if (--self::$active[$key] === 0) {
                    unset(self::$active[$key]);
                }
            }
        }, 3);
    }
}
