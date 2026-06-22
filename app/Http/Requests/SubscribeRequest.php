<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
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
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'email' => ['sometimes', 'nullable', 'email'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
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
}
