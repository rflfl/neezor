<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\PlatformMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private PlatformMetricsService $metrics,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $range = $request->query('range', '30d');

        return Inertia::render('Admin/Dashboard', $this->metrics->snapshot($range));
    }
}
