<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCashReconciliationRequest;
use App\Models\CashReconciliation;
use App\Models\CashTransaction;
use App\Models\DailyServiceEntry;
use Carbon\Carbon;

class CashReconciliationController extends Controller
{
    public function index()
    {
        return CashReconciliation::with('creator')
            ->orderBy('created_at', 'desc')
            ->paginate(30);
    }

    public function store(StoreCashReconciliationRequest $request)
    {
        $this->authorize('create', CashReconciliation::class);

        $validated = $request->validated();

        $startDate = Carbon::parse($validated['start_date'])->startOfDay();
        $endDate = Carbon::parse($validated['end_date'])->endOfDay();

        $expectedAmount = $this->calculateExpectedAmount($startDate, $endDate);
        $countedAmount = (float) $validated['counted_amount'];

        $reconciliation = CashReconciliation::create([
            'created_by' => $request->user()->id,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'expected_amount' => round($expectedAmount, 2),
            'counted_amount' => round($countedAmount, 2),
            'difference_amount' => round($countedAmount - $expectedAmount, 2),
            'note' => $validated['note'] ?? null,
        ]);

        return response()->json($reconciliation->load('creator'), 201);
    }

    private function calculateExpectedAmount(Carbon $startDate, Carbon $endDate): float
    {
        $serviceRevenue = (float) DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->sum('gross_amount');

        $cashTransactionTotals = CashTransaction::whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return $serviceRevenue
            + (float) ($cashTransactionTotals['income'] ?? 0)
            + (float) ($cashTransactionTotals['supply'] ?? 0)
            - (float) ($cashTransactionTotals['expense'] ?? 0)
            - (float) ($cashTransactionTotals['withdrawal'] ?? 0);
    }
}
