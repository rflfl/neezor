<?php

namespace App\Http\Requests;

use App\Support\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCashTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'string', Rule::in(['income', 'expense', 'withdrawal', 'supply'])],
            'payment_method' => ['nullable', 'string', Rule::in(PaymentMethod::ALL)],
            'amount' => ['sometimes', 'numeric', 'min:0.01'],
            'description' => ['sometimes', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'O valor deve ser maior que zero.',
        ];
    }
}
