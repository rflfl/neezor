<?php

namespace Tests\Unit\Domain\Organizations;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Services\TenantManager;
use LogicException;
use PHPUnit\Framework\TestCase;

class OrganizationWriteGuardTest extends TestCase
{
    public function test_missing_tenant_aborts_before_database_work(): void
    {
        TenantManager::clearCurrentTenant();
        try {
            (new OrganizationWriteGuard)->run(1, fn () => $this->fail('Must not run'));
            $this->fail('Expected missing tenant');
        } catch (LogicException $exception) {
            $this->assertSame('organization_write_tenant_required', $exception->getMessage());
        }
    }
}
