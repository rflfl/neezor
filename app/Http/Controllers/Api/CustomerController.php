<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = Customer::query()
            ->when($request->search, function ($q) use ($request) {
                $search = str_replace(['%', '_', '[', ']'], ['\%', '\_', '\[', '\]'], $request->search);
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            })
            ->orderBy('name');

        if ($request->active !== null) {
            $query->where('active', $request->boolean('active'));
        }

        if ($request->boolean('all')) {
            return $query->get();
        }

        return $query->paginate(20);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Customer::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email',
            'birth_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $organization = TenantManager::getCurrentTenant();
        $decision = PlanEntitlement::for($organization)->decision('customers');
        if (! $decision->allowed) {
            throw PlanLimitExceededException::fromDecision($decision, 'customers');
        }

        $customer = Customer::create($validated);

        return response()->json($customer, 201);
    }

    public function show(Customer $customer)
    {
        $this->authorize('view', $customer);

        return response()->json(
            $customer->load(['appointments', 'dailyServiceEntries'])->toArray(),
        );
    }

    public function packages(Customer $customer)
    {
        $this->authorize('view', $customer);

        return response()->json(['packages' => []]);
    }

    public function update(Request $request, Customer $customer)
    {
        $this->authorize('update', $customer);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|max:20',
            'email' => 'nullable|email',
            'birth_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'active' => 'sometimes|boolean',
        ]);

        $customer->update($validated);

        return response()->json($customer);
    }

    public function destroy(Customer $customer)
    {
        $this->authorize('delete', $customer);
        $customer->delete();

        return response()->json(null, 204);
    }
}
