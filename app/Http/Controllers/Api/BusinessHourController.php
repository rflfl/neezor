<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateBusinessHoursRequest;
use App\Models\BusinessHour;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class BusinessHourController extends Controller
{
    public function index(): JsonResponse
    {
        $existing = BusinessHour::all()->keyBy('day_of_week');

        $days = collect(range(0, 6))->map(function (int $day) use ($existing) {
            $row = $existing->get($day);

            return [
                'day_of_week' => $day,
                'is_closed' => $row?->is_closed ?? true,
                'opens_at' => $row && ! $row->is_closed ? $row->opens_at->format('H:i') : null,
                'closes_at' => $row && ! $row->is_closed ? $row->closes_at->format('H:i') : null,
            ];
        });

        return response()->json($days);
    }

    public function update(UpdateBusinessHoursRequest $request): JsonResponse
    {
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $request->user()->isAdmin($organization->id), 403);

        $validated = $request->validated();

        DB::transaction(function () use ($validated) {
            BusinessHour::query()->delete();

            foreach ($validated['days'] as $day) {
                BusinessHour::create([
                    'day_of_week' => $day['day_of_week'],
                    'is_closed' => $day['is_closed'],
                    'opens_at' => $day['is_closed'] ? null : $day['opens_at'],
                    'closes_at' => $day['is_closed'] ? null : $day['closes_at'],
                ]);
            }
        });

        return $this->index();
    }
}
