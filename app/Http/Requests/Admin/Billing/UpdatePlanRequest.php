<?php

namespace App\Http\Requests\Admin\Billing;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'slug' => ['sometimes', 'string', 'max:50', 'unique:plans,slug,'.$this->route('plan')?->id],
            'name' => ['sometimes', 'string', 'max:255'],
            'price_cents' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'description' => ['nullable', 'string', 'max:1000'],
            'features' => ['nullable', 'array'],
            'features.max_customers' => ['sometimes', 'nullable', 'prohibited'],
            'features.max_professionals' => ['sometimes', 'integer', 'min:0'],
            'features.max_users' => ['sometimes', 'integer', 'min:0'],
            'features.max_services' => ['sometimes', 'integer', 'min:0'],
            'trial_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ];
    }
}
