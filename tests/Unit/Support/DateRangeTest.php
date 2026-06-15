<?php

namespace Tests\Unit\Support;

use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Http\Request;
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

    // parseOrFail
    public function test_parse_or_fail_returns_current_month_when_no_dates_supplied(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 6, 14, 12, 0, 0));

        try {
            $result = DateRange::parseOrFail(Request::create('/api/reports', 'GET'));
            $this->assertCount(2, $result);
            $this->assertSame('2026-06-01', $result[0]->format('Y-m-d'));
            $this->assertSame('2026-06-30', $result[1]->format('Y-m-d'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_parse_or_fail_throws_on_one_sided_range(): void
    {
        $request = Request::create('/api/reports', 'GET', ['start_date' => '2026-01-01']);
        $this->expectException(ValidationException::class);
        DateRange::parseOrFail($request);
    }

    public function test_parse_or_fail_throws_on_array_typed_params(): void
    {
        $request = Request::create('/api/reports', 'GET', [
            'start_date' => ['2026-01-01'],
            'end_date' => ['2026-01-31'],
        ]);
        $this->expectException(ValidationException::class);
        DateRange::parseOrFail($request);
    }

    public function test_parse_or_fail_throws_on_array_typed_params_with_message(): void
    {
        $request = Request::create('/api/reports', 'GET', [
            'start_date' => ['2026-01-01'],
            'end_date' => ['2026-01-31'],
        ]);
        try {
            DateRange::parseOrFail($request);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertArrayHasKey('start_date', $errors);
            $this->assertSame('Parâmetros inválidos.', $errors['start_date'][0]);
        }
    }

    public function test_parse_or_fail_throws_on_invalid_format(): void
    {
        $request = Request::create('/api/reports', 'GET', [
            'start_date' => 'not-a-date',
            'end_date' => '2026-01-31',
        ]);
        $this->expectException(ValidationException::class);
        DateRange::parseOrFail($request);
    }

    public function test_parse_or_fail_throws_when_end_before_start(): void
    {
        $request = Request::create('/api/reports', 'GET', [
            'start_date' => '2026-06-01',
            'end_date' => '2026-05-01',
        ]);
        $this->expectException(ValidationException::class);
        DateRange::parseOrFail($request);
    }

    public function test_parse_or_fail_returns_start_and_end_of_day_carbon_pair(): void
    {
        $request = Request::create('/api/reports', 'GET', [
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ]);
        [$start, $end] = DateRange::parseOrFail($request);
        $this->assertSame('2026-01-01 00:00:00', $start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-01-31 23:59:59', $end->format('Y-m-d H:i:s'));
    }
}
