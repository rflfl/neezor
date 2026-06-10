<?php

namespace App\Http\Requests\Admin;

use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ChangePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $plan = Plan::find($this->plan_id);

                if ($plan && ($plan->archived_at !== null || ! $plan->is_active)) {
                    $validator->errors()->add('plan_id', 'Cannot assign an archived or inactive plan.');
                }
            },
        ];
    }
}
