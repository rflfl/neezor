<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMonthlyExpenseRequest;
use App\Http\Requests\UpdateMonthlyExpenseRequest;
use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MonthlyExpenseController extends Controller
{
    public function index(Request $request)
    {
        $query = MonthlyExpense::with('categories:id,name')->orderBy('expense_date', 'desc');

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('expense_date', [$request->start_date, $request->end_date]);
        }

        if ($request->input('category_ids')) {
            $ids = is_array($request->input('category_ids')) ? $request->input('category_ids') : explode(',', $request->input('category_ids'));
            $query->whereHas('categories', fn ($cq) => $cq->whereIn('expense_categories.id', $ids));
        }

        return $query->paginate(30);
    }

    public function store(StoreMonthlyExpenseRequest $request)
    {
        $this->authorize('create', MonthlyExpense::class);

        $expense = MonthlyExpense::create($request->validated());

        if ($request->has('category_ids')) {
            $expense->categories()->sync($request->input('category_ids'));
        }

        return response()->json($expense->load('categories'), 201);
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

        if ($request->has('category_ids') && is_array($request->input('category_ids'))) {
            $monthlyExpense->categories()->sync($request->input('category_ids'));
        }

        return response()->json($monthlyExpense->load('categories'));
    }

    public function destroy(MonthlyExpense $monthlyExpense)
    {
        $this->authorize('delete', $monthlyExpense);
        $monthlyExpense->delete();

        return response()->json(null, 204);
    }

    public function categories(Request $request)
    {
        $categories = ExpenseCategory::orderBy('name')->pluck('name');

        return response()->json($categories);
    }

    public function summary(Request $request)
    {
        $startDate = $request->input('start_date')
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::today()->startOfMonth();

        $endDate = $request->input('end_date')
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::today()->endOfMonth();

        $total = MonthlyExpense::whereBetween('expense_date', [$startDate, $endDate])->sum('amount');

        $byCategory = DB::table('expense_category_monthly_expense as ecme')
            ->join('expense_categories as ec', 'ec.id', '=', 'ecme.expense_category_id')
            ->join('monthly_expenses as me', 'me.id', '=', 'ecme.monthly_expense_id')
            ->where('me.organization_id', TenantManager::getTenantId())
            ->where('ec.organization_id', TenantManager::getTenantId())
            ->whereNull('me.deleted_at')
            ->whereNull('ec.deleted_at')
            ->whereBetween('me.expense_date', [$startDate, $endDate])
            ->groupBy('ec.id', 'ec.name')
            ->selectRaw('ec.id as id, ec.name as category, SUM(me.amount) as total')
            ->orderByDesc('total')
            ->get();

        return response()->json([
            'total' => $total,
            'by_category' => $byCategory,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
        ]);
    }
}
