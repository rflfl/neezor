<?php

namespace Tests\Unit\Domain\Services;

use App\Domain\Services\ImportServiceNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImportServiceNormalizerTest extends TestCase
{
    public static function invalid(): array
    {
        return [
            [['name' => ''], 'name', 'invalid_name'],
            [['name' => str_repeat('á', 256)], 'name', 'invalid_name'],
            [['duration' => 4], 'duration', 'invalid_duration'],
            [['duration' => 481], 'duration', 'invalid_duration'],
            [['duration' => 5.5], 'duration', 'invalid_duration'],
            [['duration' => null], 'duration', 'invalid_duration'],
            [['price' => null], 'price', 'invalid_price'],
            [['price' => '-1'], 'price', 'invalid_price'],
            [['price' => '1.234,56'], 'price', 'invalid_price'],
            [['price' => '1,234.56'], 'price', 'invalid_price'],
            [['price' => '1.123'], 'price', 'invalid_price'],
            [['price' => '=1+1'], 'price', 'invalid_price'],
            [['professional_percentage' => null], 'professional_percentage', 'invalid_percentage'],
            [['salon_percentage' => -1], 'salon_percentage', 'invalid_percentage'],
            [['professional_percentage' => 101], 'professional_percentage', 'invalid_percentage'],
            [['professional_percentage' => 49], 'salon_percentage', 'percentage_sum_must_be_100'],
            [['professional_percentage' => '49.999999999999999999'], 'salon_percentage', 'percentage_sum_must_be_100'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_or_missing_fields_are_errors(array $input, string $field, string $code): void
    {
        $result = (new ImportServiceNormalizer)->normalize($input + $this->valid());
        $this->assertSame([$field => $code], $result['reasons']);
        if ((array_key_exists($field, $input) && $input[$field] === null) || in_array($field, ['price', 'duration'], true)) {
            $this->assertNull($result['values'][$field === 'duration' ? 'duration_minutes' : $field]);
        }
    }

    public static function validCases(): array
    {
        return [[5, '1234.56', 0, 100, '1234.56'], [480, '1234,56', 100, 0, '1234.56'], [30, '0', '33.33', '66.67', '0.00']];
    }

    #[DataProvider('validCases')]
    public function test_valid_boundaries_and_values(int $duration, string $price, int|string $professional, int|string $salon, string $expected): void
    {
        $result = (new ImportServiceNormalizer)->normalize(['duration' => $duration, 'price' => $price, 'professional_percentage' => $professional, 'salon_percentage' => $salon] + $this->valid());
        $this->assertSame([], $result['reasons']);
        $this->assertSame(['name' => 'Corte Feminino', 'duration_minutes' => $duration, 'price' => $expected, 'professional_percentage' => (string) $professional, 'salon_percentage' => (string) $salon], $result['values']);
        $this->assertSame('corte feminino', $result['key']);
    }

    public function test_name_length_accents_and_literal_text(): void
    {
        $normalizer = new ImportServiceNormalizer;
        $this->assertSame([], $normalizer->normalize(['name' => str_repeat('á', 255)] + $this->valid())['reasons']);
        $this->assertSame('pé', ImportServiceNormalizer::nameKey(' PÉ '));
        $this->assertNotSame(ImportServiceNormalizer::nameKey('pé'), ImportServiceNormalizer::nameKey('pe'));
        $this->assertSame('=1+1', $normalizer->normalize(['name' => '=1+1'] + $this->valid())['values']['name']);
    }

    private function valid(): array
    {
        return ['name' => ' Corte  Feminino ', 'duration' => 30, 'price' => '50', 'professional_percentage' => 50, 'salon_percentage' => 50];
    }
}
