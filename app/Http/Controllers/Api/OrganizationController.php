<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Storage;

class OrganizationController extends Controller
{
    public function show()
    {
        $organization = TenantManager::getCurrentTenant();

        return response()->json($this->present($organization));
    }

    public function update(UpdateOrganizationRequest $request)
    {
        $user = $request->user();
        $organization = TenantManager::getCurrentTenant();

        abort_if(! $organization || ! $user->isAdmin($organization->id), 403);

        $validated = $request->validated();

        if ($request->boolean('remove_logo') && $organization->logo_path) {
            Storage::disk('public')->delete($organization->logo_path);
            $validated['logo_path'] = null;
        }

        if ($request->hasFile('logo')) {
            if ($organization->logo_path) {
                Storage::disk('public')->delete($organization->logo_path);
            }
            $validated['logo_path'] = $request->file('logo')->store('organization-logos', 'public');
        }

        unset($validated['logo'], $validated['remove_logo']);

        $organization->update($validated);

        return response()->json($this->present($organization->fresh()));
    }

    private function present($organization): array
    {
        return [
            'name' => $organization->name,
            'cnpj' => $organization->cnpj,
            'phone' => $organization->phone,
            'email' => $organization->email,
            'logo_url' => $organization->logo_url,
            'booking_url' => route('public-booking.show', $organization->slug),
            'address_zip_code' => $organization->address_zip_code,
            'address_street' => $organization->address_street,
            'address_number' => $organization->address_number,
            'address_complement' => $organization->address_complement,
            'address_neighborhood' => $organization->address_neighborhood,
            'address_city' => $organization->address_city,
            'address_state' => $organization->address_state,
        ];
    }
}
