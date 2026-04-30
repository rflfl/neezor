<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMonthlyExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'expense_date' => ['sometimes', 'date'],
            'category' => ['sometimes', 'string', 'max:255', Rule::in([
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
            'description' => ['sometimes', 'string', 'max:500'],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
        ];
    }
}
