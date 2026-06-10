<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SubscriptionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $subscriptions = Subscription::query()
            ->with(['plan', 'organization'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return Inertia::render('Admin/Billing/Subscriptions/Index', [
            'subscriptions' => $subscriptions,
        ]);
    }

    public function show(Subscription $subscription): JsonResponse
    {
        Gate::authorize('access-admin');

        $subscription->load(['plan', 'organization']);

        return response()->json([
            'subscription' => $subscription,
        ]);
    }
}
