<?php

namespace Tests\Unit\Support;

use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DateRangeTest extends TestCase
{
    // isValidDate
    public function test_is_valid_date_accepts_valid_format(): void
    {
        $this->assertTrue(DateRange::isValidDate('2026-06-14'));
        $this->assertTrue(DateRange::isValidDate('2026-01-01'));
        $this->assertTrue(DateRange::isValidDate('2024-02-29'));
    }

    public function test_is_valid_date_rejects_invalid_format(): void
    {
        $this->assertFalse(DateRange::isValidDate('2026-6-01'));
        $this->assertFalse(DateRange::isValidDate('2026/06/14'));
        $this->assertFalse(DateRange::isValidDate('14-06-2026'));
        $this->assertFalse(DateRange::isValidDate('not-a-date'));
    }

    public function test_is_valid_date_rejects_semantically_invalid_dates(): void
    {
        $this->assertFalse(DateRange::isValidDate('2026-13-01'));
        $this->assertFalse(DateRange::isValidDate('2026-01-32'));
        $this->assertFalse(DateRange::isValidDate('2026-00-15'));
        $this->assertFalse(DateRange::isValidDate('2025-02-29'));
    }

    public function test_is_valid_date_rejects_non_string(): void
    {
        $this->assertFalse(DateRange::isValidDate(''));
    }

    // parseSingleOrFail
    public function test_parse_single_or_fail_returns_carbon_for_valid_date(): void
    {
        $result = DateRange::parseSingleOrFail('date', '2026-06-14');
        $this->assertInstanceOf(Carbon::class, $result);
        $this->assertSame('2026-06-14', $result->format('Y-m-d'));
    }

    public function test_parse_single_or_fail_throws_for_invalid_format(): void
    {
        $this->expectException(ValidationException::class);

        DateRange::parseSingleOrFail('date', '2026/06/14');
    }

    public function test_parse_single_or_fail_throws_for_non_string(): void
    {
        $this->expectException(ValidationException::class);

        DateRange::parseSingleOrFail('date', null);
    }

    public function test_parse_single_or_fail_throws_with_correct_field_and_message(): void
    {
        try {
            DateRange::parseSingleOrFail('custom_field', 'invalid');
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertArrayHasKey('custom_field', $errors);
            $this->assertStringContainsString('custom_field', $errors['custom_field'][0]);
            $this->assertStringContainsString('YYYY-MM-DD', $errors['custom_field'][0]);
        }
    }

    public function test_parse_single_or_fail_returns_carbon_and_preserves_time(): void
    {
        $result = DateRange::parseSingleOrFail('date', '2026-06-14');
        $this->assertSame('00:00:00', $result->format('H:i:s'));
    }
}
