<?php

namespace App\Services;

use App\Models\Config;

class ConfigService
{
    public static function get(string $key): ?string
    {
        return Config::get($key);
    }

    public static function set(string $key, string $value): void
    {
        Config::set($key, $value);
    }

    public static function currentTermsVersion(): string
    {
        return self::get('terms_version') ?? '1.0.0';
    }

    public static function currentPolicyVersion(): string
    {
        return self::get('policy_version') ?? '1.0.0';
    }
}
