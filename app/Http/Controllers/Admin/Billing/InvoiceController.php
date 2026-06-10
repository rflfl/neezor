<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    private const BILLING_ACTIONS = [
        'subscription.change_plan',
        'subscription.cancel',
        'subscription.resume',
        'subscription.extend_trial',
        'subscription.manual_event',
        'plan.update_price',
        'plan.archive',
        'plan.create',
        'tenant.suspend',
        'tenant.reactivate',
        'tenant.change_status',
    ];

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $events = AuditLog::query()
            ->whereIn('action', self::BILLING_ACTIONS)
            ->with('actor')
            ->orderByDesc('created_at')
            ->paginate(50);

        return Inertia::render('Admin/Billing/Invoices/Index', [
            'events' => $events,
        ]);
    }
}
