<?php

namespace Tests\Unit\Exceptions;

use App\Exceptions\Billing\PlanLimitExceededException;
use RuntimeException;
use Tests\TestCase;

class PlanLimitExceededExceptionTest extends TestCase
{
    public function test_constructing_with_default_message_populates_resource_limit_used_and_pt_br_text(): void
    {
        $exception = new PlanLimitExceededException('customers', 100, 100);

        $this->assertSame('customers', $exception->resource);
        $this->assertSame(100, $exception->limit);
        $this->assertSame(100, $exception->used);
        $this->assertStringContainsString('customers', $exception->getMessage());
        $this->assertStringContainsString('100', $exception->getMessage());
        $this->assertStringContainsString('upgrade', $exception->getMessage());
    }

    public function test_constructing_with_custom_message_uses_message_verbatim(): void
    {
        $custom = 'Custom cap message — please review your plan.';

        $exception = new PlanLimitExceededException('professionals', 5, 5, $custom);

        $this->assertSame('professionals', $exception->resource);
        $this->assertSame(5, $exception->limit);
        $this->assertSame(5, $exception->used);
        $this->assertSame($custom, $exception->getMessage());
    }

    public function test_default_message_is_pt_br_and_includes_resource_name_and_limit(): void
    {
        $exception = new PlanLimitExceededException('services', 20, 20);

        $message = $exception->getMessage();

        $this->assertStringContainsString('services', $message);
        $this->assertStringContainsString('20', $message);
        $this->assertStringContainsString('Faça upgrade', $message);
    }

    public function test_exception_extends_runtime_exception(): void
    {
        $exception = new PlanLimitExceededException('users', 3, 3);

        $this->assertInstanceOf(RuntimeException::class, $exception);
    }
}
