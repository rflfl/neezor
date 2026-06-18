<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['active', 'trial', 'suspended'])],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ];
    }
}
