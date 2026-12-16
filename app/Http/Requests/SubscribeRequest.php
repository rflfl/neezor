<?php

namespace App\Http\Requests;

use App\Enums\Billing\PaymentMethod;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubscribeRequest extends FormRequest
{
    private const CPF_OR_CNPJ_DIGITS_REGEX = '/^\d{11}$|^\d{14}$/';

    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'document' => ['required', 'string'],
            'consent' => ['required', 'boolean', 'accepted'],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)->whereNull('archived_at')],
            'email' => ['sometimes', 'nullable', 'email'],

            // v0.5.1 — Asaas payment methods (Cartão + Boleto + Pix Automático).
            // Pix is the default to keep existing callers (and tests) working
            // when the field is omitted.
            'payment_method' => ['sometimes', 'string', 'in:pix_automatico,cartao,boleto'],

            // Card details are forwarded to Asaas and must never be persisted.
            'credit_card' => ['required_if:payment_method,cartao', 'array'],
            'credit_card.holder_name' => ['required_if:payment_method,cartao', 'string', 'max:100'],
            'credit_card.number' => ['required_if:payment_method,cartao', 'string', 'max:25'],
            'credit_card.expiry_month' => ['required_if:payment_method,cartao', 'string', 'size:2'],
            'credit_card.expiry_year' => ['required_if:payment_method,cartao', 'string', 'size:4'],
            'credit_card.ccv' => ['required_if:payment_method,cartao', 'string', 'between:3,4'],

            'credit_card_holder_info' => ['required_if:payment_method,cartao', 'array'],
            'credit_card_holder_info.name' => ['required_if:payment_method,cartao', 'string', 'max:100'],
            'credit_card_holder_info.cpf_cnpj' => ['required_if:payment_method,cartao', 'string', 'max:18'],
            'credit_card_holder_info.postal_code' => ['required_if:payment_method,cartao', 'string', 'size:8'],
            'credit_card_holder_info.address_number' => ['required_if:payment_method,cartao', 'string', 'max:20'],
            'credit_card_holder_info.phone' => ['required_if:payment_method,cartao', 'string', 'max:20'],
            'credit_card_holder_info.email' => ['required_if:payment_method,cartao', 'email'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $validator->errors()->has('plan_id')) {
                    $organization = TenantManager::getCurrentTenant();
                    $currentPlanId = $organization
                        ? Subscription::where('organization_id', $organization->id)->latest('id')->value('plan_id')
                            ?? Plan::where('slug', $organization->plan)->value('id')
                        : null;

                    if ((int) $this->input('plan_id') !== (int) $currentPlanId) {
                        $validator->errors()->add('plan_id', 'O plano informado deve ser o plano atual da empresa. Altere o plano antes de ativar a cobrança.');
                    }
                }

                $raw = (string) $this->input('document', '');
                $digits = preg_replace('/\D+/', '', $raw) ?? '';

                if (! preg_match(self::CPF_OR_CNPJ_DIGITS_REGEX, $digits)) {
                    $validator->errors()->add(
                        'document',
                        'The document must be a valid CPF (11 digits) or CNPJ (14 digits).',
                    );
                }
            },
        ];
    }

    /**
     * Resolve the validated PaymentMethod, defaulting to Pix Automático
     * when the field is absent. The BillingController and AsaasBillingProvider
     * rely on this helper so the legacy "no method field" path keeps working.
     */
    public function paymentMethod(): PaymentMethod
    {
        $raw = $this->input('payment_method');

        if (! is_string($raw) || $raw === '') {
            return PaymentMethod::PixAutomatico;
        }

        return PaymentMethod::from($raw);
    }
}
