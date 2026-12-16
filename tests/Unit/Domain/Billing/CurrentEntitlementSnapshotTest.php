<?php

namespace Tests\Unit\Domain\Billing;

use App\Domain\Billing\CurrentEntitlementSnapshot;
use App\Services\TenantManager;
use LogicException;
use PHPUnit\Framework\TestCase;

class CurrentEntitlementSnapshotTest extends TestCase
{
    public function test_capture_requires_guard_before_any_database_read(): void
    {
        TenantManager::clearCurrentTenant();
        try {
            CurrentEntitlementSnapshot::capture(1);
            $this->fail('Expected guard rejection');
        } catch (LogicException $exception) {
            $this->assertSame('entitlement_snapshot_requires_guard', $exception->getMessage());
        }
    }
}
