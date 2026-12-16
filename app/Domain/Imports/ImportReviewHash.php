<?php

namespace App\Domain\Imports;

final class ImportReviewHash
{
    public static function make(array $review): string
    {
        return hash('sha256', json_encode(self::canonical($review), JSON_THROW_ON_ERROR));
    }

    private static function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = self::canonical($item);
            }
        }

        return $value;
    }
}
