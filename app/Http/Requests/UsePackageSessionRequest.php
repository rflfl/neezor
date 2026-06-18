<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UsePackageSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'purchase_id' => ['required', 'integer', 'exists:service_package_purchases,id'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
            'daily_entry_id' => ['nullable', 'integer', 'exists:daily_service_entries,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->appointment_id && ! $this->daily_entry_id) {
                $validator->errors()->add(
                    'appointment_id',
                    'É necessário informar um agendamento ou um lançamento diário.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'purchase_id.required' => 'A compra do pacote é obrigatória.',
            'purchase_id.exists' => 'Compra de pacote não encontrada.',
            'appointment_id.exists' => 'Agendamento não encontrado.',
            'daily_entry_id.exists' => 'Lançamento diário não encontrado.',
        ];
    }
}
