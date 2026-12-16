<?php

namespace App\Http\Requests;

use App\Models\ImportBatch;
use App\Services\TenantManager;
use Illuminate\Foundation\Http\FormRequest;

class ImportTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = TenantManager::getCurrentTenant();

        if ($tenant === null || ! in_array($tenant->status, ['active', 'trial'], true) || ! $this->user()->can('update', $tenant)) {
            return false;
        }
        // Admin authorization precedes tenant-scoped lookup, validation and quota.
        if ($this->route('id') !== null) {
            ImportBatch::findOrFail($this->route('id'));
        }

        return true;
    }

    public function rules(): array
    {
        return [];
    }
}
