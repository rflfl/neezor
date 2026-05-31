<?php

namespace App\Services;

use App\Models\Organization;

class TenantManager
{
    private static ?Organization $currentTenant = null;

    public static function setCurrentTenant(Organization $tenant): void
    {
        self::$currentTenant = $tenant;
    }

    public static function getCurrentTenant(): ?Organization
    {
        return self::$currentTenant;
    }

    public static function clearCurrentTenant(): void
    {
        self::$currentTenant = null;
    }

    public static function hasTenant(): bool
    {
        return self::$currentTenant !== null;
    }

    public static function getTenantId(): ?int
    {
        return self::$currentTenant?->id;
    }
}
