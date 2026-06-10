<?php

namespace App\Http\Controllers\Admin\Api;

use App\Http\Controllers\Controller;
use App\Services\Admin\PlatformMetricsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __construct(
        private PlatformMetricsService $metrics,
    ) {}

    public function metrics(Request $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $range = $request->query('range', '30d');

        return response()->json($this->metrics->snapshot($range));
    }
}
