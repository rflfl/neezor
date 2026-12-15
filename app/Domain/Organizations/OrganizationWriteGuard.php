<?php

namespace App\Domain\Organizations;

use App\Models\Organization;
use App\Services\TenantManager;
use LogicException;

final class OrganizationWriteGuard
{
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

            return $callback($organization, $connection);
        }, 3);
    }
}
