<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CollectionsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $logs = AuditLog::query()
            ->where('action', 'subscription.plan_changed_by_tenant')
            ->where('metadata->source', 'self_service')
            ->where('metadata->payment_status', 'pending_manual')
            ->with(['actor:id,name', 'target'])
            ->orderByDesc('created_at')
            ->paginate(20);

        $planSlugs = $logs
            ->getCollection()
            ->map(fn (AuditLog $log) => is_array($log->metadata) ? ($log->metadata['to_plan'] ?? null) : null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $planPriceBySlug = Plan::query()
            ->whereIn('slug', $planSlugs)
            ->pluck('price_cents', 'slug')
            ->all();

        $logs->setCollection(
            $logs->getCollection()->map(function (AuditLog $log) use ($planPriceBySlug): array {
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
            }),
        );

        return Inertia::render('Admin/Billing/Collections/Index', [
            'collections' => $logs,
        ]);
    }
}
