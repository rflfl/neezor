<?php

namespace App\Http\Requests;

use App\Models\ServicePackagePurchase;
use App\Services\TenantManager;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAppointmentSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $tenantId = TenantManager::getTenantId();

        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id,organization_id,'.$tenantId],
            'professional_id' => ['required', 'integer', 'exists:professionals,id,organization_id,'.$tenantId],
            'service_id' => ['required', 'integer', 'exists:services,id,organization_id,'.$tenantId],
            'appointment_date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'package_purchase_id' => ['required', 'integer', 'exists:service_package_purchases,id,organization_id,'.$tenantId],
            'auto_schedule' => ['required', 'boolean', 'accepted'],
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
            'package_purchase_id.required' => 'O pacote é obrigatório para criar uma série.',
            'package_purchase_id.exists' => 'Compra de pacote não encontrada.',
            'auto_schedule.accepted' => 'auto_schedule deve ser true para criar uma série.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $purchaseId = $this->input('package_purchase_id');
            $customerId = $this->input('customer_id');

            if (! $purchaseId || ! $customerId) {
                return;
            }

            $tenantId = TenantManager::getTenantId();
            $purchase = $tenantId
                ? ServicePackagePurchase::query()->where('organization_id', $tenantId)->find($purchaseId)
                : ServicePackagePurchase::query()->find($purchaseId);

            if (! $purchase) {
                $validator->errors()->add(
                    'package_purchase_id',
                    'A compra de pacote não foi encontrada nesta organização.'
                );

                return;
            }

            if ((int) $purchase->customer_id !== (int) $customerId) {
                $validator->errors()->add(
                    'package_purchase_id',
                    'A compra de pacote não pertence ao cliente informado.'
                );
            }

            if ((int) $purchase->sessions_remaining <= 0) {
                $validator->errors()->add(
                    'package_purchase_id',
                    'A compra de pacote não possui sessões restantes.'
                );
            }

            if ((int) $purchase->sessions_total <= 0) {
                $validator->errors()->add(
                    'package_purchase_id',
                    'A compra de pacote não possui sessões totais configuradas.'
                );
            }
        });
    }
}
