<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Illuminate\Http\Request;

class ProfessionalController extends Controller
{
    public function index(Request $request)
    {
        $query = Professional::query()
            ->orderBy('name');

        if ($request->active !== null) {
            $query->where('active', $request->boolean('active'));
        }

        return $query->paginate(20);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Professional::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email',
            'default_commission_percentage' => 'nullable|numeric|min:0|max:100',
        ]);

        $organization = TenantManager::getCurrentTenant();
        $entitlement = PlanEntitlement::for($organization);
        $decision = $entitlement->decision('professionals');
        if (! $decision->allowed) {
            throw new PlanLimitExceededException(
                resource: 'professionals',
                limit: $decision->cap,
                used: $decision->used,
            );
        }

        $professional = Professional::create($validated);

        return response()->json($professional, 201);
    }

    public function show(Professional $professional)
    {
        $this->authorize('view', $professional);

        return $professional->load(['appointments', 'dailyServiceEntries']);
    }

    public function update(Request $request, Professional $professional)
    {
        $this->authorize('update', $professional);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email',
            'default_commission_percentage' => 'nullable|numeric|min:0|max:100',
            'active' => 'sometimes|boolean',
        ]);

        $professional->update($validated);

        return response()->json($professional);
    }

    public function destroy(Professional $professional)
    {
        $this->authorize('delete', $professional);
        $professional->delete();

        return response()->json(null, 204);
    }
}
