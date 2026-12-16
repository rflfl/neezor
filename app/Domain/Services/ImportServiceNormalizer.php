<?php

namespace App\Domain\Services;

final class ImportServiceNormalizer
{
    public static function nameKey(mixed $name): string
    {
        return mb_strtolower(self::name($name), 'UTF-8');
    }

    private static function name(mixed $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $name));
    }

    public function normalize(array $input): array
    {
        $name = self::name($input['name'] ?? '');
        $values = ['name' => $name, 'duration_minutes' => null, 'price' => null, 'professional_percentage' => null, 'salon_percentage' => null];
        $reasons = [];
        if ($name === '' || mb_strlen($name) > 255) {
            $reasons['name'] = 'invalid_name';
        }
        $duration = trim((string) ($input['duration'] ?? ''));
        if (! preg_match('/^\d+$/D', $duration) || (float) $duration < 5 || (float) $duration > 480) {
            $reasons['duration'] = 'invalid_duration';
        } else {
            $values['duration_minutes'] = (int) $duration;
        }
        $price = trim((string) ($input['price'] ?? ''));
        if (! preg_match('/^\d+(?:[.,]\d{1,2})?$/D', $price)) {
            $reasons['price'] = 'invalid_price';
        } else {
            [$whole, $fraction] = array_pad(explode('.', str_replace(',', '.', $price)), 2, '');
            $values['price'] = (ltrim($whole, '0') ?: '0').'.'.str_pad($fraction, 2, '0');
        }
        foreach (['professional_percentage', 'salon_percentage'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if (! preg_match('/^\d+(?:[.,]\d+)?$/D', $value) || (float) str_replace(',', '.', $value) > 100) {
                $reasons[$field] = 'invalid_percentage';
            } else {
                $values[$field] = str_replace(',', '.', $value);
            }
        }
        if ($values['professional_percentage'] !== null && $values['salon_percentage'] !== null
            && ! $this->sumIs100($values['professional_percentage'], $values['salon_percentage'])) {
            $reasons['salon_percentage'] = 'percentage_sum_must_be_100';
        }

        return ['values' => $values, 'key' => self::nameKey($name), 'reasons' => $reasons];
    }

    private function sumIs100(string $left, string $right): bool
    {
        [$leftWhole, $leftFraction] = array_pad(explode('.', $left), 2, '');
        [$rightWhole, $rightFraction] = array_pad(explode('.', $right), 2, '');
        $length = max(strlen($leftFraction), strlen($rightFraction));
        $leftFraction = str_pad($leftFraction, $length, '0');
        $rightFraction = str_pad($rightFraction, $length, '0');
        $carry = 0;
        for ($index = $length - 1; $index >= 0; $index--) {
            $sum = (int) $leftFraction[$index] + (int) $rightFraction[$index] + $carry;
            if ($sum % 10 !== 0) {
                return false;
            }
            $carry = intdiv($sum, 10);
        }

        return (int) $leftWhole + (int) $rightWhole + $carry === 100;
    }
}
