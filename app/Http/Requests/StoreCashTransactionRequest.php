<?php

namespace App\Http\Requests;

use App\Support\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCashTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['income', 'expense', 'withdrawal', 'supply'])],
            'payment_method' => ['nullable', 'string', Rule::in(PaymentMethod::ALL)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['required', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'O valor deve ser maior que zero.',
            'type.in' => 'O tipo deve ser entrada, saída, sangria ou suprimento.',
        ];
    }
}
