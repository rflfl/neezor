<?php

namespace App\Services\Asaas\Dto;

final readonly class AsaasSubscription
{
    public function __construct(
        public string $id,
        public string $customer,
        public string $status,
        public float $value,
        public string $cycle,
        public ?string $nextDueDate,
        public ?string $externalReference,
        public ?string $billingType = null,
    ) {}

    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            customer: (string) ($payload['customer'] ?? ''),
            status: (string) ($payload['status'] ?? 'INACTIVE'),
            value: (float) ($payload['value'] ?? 0),
            cycle: (string) ($payload['cycle'] ?? 'MONTHLY'),
            nextDueDate: isset($payload['nextDueDate']) ? (string) $payload['nextDueDate'] : null,
            externalReference: isset($payload['externalReference']) ? (string) $payload['externalReference'] : null,
            billingType: isset($payload['billingType']) ? (string) $payload['billingType'] : null,
        );
    }

    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'OVERDUE';
    }

    public function isInactive(): bool
    {
        return in_array($this->status, ['INACTIVE', 'DELETED'], true);
    }
}
