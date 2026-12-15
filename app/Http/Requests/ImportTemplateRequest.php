<?php

namespace App\Http\Requests;

use App\Services\TenantManager;
use Illuminate\Foundation\Http\FormRequest;

class ImportTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = TenantManager::getCurrentTenant();

        return $tenant !== null && $this->user()->can('update', $tenant);
    }

    public function rules(): array
    {
        return [];
    }
}
