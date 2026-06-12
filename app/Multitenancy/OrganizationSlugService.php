<?php

namespace App\Multitenancy;

use App\Models\Organization;
use Illuminate\Support\Str;
use InvalidArgumentException;

class OrganizationSlugService
{
    /**
     * Reserved subdomains that cannot be used as organization slugs.
     * They are reserved by infrastructure (apex marketing site, api
     * server, admin tools, mail services, etc.) and would shadow real
     * tenants if assigned to an organization.
     *
     * Kept in sync with the reserved-subdomain check inside
     * SubdomainTenantFinder and the matching entry in
     * config/multitenancy.php.
     */
    public const RESERVED_SLUGS = [
        'www',
        'app',
        'api',
        'admin',
        'mail',
        'ftp',
        'smtp',
        'pop',
        'imap',
        'cdn',
        'static',
        'assets',
    ];

    /**
     * Lower bound for slug length after normalization.
     */
    public const MIN_LENGTH = 2;

    /**
     * Upper bound for slug length after normalization.
     * DNS labels are limited to 63 chars; we use 60 to leave headroom.
     */
    public const MAX_LENGTH = 60;

    /**
     * Normalize a free-form name into a DNS-safe subdomain slug.
     *
     * Steps:
     *   1. Str::slug() — strips accents, lowercases, replaces
     *      non-alphanumerics with hyphens.
     *   2. Trim leading/trailing hyphens and collapse runs of hyphens.
     *   3. Fall back to the literal "salao" if normalization produces
     *      an empty string (e.g. name was "---" or only emoji).
     *   4. Truncate to MAX_LENGTH, but never split a trailing "-1",
     *      "-2", … collision suffix in half.
     */
    public function normalize(?string $value): string
    {
        if ($value === null || $value === '') {
            return 'salao';
        }

        $base = Str::slug($value);

        if ($base === '') {
            return 'salao';
        }

        $base = $this->collapseHyphens($base);

        if ($base === '') {
            return 'salao';
        }

        $base = substr($base, 0, self::MAX_LENGTH);
        $base = rtrim($base, '-');

        if (strlen($base) < self::MIN_LENGTH) {
            return 'salao';
        }

        return $base;
    }

    /**
     * Generate a unique slug for a new organization, given a free-form
     * name. Mirrors the Str::slug pipeline above and appends -1, -2,
     * ... on collision against any org (including soft-deleted).
     */
    public function generateUnique(string $name): string
    {
        $base = $this->normalize($name);
        $candidate = $base;
        $counter = 1;

        while (Organization::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $this->withSuffix($base, $counter++);
        }

        return $candidate;
    }

    /**
     * Generate a unique slug while preserving the provided candidate
     * (e.g. an admin-supplied override), falling back to
     * generateUnique() if the override is missing or invalid.
     *
     * The override is only accepted when it is ALREADY a valid DNS
     * label (lowercase alnum + hyphens, no leading/trailing hyphen).
     * We do NOT silently normalize overrides that contain spaces,
     * uppercase, or punctuation — that would mask user error. The
     * caller is expected to send a clean slug; otherwise we fall back
     * to generating from the human-readable name.
     */
    public function generateUniqueWithOverride(?string $override, string $fallbackName): string
    {
        if ($override === null || $override === '') {
            return $this->generateUnique($fallbackName);
        }

        $candidate = strtolower(trim($override));

        if (! $this->isValid($candidate) || $this->isReserved($candidate)) {
            return $this->generateUnique($fallbackName);
        }

        $counter = 1;

        while (Organization::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $this->withSuffix($candidate, $counter++);
        }

        return $candidate;
    }

    /**
     * Validate that a slug is safe to use as a subdomain.
     * Returns true if valid; throws InvalidArgumentException otherwise.
     */
    public function ensureValid(string $slug): bool
    {
        if (! $this->isValid($slug)) {
            throw new InvalidArgumentException(
                "Slug '{$slug}' is not a valid DNS subdomain."
            );
        }

        if ($this->isReserved($slug)) {
            throw new InvalidArgumentException(
                "Slug '{$slug}' is reserved by the platform."
            );
        }

        return true;
    }

    public function isValid(string $slug): bool
    {
        $length = strlen($slug);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{0,'.(self::MAX_LENGTH - 2).'}[a-z0-9])$/', $slug);
    }

    public function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED_SLUGS, true);
    }

    /**
     * Validate a slug against a regex safe for use in FormRequest::rules().
     * - Lowercase alphanumeric and hyphens only.
     * - Must start and end with an alphanumeric.
     * - Length between MIN_LENGTH and MAX_LENGTH.
     */
    public static function validationRule(): string
    {
        return 'regex:/^[a-z0-9](?:[a-z0-9-]{0,'.(self::MAX_LENGTH - 2).'}[a-z0-9])$/|min:'.self::MIN_LENGTH.'|max:'.self::MAX_LENGTH;
    }

    /**
     * Append a numeric suffix to a base slug while respecting
     * MAX_LENGTH (DNS label cap is 63 chars; we leave 3 chars of
     * headroom for "-NN" or "-NNN" collision suffixes).
     */
    protected function withSuffix(string $base, int $counter): string
    {
        $suffix = '-'.$counter;
        $maxBase = self::MAX_LENGTH - strlen($suffix);
        $base = substr($base, 0, $maxBase);
        $base = rtrim($base, '-');

        return $base.$suffix;
    }

    /**
     * Collapse runs of hyphens and trim leading/trailing hyphens.
     */
    protected function collapseHyphens(string $value): string
    {
        $value = preg_replace('/-+/', '-', $value) ?? $value;

        return trim($value, '-');
    }
}
