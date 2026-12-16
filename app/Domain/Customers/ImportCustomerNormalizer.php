<?php

namespace App\Domain\Customers;

use DateTimeImmutable;
use DateTimeInterface;

final class ImportCustomerNormalizer
{
    public static function phoneKey(mixed $phone): string
    {
        $digits = preg_replace('/\D/u', '', (string) $phone);
        if (in_array(strlen($digits), [12, 13], true) && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    public function normalize(array $input): array
    {
        $values = [
            'name' => trim((string) ($input['name'] ?? '')),
            'phone' => self::phoneKey($input['phone'] ?? ''),
            'email' => $this->optional($input['email'] ?? null),
            'birth_date' => null,
            'notes' => $this->optional($input['notes'] ?? null),
        ];
        $reasons = [];
        if ($values['name'] === '' || mb_strlen($values['name']) > 255) {
            $reasons['name'] = 'invalid_name';
        }
        if (! in_array(strlen($values['phone']), [10, 11], true)) {
            $reasons['phone'] = 'invalid_phone';
        }
        if ($values['email'] !== null && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $reasons['email'] = 'invalid_email';
        }
        $birth = $input['birth_date'] ?? null;
        if ($birth instanceof DateTimeInterface) {
            $values['birth_date'] = $birth->format('Y-m-d');
        } elseif ($this->optional($birth) !== null) {
            $birth = trim((string) $birth);
            foreach (['Y-m-d', 'd/m/Y'] as $format) {
                $date = DateTimeImmutable::createFromFormat('!'.$format, $birth);
                if ($date !== false && $date->format($format) === $birth) {
                    $values['birth_date'] = $date->format('Y-m-d');
                    break;
                }
            }
            if ($values['birth_date'] === null) {
                $reasons['birth_date'] = 'invalid_birth_date';
            }
        }

        return ['values' => $values, 'key' => $values['phone'], 'reasons' => $reasons];
    }

    private function optional(mixed $value): ?string
    {
        return $value === null || trim((string) $value) === '' ? null : (string) $value;
    }
}
