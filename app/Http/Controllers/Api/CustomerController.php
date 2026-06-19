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
        $entitlement = PlanEntitlement::for($organization);
        $decision = $entitlement->decision('customers');
        if (! $decision->allowed) {
            throw new PlanLimitExceededException(
                resource: 'customers',
                limit: $decision->cap,
                used: $decision->used,
            );
        }

        $customer = Customer::create($validated);

        return response()->json($customer, 201);
    }

    public function show(Customer $customer)
    {
        $this->authorize('view', $customer);

        $purchases = $customer->servicePackagePurchases()
            ->with('template')
            ->orderByRaw('CASE WHEN sessions_remaining > 0 THEN 0 ELSE 1 END')
            ->orderByDesc('purchase_date')
            ->get()
            ->map(fn ($purchase) => [
                'id' => $purchase->id,
                'template_name' => $purchase->template->name ?? 'N/A',
                'sessions_total' => $purchase->sessions_total,
                'sessions_remaining' => $purchase->sessions_remaining,
                'sessions_used' => $purchase->sessions_total - $purchase->sessions_remaining,
                'purchase_date' => $purchase->purchase_date,
                'status' => $purchase->sessions_remaining > 0 ? 'ativo' : 'concluido',
            ]);

        return response()->json([
            ...$customer->load(['appointments', 'dailyServiceEntries'])->toArray(),
            'service_package_purchases' => $purchases,
        ]);
    }

    public function packages(Customer $customer)
    {
        $this->authorize('view', $customer);

        $purchases = $customer->servicePackagePurchases()
            ->with('template')
            ->orderByRaw('CASE WHEN sessions_remaining > 0 THEN 0 ELSE 1 END')
            ->orderByDesc('purchase_date')
            ->get()
            ->map(fn ($purchase) => [
                'id' => $purchase->id,
                'template_name' => $purchase->template->name ?? 'N/A',
                'sessions_total' => $purchase->sessions_total,
                'sessions_remaining' => $purchase->sessions_remaining,
                'sessions_used' => $purchase->sessions_total - $purchase->sessions_remaining,
                'purchase_date' => $purchase->purchase_date,
                'status' => $purchase->sessions_remaining > 0 ? 'ativo' : 'concluido',
            ]);

        return response()->json(['packages' => $purchases]);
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
