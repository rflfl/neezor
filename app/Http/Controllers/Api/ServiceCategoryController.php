<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServiceCategoryRequest;
use App\Http\Requests\UpdateServiceCategoryRequest;
use App\Models\ServiceCategory;
use Illuminate\Http\Request;

class ServiceCategoryController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', ServiceCategory::class);

        $query = ServiceCategory::query()
            ->when($request->search, fn($q) => $q->where('name', 'like', '%' . $request->search . '%'))
            ->withCount('services')
            ->orderBy('name');

        return $query->paginate(20);
    }

    public function store(StoreServiceCategoryRequest $request)
    {
        $this->authorize('create', ServiceCategory::class);

        $category = ServiceCategory::create($request->validated());

        return response()->json($category, 201);
    }

    public function show(ServiceCategory $serviceCategory)
    {
        $this->authorize('view', $serviceCategory);

        return $serviceCategory->loadCount('services');
    }

    public function update(UpdateServiceCategoryRequest $request, ServiceCategory $serviceCategory)
    {
        $this->authorize('update', $serviceCategory);

        $serviceCategory->update($request->validated());

        return response()->json($serviceCategory);
    }

    public function destroy(ServiceCategory $serviceCategory)
    {
        $this->authorize('delete', $serviceCategory);

        $count = $serviceCategory->services()->count();

        if ($count > 0) {
            $label = $count === 1 ? 'serviço vinculado' : 'serviços vinculados';

            return response()->json([
                'message' => "Categoria possui {$count} {$label}. Reatribua antes de excluir.",
                'errors' => [
                    'linked_items_count' => [$count],
                ],
            ], 422);
        }

        $serviceCategory->delete();

        return response()->json(null, 204);
    }

    public function listAll()
    {
        $this->authorize('viewAny', ServiceCategory::class);

        return ServiceCategory::orderBy('name')->get(['id', 'name']);
    }
}
