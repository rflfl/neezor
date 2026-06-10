<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Admin\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $query = AuditLog::query()->with('actor');

        $this->applyFilters($query, $request);

        $logs = $query->orderByDesc('created_at')->paginate(50);

        $this->auditLogger->log(
            AuditLogger::superAdminActor(),
            'audit_log.view',
            null,
            ['filters' => $request->only(['actor_id', 'action', 'target_type', 'target_id', 'from', 'to', 'q'])],
        );

        $actors = User::whereIn('id', AuditLog::query()->select('actor_id')->distinct()->pluck('actor_id')->filter())
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return Inertia::render('Admin/AuditLog/Index', [
            'logs' => $logs,
            'filters' => $request->only(['actor_id', 'action', 'target_type', 'target_id', 'from', 'to', 'q']),
            'actors' => $actors,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('access-admin');

        set_time_limit(0);

        $query = AuditLog::query()->with('actor');

        $this->applyFilters($query, $request);

        $logs = $query->orderByDesc('created_at')->cursor();

        $response = new StreamedResponse(function () use ($logs) {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['Timestamp', 'Actor', 'Action', 'Target Type', 'Target ID', 'Metadata', 'IP', 'User Agent']);

            foreach ($logs as $log) {
                fputcsv($handle, [
                    $log->created_at->toDateTimeString(),
                    $log->actor?->name ?? $log->actor_id ?? 'System',
                    $log->action,
                    $log->target_type ?? '',
                    (string) ($log->target_id ?? ''),
                    json_encode($log->metadata ?? []),
                    $log->ip ?? '',
                    $log->user_agent ?? '',
                ]);
            }

            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="audit-log-'.now()->format('Y-m-d').'.csv"');

        return $response;
    }

    private function applyFilters($query, Request $request): void
    {
        $query
            ->when($request->actor_id, fn ($q, $v) => $q->where('actor_id', $v))
            ->when($request->action, function ($q, $v) {
                if (str_contains($v, '%')) {
                    $q->where('action', 'LIKE', $v);
                } else {
                    $q->where('action', $v);
                }
            })
            ->when($request->target_type, fn ($q, $v) => $q->where('target_type', $v))
            ->when($request->target_id, fn ($q, $v) => $q->where('target_id', $v))
            ->when($request->from, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($request->to, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->when($request->q, function ($q, $v) {
                $driver = DB::connection()->getDriverName();
                if ($driver === 'mysql') {
                    $q->whereRaw('JSON_SEARCH(metadata, "one", ?)', [$v]);
                } else {
                    $q->where('metadata', 'LIKE', '%'.$v.'%');
                }
            });
    }
}
