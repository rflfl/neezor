<?php

namespace App\Services\Asaas\Dto;

final readonly class AsaasPixAuthorization
{
    public function __construct(
        public string $id,
        public string $customer,
        public string $status,
        public ?string $qrCodePayload,
        public ?string $qrCodeImage,
        public ?string $nextDueDate = null,
        public ?string $expiresAt = null,
        public ?string $externalReference = null,
    ) {}

    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            customer: (string) ($payload['customer'] ?? ''),
            status: (string) ($payload['status'] ?? 'PENDING'),
            qrCodePayload: isset($payload['qrCodePayload']) ? (string) $payload['qrCodePayload'] : null,
            qrCodeImage: isset($payload['qrCodeImage']) ? (string) $payload['qrCodeImage'] : null,
            nextDueDate: isset($payload['nextDueDate']) ? (string) $payload['nextDueDate'] : null,
            expiresAt: isset($payload['expiresAt']) ? (string) $payload['expiresAt'] : null,
            externalReference: isset($payload['externalReference']) ? (string) $payload['externalReference'] : null,
        );
    }

    public function isAuthorized(): bool
    {
        return $this->status === 'AUTHORIZED';
    }
}
