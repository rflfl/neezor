---
status: resolved
file: app/Services/ConfigService.php
line: 24
severity: high
author: claude-code
provider_ref:
---

# Issue 001: currentPolicyVersion return type missing void

## Review Comment

The `ConfigService::currentPolicyVersion()` method is declared with return type `void` instead of `string`. The method returns `self::get('policy_version') ?? '1.0.0'`, which is a string, but the method signature says `void`. This causes a type error at runtime — the method will crash if called, because a `void` function cannot return a value.

Compare with `currentTermsVersion()` on line 19, which correctly declares `public static function currentTermsVersion(): string`.

This is a critical bug that prevents the policy consent tracking from functioning. When `recordConsent()` calls `ConfigService::currentPolicyVersion()` to get `'policy_version'`, the system will fail.

## Triage

- Decision: `invalid`
- Notes: The return type `void` on line 24 is a read error by the reviewer. The actual file has `public static function currentPolicyVersion(): string` (line 24) matching the pattern of `currentTermsVersion()` on line 19. The code is correct. No changes needed.
