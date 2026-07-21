<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Billing\PlanLimitExceededException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\LoyaltyPointTransaction;
use App\Models\Professional;
use App\Models\Service;
use App\Services\Billing\PlanEntitlement;
use App\Services\LoyaltyPointService;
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

        return response()->json([
            ...$customer->toArray(),
            'stats' => $this->buildStats($customer),
        ]);
    }

    public function loyaltyHistory(Customer $customer)
    {
        $this->authorize('view', $customer);

        return LoyaltyPointTransaction::where('customer_id', $customer->id)
            ->orderBy('created_at', 'desc')
            ->paginate(50);
    }

    /**
     * Consolidated history stats (total spent, avg ticket, favorite service/professional),
     * computed only from paid DailyServiceEntry rows.
     */
    private function buildStats(Customer $customer): array
    {
        $paidEntries = DailyServiceEntry::where('customer_id', $customer->id)
            ->where('payment_status', 'paid');

        $totalSpent = (float) (clone $paidEntries)->sum('gross_amount');
        $totalVisits = (clone $paidEntries)->count();
        $avgTicket = $totalVisits > 0 ? round($totalSpent / $totalVisits, 2) : 0.0;

        $favoriteService = DailyServiceEntry::where('customer_id', $customer->id)
            ->where('payment_status', 'paid')
            ->selectRaw('service_id, COUNT(*) as count')
            ->groupBy('service_id')
            ->get()
            ->map(fn ($row) => [
                'name' => Service::find($row->service_id)?->name ?? 'Serviço',
                'count' => (int) $row->count,
            ])
            ->sortBy([['count', 'desc'], ['name', 'asc']])
            ->first();

        $favoriteProfessional = DailyServiceEntry::where('customer_id', $customer->id)
            ->where('payment_status', 'paid')
            ->selectRaw('professional_id, COUNT(*) as count')
            ->groupBy('professional_id')
            ->get()
            ->map(fn ($row) => [
                'name' => Professional::find($row->professional_id)?->name ?? 'Profissional',
                'count' => (int) $row->count,
            ])
            ->sortBy([['count', 'desc'], ['name', 'asc']])
            ->first();

        return [
            'total_spent' => $totalSpent,
            'avg_ticket' => $avgTicket,
            'total_visits' => $totalVisits,
            'favorite_service' => $favoriteService,
            'favorite_professional' => $favoriteProfessional,
            'loyalty_balance' => app(LoyaltyPointService::class)->balanceFor($customer),
        ];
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
