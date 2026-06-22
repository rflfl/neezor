<?php

namespace App\Services\Asaas\Dto;

final readonly class AsaasPixAuthorization
{
    public function __construct(
        public string $id,
        public string $status,
        public ?string $qrCodePayload,
        public ?string $qrCodeImage,
        public ?string $expiresAt,
    ) {}

    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            status: (string) ($payload['status'] ?? 'PENDING'),
            qrCodePayload: isset($payload['qrCodePayload']) ? (string) $payload['qrCodePayload'] : null,
            qrCodeImage: isset($payload['qrCodeImage']) ? (string) $payload['qrCodeImage'] : null,
            expiresAt: isset($payload['expiresAt']) ? (string) $payload['expiresAt'] : null,
        );
    }

    public function isAuthorized(): bool
    {
        return $this->status === 'AUTHORIZED';
    }
}
