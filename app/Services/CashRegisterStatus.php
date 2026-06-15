<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Services\TenantManager;
use Carbon\Carbon;

class CashRegisterStatus
{
    public const STATE_OPEN = 'open';
    public const STATE_CLOSED = 'closed';
    public const STATE_STALE = 'stale';

    public const BUSINESS_DAY_BOUNDARY_HOUR = 3;

    public static function current(): array
    {
        $tenant = TenantManager::getCurrentTenant();

        if (!$tenant) {
            return ['state' => self::STATE_CLOSED];
        }

        $today = self::currentBusinessDay();

        $current = CashRegister::where('status', CashRegister::STATE_OPEN)
            ->whereDate('open_date', $today)
            ->with('openedBy:id,name')
            ->orderByDesc('open_date')
            ->orderByDesc('id')
            ->first();

        if ($current) {
            return ['state' => self::STATE_OPEN, 'register' => $current];
        }

        $stale = CashRegister::where('status', CashRegister::STATE_OPEN)
            ->whereDate('open_date', '<', $today)
            ->with('openedBy:id,name')
            ->orderByDesc('open_date')
            ->orderByDesc('id')
            ->first();

        if ($stale) {
            return ['state' => self::STATE_STALE, 'register' => $stale];
        }

        return ['state' => self::STATE_CLOSED];
    }

    public static function stale(): \Illuminate\Database\Eloquent\Collection
    {
        $tenant = TenantManager::getCurrentTenant();

        if (!$tenant) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        $today = self::currentBusinessDay();

        return CashRegister::where('status', self::STATE_OPEN)
            ->whereDate('open_date', '<', $today)
            ->with('openedBy:id,name')
            ->orderBy('open_date', 'desc')
            ->get();
    }

    public static function currentBusinessDay(): string
    {
        $now = Carbon::now();
        $boundary = $now->copy()->setTime(self::BUSINESS_DAY_BOUNDARY_HOUR, 0);

        if ($now->lt($boundary)) {
            return $boundary->subDay()->toDateString();
        }

        return $boundary->toDateString();
    }
}
