<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
            'user_id' => $this->userIdRules(),
        ]);

        $organization = TenantManager::getCurrentTenant();
        $decision = PlanEntitlement::for($organization)->decision('professionals');
        if (! $decision->allowed) {
            throw PlanLimitExceededException::fromDecision($decision, 'professionals');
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
            'user_id' => $this->userIdRules($professional),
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

    /**
     * Validates that user_id (when present) belongs to the current organization and
     * isn't already linked to a different Professional in the same organization.
     */
    private function userIdRules(?Professional $ignoring = null): array
    {
        $organizationId = TenantManager::getTenantId();

        return [
            'nullable',
            'integer',
            Rule::exists('organization_user', 'user_id')->where('organization_id', $organizationId),
            Rule::unique('professionals', 'user_id')
                ->where('organization_id', $organizationId)
                ->whereNull('deleted_at')
                ->ignore($ignoring?->id),
        ];
    }
}
