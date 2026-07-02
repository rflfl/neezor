<?php

namespace App\Services\Billing;

final class CapDecision
{
    public function __construct(
        public readonly bool $allowed,
        public readonly ?int $cap,
        public readonly int $used,
    ) {}

    public static function allowed(?int $cap, int $used): self
    {
        return new self(true, $cap, $used);
    }

    public static function blocked(int $cap, int $used): self
    {
        return new self(false, $cap, $used);
    }

    public static function unlimited(): self
    {
        return new self(true, null, 0);
    }
}
