<?php

namespace App\Http\Requests;

use App\Support\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServicePackagePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'package_template_id' => ['required', 'integer', Rule::exists('service_package_templates', 'id')->where('is_active', true)],
            'payment_method' => ['required', 'string', Rule::in(PaymentMethod::ALL)],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'O cliente é obrigatório.',
            'customer_id.exists' => 'Cliente não encontrado.',
            'package_template_id.required' => 'O pacote é obrigatório.',
            'package_template_id.exists' => 'O pacote deve estar ativo e existir no sistema.',
            'payment_method.required' => 'O método de pagamento é obrigatório.',
            'payment_method.in' => 'O método de pagamento deve ser: dinheiro, pix, cartão de crédito, cartão de débito ou misto.',
        ];
    }
}
