<?php

namespace App\Services\Asaas\Dto;

final readonly class AsaasPayment
{
    public function __construct(
        public string $id,
        public string $subscription,
        public string $customer,
        public string $status,
        public float $value,
        public string $billingType,
        public ?string $dueDate,
        public ?string $paymentDate,
        public ?string $refusalReason,
        public ?string $externalReference,
        public ?string $bankSlipUrl = null,
        public ?string $identificationField = null,
    ) {}

    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            subscription: (string) ($payload['subscription'] ?? ''),
            customer: (string) ($payload['customer'] ?? ''),
            status: (string) ($payload['status'] ?? 'PENDING'),
            value: (float) ($payload['value'] ?? 0),
            billingType: (string) ($payload['billingType'] ?? 'PIX'),
            dueDate: isset($payload['dueDate']) ? (string) $payload['dueDate'] : null,
            paymentDate: isset($payload['paymentDate']) ? (string) $payload['paymentDate'] : null,
            refusalReason: isset($payload['refusalReason']) ? (string) $payload['refusalReason'] : null,
            externalReference: isset($payload['externalReference']) ? (string) $payload['externalReference'] : null,
            bankSlipUrl: isset($payload['bankSlipUrl']) ? (string) $payload['bankSlipUrl'] : null,
            identificationField: isset($payload['identificationField']) ? (string) $payload['identificationField'] : null,
        );
    }
}
