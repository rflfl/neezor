<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMonthlyExpenseRequest;
use App\Http\Requests\UpdateMonthlyExpenseRequest;
use App\Models\MonthlyExpense;
use Illuminate\Http\Request;

class MonthlyExpenseController extends Controller
{
    public function index(Request $request)
    {
        $query = MonthlyExpense::where('user_id', $request->user()->id)
            ->orderBy('expense_date', 'desc');

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('expense_date', [$request->start_date, $request->end_date]);
        }

        if ($request->has('category')) {
            $query->where('category', $request->category);
        }

        return $query->paginate(30);
    }

    public function store(StoreMonthlyExpenseRequest $request)
    {
        $expense = MonthlyExpense::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        return response()->json($expense, 201);
    }

    public function show(MonthlyExpense $monthlyExpense)
    {
        $this->authorize('view', $monthlyExpense);
        return $monthlyExpense;
    }

    public function update(UpdateMonthlyExpenseRequest $request, MonthlyExpense $monthlyExpense)
    {
        $this->authorize('update', $monthlyExpense);
        $monthlyExpense->update($request->validated());
        return response()->json($monthlyExpense);
    }

    public function destroy(MonthlyExpense $monthlyExpense)
    {
        $this->authorize('delete', $monthlyExpense);
        $monthlyExpense->delete();
        return response()->json(null, 204);
    }

    public function categories(Request $request)
    {
        $categories = MonthlyExpense::where('user_id', $request->user()->id)
            ->distinct()
            ->pluck('category');

        return response()->json($categories);
    }

    public function summary(Request $request)
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $query = MonthlyExpense::where('user_id', $request->user()->id);

        if ($startDate && $endDate) {
            $query->whereBetween('expense_date', [$startDate, $endDate]);
        }

        $total = $query->sum('amount');
        $byCategory = MonthlyExpense::where('user_id', $request->user()->id)
            ->when($startDate && $endDate, function ($q) use ($startDate, $endDate) {
                $q->whereBetween('expense_date', [$startDate, $endDate]);
            })
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->get();

        return response()->json([
            'total' => $total,
            'by_category' => $byCategory,
        ]);
    }
}
