<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Illuminate\Http\Request;

class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $query = Service::query()
            ->with('categories:id,name')
            ->when($request->input('category_ids'), function ($q, $ids) {
                $ids = is_array($ids) ? $ids : explode(',', $ids);
                $q->whereHas('categories', fn ($cq) => $cq->whereIn('service_categories.id', $ids));
            })
            ->orderBy('name');

        if ($request->active !== null) {
            $query->where('active', $request->boolean('active'));
        }

        return $query->paginate(20);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Service::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:5|max:480',
            'price' => 'required|numeric|min:0',
            'professional_percentage' => 'required|numeric|min:0|max:100',
            'salon_percentage' => 'required|numeric|min:0|max:100',
            'category_ids' => ['array'],
            'category_ids.*' => ['integer', 'exists:service_categories,id,organization_id,'.TenantManager::getTenantId()],
        ]);

        $professionalPercentage = (float) $validated['professional_percentage'];
        $salonPercentage = (float) $validated['salon_percentage'];

        if (round($professionalPercentage + $salonPercentage, 2) !== 100.00) {
            return response()->json([
                'message' => 'A soma dos percentuais deve ser 100%',
                'errors' => [
                    'salon_percentage' => ['A soma dos percentuais deve ser 100%'],
                ],
            ], 422);
        }

        $organization = TenantManager::getCurrentTenant();
        $entitlement = PlanEntitlement::for($organization);
        $decision = $entitlement->decision('services');
        if (! $decision->allowed) {
            throw new PlanLimitExceededException(
                resource: 'services',
                limit: $decision->cap,
                used: $decision->used,
            );
        }

        $service = Service::create($validated);

        if ($request->has('category_ids')) {
            $service->categories()->sync($request->input('category_ids'));
        }

        return response()->json($service->load('categories'), 201);
    }

    public function show(Service $service)
    {
        $this->authorize('view', $service);

        return $service;
    }

    public function update(Request $request, Service $service)
    {
        $this->authorize('update', $service);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'duration_minutes' => 'sometimes|integer|min:5|max:480',
            'price' => 'sometimes|numeric|min:0',
            'professional_percentage' => 'sometimes|numeric|min:0|max:100',
            'salon_percentage' => 'sometimes|numeric|min:0|max:100',
            'active' => 'sometimes|boolean',
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', 'exists:service_categories,id,organization_id,'.TenantManager::getTenantId()],
        ]);

        if (isset($validated['professional_percentage']) || isset($validated['salon_percentage'])) {
            $professionalPercentage = (float) ($validated['professional_percentage'] ?? $service->professional_percentage);
            $salonPercentage = (float) ($validated['salon_percentage'] ?? $service->salon_percentage);

            if (round($professionalPercentage + $salonPercentage, 2) !== 100.00) {
                return response()->json([
                    'message' => 'A soma dos percentuais deve ser 100%',
                    'errors' => [
                        'salon_percentage' => ['A soma dos percentuais deve ser 100%'],
                    ],
                ], 422);
            }
        }

        $service->update($validated);

        if ($request->has('category_ids') && is_array($request->input('category_ids'))) {
            $service->categories()->sync($request->input('category_ids'));
        }

        return response()->json($service->load('categories'));
    }

    public function destroy(Service $service)
    {
        $this->authorize('delete', $service);
        $service->delete();

        return response()->json(null, 204);
    }

    public function categories(Request $request)
    {
        $categories = ServiceCategory::orderBy('name')->pluck('name');

        return response()->json($categories);
    }
}
