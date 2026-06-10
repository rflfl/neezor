<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServicePackageTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'sessions_quantity' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'price' => ['sometimes', 'numeric', 'min:0.01'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.max' => 'O nome do pacote não pode ter mais de 255 caracteres.',
            'sessions_quantity.integer' => 'A quantidade de sessões deve ser um número inteiro.',
            'sessions_quantity.min' => 'A quantidade de sessões deve ser pelo menos 1.',
            'sessions_quantity.max' => 'A quantidade de sessões não pode exceder 100.',
            'price.numeric' => 'O preço deve ser um valor numérico.',
            'price.min' => 'O preço deve ser maior que zero.',
        ];
    }
}
