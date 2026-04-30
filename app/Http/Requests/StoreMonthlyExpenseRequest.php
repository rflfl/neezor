<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMonthlyExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'expense_date' => ['required', 'date'],
            'category' => ['required', 'string', 'max:255', Rule::in([
                'Água',
                'Luz',
                'Aluguel',
                'Internet',
                'Produtos',
                'Materiais',
                'Salário',
                'Pró-labore',
                'Marketing',
                'Manutenção',
                'Impostos',
                'Outros',
            ])],
            'description' => ['required', 'string', 'max:500'],
            'amount' => ['required', 'numeric', 'min:0.01'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'O valor deve ser maior que zero.',
            'category.in' => 'Selecione uma categoria válida.',
        ];
    }
}
