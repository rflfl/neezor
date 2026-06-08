<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExpenseCategoryRequest;
use App\Http\Requests\UpdateExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;

class ExpenseCategoryController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', ExpenseCategory::class);

        $query = ExpenseCategory::query()
            ->when($request->search, fn($q) => $q->where('name', 'like', '%' . $request->search . '%'))
            ->withCount('monthlyExpenses')
            ->orderBy('name');

        return $query->paginate(20);
    }

    public function store(StoreExpenseCategoryRequest $request)
    {
        $this->authorize('create', ExpenseCategory::class);

        $category = ExpenseCategory::create($request->validated());

        return response()->json($category, 201);
    }

    public function show(ExpenseCategory $expenseCategory)
    {
        $this->authorize('view', $expenseCategory);

        return $expenseCategory->loadCount('monthlyExpenses');
    }

    public function update(UpdateExpenseCategoryRequest $request, ExpenseCategory $expenseCategory)
    {
        $this->authorize('update', $expenseCategory);

        $expenseCategory->update($request->validated());

        return response()->json($expenseCategory);
    }

    public function destroy(ExpenseCategory $expenseCategory)
    {
        $this->authorize('delete', $expenseCategory);

        $count = $expenseCategory->monthlyExpenses()->count();

        if ($count > 0) {
            $label = $count === 1 ? 'despesa vinculada' : 'despesas vinculadas';

            return response()->json([
                'message' => "Categoria possui {$count} {$label}. Reatribua antes de excluir.",
                'errors' => [
                    'linked_items_count' => [$count],
                ],
            ], 422);
        }

        $expenseCategory->delete();

        return response()->json(null, 204);
    }

    public function listAll()
    {
        $this->authorize('viewAny', ExpenseCategory::class);

        return ExpenseCategory::orderBy('name')->get(['id', 'name']);
    }
}
