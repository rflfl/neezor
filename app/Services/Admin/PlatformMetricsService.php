<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PlatformMetricsService
{
    private const CUSTOM_KEYS_CACHE = 'admin.metrics.custom_keys';

    /**
     * Cap on the number of distinct custom range keys retained. The list
     * is a sliding window — older entries age out automatically as new
     * ones are appended. Combined with the TTL on the cache entry,
     * this bounds both the in-memory size and the staleness window.
     */
    private const CUSTOM_KEYS_MAX = 100;

    /**
     * TTL on the custom-keys list. A value of one hour matches the
     * per-range cache TTL and keeps the list from growing unbounded
     * under hostile free-form `range` query parameters.
     */
    private const CUSTOM_KEYS_TTL_SECONDS = 3600;

    /**
     * Number of recent plan-change rows surfaced on the platform dashboard.
     * Matches the PRD F7 "recent plan changes" widget cap.
     */
    private const RECENT_PLAN_CHANGES_LIMIT = 10;

    /**
     * Number of pending-collection rows surfaced on the platform dashboard.
     * Matches the PRD F7 "Cobranças pendentes" tile preview cap.
     */
    private const COLLECTIONS_PREVIEW_LIMIT = 5;

    public function snapshot(string $range): array
    {
        $rangeKey = $this->normalizeRange($range);

        if (! in_array($range, ['7d', '30d', '90d'], true)) {
            $this->rememberCustomKey($rangeKey);
        }

        return Cache::remember('admin.metrics.'.$rangeKey, 60, function () use ($range) {
            $startDate = $this->parseRange($range);

            return [
                'kpis' => $this->computeKpis($startDate),
                'mrr' => $this->computeMrr(),
                'acquisition_chart' => $this->computeAcquisitionChart($startDate),
                'per_tenant' => $this->computePerTenantHealth($startDate),
                'least_active' => $this->computeLeastActiveTenants(),
                'recent_plan_changes' => $this->computeRecentPlanChanges(),
                'collections_preview' => $this->computeCollectionsPreview(),
            ];
        });
    }

    public function invalidate(): void
    {
        $knownKeys = ['7d', '30d', '90d'];

        // Read+clear the custom keys list under a short-lived lock so
        // a concurrent snapshot() cannot append to a list we are about
        // to drop (Issue 005: race on admin.metrics.custom_keys).
        $customKeys = $this->withCustomKeysLock(function () {
            $current = Cache::get(self::CUSTOM_KEYS_CACHE, []);
            Cache::forget(self::CUSTOM_KEYS_CACHE);

            return $current;
        });

        foreach (array_merge($knownKeys, $customKeys) as $key) {
            Cache::forget('admin.metrics.'.$key);
        }
    }

    /**
     * Append a custom range key to the tracking list under a lock,
     * bounded by CUSTOM_KEYS_MAX and CUSTOM_KEYS_TTL_SECONDS.
     */
    private function rememberCustomKey(string $rangeKey): void
    {
        $this->withCustomKeysLock(function () use ($rangeKey) {
            $customKeys = Cache::get(self::CUSTOM_KEYS_CACHE, []);

            if (in_array($rangeKey, $customKeys, true)) {
                return;
            }

            // Sliding window — keep the last CUSTOM_KEYS_MAX entries.
            $customKeys = array_slice([...$customKeys, $rangeKey], -self::CUSTOM_KEYS_MAX);

            Cache::put(self::CUSTOM_KEYS_CACHE, $customKeys, self::CUSTOM_KEYS_TTL_SECONDS);
        });
    }

    /**
     * Run a callback under a short-lived cache lock so the read-modify-
     * write on the custom-keys list is atomic across concurrent
     * snapshot() and invalidate() calls.
     */
    private function withCustomKeysLock(callable $callback): mixed
    {
        $lock = Cache::lock(self::CUSTOM_KEYS_CACHE.'.lock', 5);

        return $lock->block(5, $callback);
    }

    private function normalizeRange(string $range): string
    {
        if (in_array($range, ['7d', '30d', '90d'], true)) {
            return $range;
        }

        return str_replace(',', '_', $range);
    }

    private function parseRange(string $range): Carbon
    {
        return match ($range) {
            '7d' => now()->subDays(7),
            '90d' => now()->subDays(90),
            default => now()->subDays(30),
        };
    }

    private function computeKpis(Carbon $startDate): array
    {
        $totalActive = Organization::where('status', 'active')->count();
        $totalTrial = Organization::where('status', 'trial')->count();
        $totalSuspended = Organization::where('status', 'suspended')->count();
        $totalTenants = Organization::count();

        $newSignups = Organization::where('created_at', '>=', $startDate)->count();

        $totalNonSuspended = Organization::whereIn('status', ['active', 'trial'])->count();
        $conversionRate = $totalNonSuspended > 0
            ? round(($totalActive / $totalNonSuspended) * 100, 1)
            : 0.0;

        $churned = Organization::where('status', 'suspended')
            ->where('updated_at', '>=', $startDate)
            ->count();

        return [
            'total_tenants' => $totalTenants,
            'total_active_tenants' => $totalActive,
            'total_trial_tenants' => $totalTrial,
            'total_suspended_tenants' => $totalSuspended,
            'new_signups' => $newSignups,
            'trial_to_paid_conversion_rate' => $conversionRate,
            'churned_tenants' => $churned,
        ];
    }

    private function computeMrr(): array
    {
        $byPlan = DB::table('subscriptions')
            ->join('plans', 'subscriptions.plan_id', '=', 'plans.id')
            ->whereIn('subscriptions.status', ['trialing', 'active'])
            ->selectRaw('plans.name, plans.slug, COUNT(*) as count, SUM(COALESCE(subscriptions.price_cents, plans.price_cents)) as total_cents')
            ->groupBy('plans.name', 'plans.slug')
            ->orderBy('total_cents', 'desc')
            ->get()
            ->toArray();

        $totalCents = array_sum(array_column($byPlan, 'total_cents'));

        $recentChanges = DB::table('audit_logs')
            ->where('action', 'tenant.change_plan')
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        return [
            'total_mrr_cents' => (int) $totalCents,
            'total_mrr' => round($totalCents / 100, 2),
            'by_plan' => $byPlan,
            'plan_changes_last_30d' => $recentChanges,
        ];
    }

    private function computeAcquisitionChart(Carbon $startDate): array
    {
        $rows = Organization::where('created_at', '>=', $startDate)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('date')
            ->get();

        $labels = [];
        $values = [];

        $current = $startDate->copy();
        $end = now()->endOfDay();

        $dataMap = $rows->keyBy('date');

        while ($current->lte($end)) {
            $dateStr = $current->format('Y-m-d');
            $labels[] = $dateStr;
            $values[] = (int) ($dataMap->get($dateStr)?->count ?? 0);
            $current->addDay();
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    private function computePerTenantHealth(Carbon $startDate): array
    {
        $startDateStr = $startDate->format('Y-m-d');

        $tenants = Organization::select('organizations.*')
            ->withCount('customers')
            ->selectSub(
                DB::table('daily_service_entries')
                    ->whereColumn('daily_service_entries.organization_id', 'organizations.id')
                    ->where('service_date', '>=', $startDateStr)
                    ->selectRaw('COUNT(*)'),
                'services_performed'
            )
            ->selectSub(
                DB::table('cash_transactions')
                    ->whereColumn('cash_transactions.organization_id', 'organizations.id')
                    ->where('created_at', '>=', $startDate)
                    ->selectRaw('COUNT(*)'),
                'transactions_logged'
            )
            ->selectSub(
                DB::table('users')
                    ->join('organization_user', 'users.id', '=', 'organization_user.user_id')
                    ->whereColumn('organization_user.organization_id', 'organizations.id')
                    ->selectRaw('MAX(users.created_at)'),
                'latest_user_created_at'
            )
            ->selectSub(
                DB::table('daily_service_entries')
                    ->whereColumn('daily_service_entries.organization_id', 'organizations.id')
                    ->selectRaw('MAX(created_at)'),
                'last_activity'
            )
            ->get();

        return $tenants->map(function ($tenant) {
            return [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'plan' => $tenant->plan,
                'status' => $tenant->status,
                'customers_count' => (int) $tenant->customers_count,
                'services_performed' => (int) ($tenant->services_performed ?? 0),
                'transactions_logged' => (int) ($tenant->transactions_logged ?? 0),
                'latest_user_created_at' => $tenant->latest_user_created_at,
                'last_activity' => $tenant->last_activity,
            ];
        })->toArray();
    }

    private function computeLeastActiveTenants(): array
    {
        $tenants = Organization::where('status', '!=', 'suspended')
            ->select('organizations.*')
            ->selectSub(
                DB::table('daily_service_entries')
                    ->whereColumn('daily_service_entries.organization_id', 'organizations.id')
                    ->selectRaw('MAX(created_at)'),
                'last_activity'
            )
            ->orderBy('last_activity', 'asc')
            ->limit(10)
            ->get();

        return $tenants->map(function ($tenant) {
            return [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'plan' => $tenant->plan,
                'status' => $tenant->status,
                'last_activity' => $tenant->last_activity,
            ];
        })->toArray();
    }

    /**
     * Build the "recent plan changes" widget payload.
     *
     * Returns the latest `RECENT_PLAN_CHANGES_LIMIT` rows from
     * `audit_logs` whose action is either a tenant-initiated
     * (`subscription.plan_changed_by_tenant`) or founder-initiated
     * (`tenant.change_plan`) plan change, joined to the actor and
     * target organization so the dashboard can render the
     * `self_service` badge without a follow-up round-trip.
     */
    private function computeRecentPlanChanges(): array
    {
        $logs = AuditLog::query()
            ->whereIn('action', ['subscription.plan_changed_by_tenant', 'tenant.change_plan'])
            ->with(['actor:id,name', 'target'])
            ->orderByDesc('created_at')
            ->limit(self::RECENT_PLAN_CHANGES_LIMIT)
            ->get();

        return $logs->map(function (AuditLog $log): array {
            $target = $log->target;
            $metadata = is_array($log->metadata) ? $log->metadata : [];

            return [
                'id' => $log->id,
                'at' => optional($log->created_at)->toIso8601String(),
                'action' => $log->action,
                'source' => $metadata['source'] ?? 'admin',
                'from_plan' => $metadata['from_plan'] ?? null,
                'to_plan' => $metadata['to_plan'] ?? null,
                'payment_status' => $metadata['payment_status'] ?? null,
                'actor_name' => $log->actor?->name ?? 'Sistema',
                'organization_id' => $target?->getKey(),
                'organization_name' => $target?->name,
            ];
        })->all();
    }

    /**
     * Build the "Cobranças pendentes" tile payload.
     *
     * Mirrors the query in `Admin\Billing\CollectionsController` but
     * caps the result to `COLLECTIONS_PREVIEW_LIMIT` rows for the
     * dashboard tile. The full list lives at `/admin/billing/collections`.
     */
    private function computeCollectionsPreview(): array
    {
        $logs = AuditLog::query()
            ->where('action', 'subscription.plan_changed_by_tenant')
            ->where('metadata->source', 'self_service')
            ->where('metadata->payment_status', 'pending_manual')
            ->with(['actor:id,name', 'target'])
            ->orderByDesc('created_at')
            ->limit(self::COLLECTIONS_PREVIEW_LIMIT)
            ->get();

        $planSlugs = $logs
            ->map(fn (AuditLog $log) => is_array($log->metadata) ? ($log->metadata['to_plan'] ?? null) : null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $planPriceBySlug = Plan::query()
            ->whereIn('slug', $planSlugs)
            ->pluck('price_cents', 'slug')
            ->all();

        return $logs->map(function (AuditLog $log) use ($planPriceBySlug): array {
            $target = $log->target;
            $planSlug = is_array($log->metadata) ? ($log->metadata['to_plan'] ?? null) : null;
            $priceCents = $planSlug !== null ? (int) ($planPriceBySlug[$planSlug] ?? 0) : 0;

            return [
                'id' => $log->id,
                'at' => optional($log->created_at)->toIso8601String(),
                'organization_id' => $target?->getKey(),
                'organization_name' => $target?->name,
                'plan_slug' => $planSlug,
                'price_cents' => $priceCents,
                'actor_name' => $log->actor?->name ?? 'Sistema',
            ];
        })->all();
    }
}
