<?php

namespace App\Http\Requests;

use App\Services\TenantManager;
use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentWithSessionsRequest extends FormRequest
{
    public const MAX_SESSIONS = 52;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = TenantManager::getTenantId();
        $isUpdate = in_array($this->method(), ['PUT', 'PATCH'], true);
        $presence = $isUpdate ? 'sometimes' : 'required';

        return [
            'customer_id' => [$presence, 'integer', 'exists:customers,id,organization_id,'.$tenantId],
            'professional_id' => [$presence, 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
            'service_id' => [$presence, 'integer', 'exists:services,id,organization_id,'.$tenantId],
            'appointment_date' => [$presence, 'date'],
            'starts_at' => [$presence, 'date_format:H:i'],
            'sessions_count' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_SESSIONS],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'O cliente é obrigatório.',
            'customer_id.exists' => 'Cliente não encontrado.',
            'professional_id.required' => 'O profissional é obrigatório.',
            'professional_id.exists' => 'Profissional não encontrado.',
            'service_id.required' => 'O serviço é obrigatório.',
            'service_id.exists' => 'Serviço não encontrado.',
            'appointment_date.required' => 'A data do agendamento é obrigatória.',
            'appointment_date.date' => 'A data do agendamento é inválida.',
            'starts_at.required' => 'O horário de início é obrigatório.',
            'starts_at.date_format' => 'O horário de início deve estar no formato HH:mm.',
            'sessions_count.integer' => 'A quantidade de sessões deve ser um número inteiro.',
            'sessions_count.min' => 'A quantidade de sessões deve ser pelo menos 1.',
            'sessions_count.max' => 'A quantidade de sessões não pode exceder '.self::MAX_SESSIONS.'.',
        ];
    }
}
