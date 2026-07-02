<?php

namespace App\Services\Asaas\Dto;

final readonly class AsaasCustomer
{
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public string $cpfCnpj,
    ) {}

    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            name: (string) ($payload['name'] ?? ''),
            email: (string) ($payload['email'] ?? ''),
            cpfCnpj: (string) ($payload['cpfCnpj'] ?? ''),
        );
    }
}
