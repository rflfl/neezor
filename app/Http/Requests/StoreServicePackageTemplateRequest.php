<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreServicePackageTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'sessions_quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'price' => ['required', 'numeric', 'min:0.01'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'O nome do pacote é obrigatório.',
            'name.max' => 'O nome do pacote não pode ter mais de 255 caracteres.',
            'sessions_quantity.required' => 'A quantidade de sessões é obrigatória.',
            'sessions_quantity.integer' => 'A quantidade de sessões deve ser um número inteiro.',
            'sessions_quantity.min' => 'A quantidade de sessões deve ser pelo menos 1.',
            'sessions_quantity.max' => 'A quantidade de sessões não pode exceder 100.',
            'price.required' => 'O preço é obrigatório.',
            'price.numeric' => 'O preço deve ser um valor numérico.',
            'price.min' => 'O preço deve ser maior que zero.',
        ];
    }
}
