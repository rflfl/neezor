<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServicePackageTemplateRequest;
use App\Http\Requests\UpdateServicePackageTemplateRequest;
use App\Models\ServicePackageTemplate;
use Illuminate\Http\Request;

class ServicePackageTemplateController extends Controller
{
    public function index(Request $request)
    {
        $templates = ServicePackageTemplate::query()
            ->when($request->boolean('active_only', true), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->paginate(20);

        return $templates;
    }

    public function store(StoreServicePackageTemplateRequest $request)
    {
        $this->authorize('create', ServicePackageTemplate::class);

        $validated = $request->validated();
        $template = ServicePackageTemplate::create($validated);

        return response()->json($template, 201);
    }

    public function show(ServicePackageTemplate $service_package_template)
    {
        $this->authorize('view', $service_package_template);

        return $service_package_template;
    }

    public function update(UpdateServicePackageTemplateRequest $request, ServicePackageTemplate $service_package_template)
    {
        $this->authorize('update', $service_package_template);

        $validated = $request->validated();
        $service_package_template->update($validated);

        return $service_package_template;
    }

    public function destroy(ServicePackageTemplate $service_package_template)
    {
        $this->authorize('delete', $service_package_template);

        $service_package_template->delete();

        return response()->json(null, 204);
    }
}
