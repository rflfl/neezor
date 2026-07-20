<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCashTransactionRequest;
use App\Http\Requests\UpdateCashTransactionRequest;
use App\Models\CashTransaction;
use App\Support\DateRange;
use Illuminate\Http\Request;

class CashTransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = CashTransaction::orderBy('created_at', 'desc');

        if ($request->start_date || $request->end_date) {
            [$startDate, $endDate] = DateRange::parseOrFail($request);
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        return $query->paginate(30);
    }

    public function store(StoreCashTransactionRequest $request)
    {
        $this->authorize('create', CashTransaction::class);

        $validated = $request->validated();

        $transaction = CashTransaction::create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        return response()->json($transaction, 201);
    }

    public function show(CashTransaction $cashTransaction)
    {
        $this->authorize('view', $cashTransaction);

        return $cashTransaction->load('creator');
    }

    public function update(UpdateCashTransactionRequest $request, CashTransaction $cashTransaction)
    {
        $this->authorize('update', $cashTransaction);

        $cashTransaction->update($request->validated());

        return response()->json($cashTransaction);
    }

    public function destroy(CashTransaction $cashTransaction)
    {
        $this->authorize('delete', $cashTransaction);

        $cashTransaction->delete();

        return response()->json(null, 204);
    }
}
