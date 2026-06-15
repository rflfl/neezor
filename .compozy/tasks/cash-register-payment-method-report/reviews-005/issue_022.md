---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T02:23:39Z
status: resolved
file: app/Support/DateRange.php
line: 9
severity: low
author: claude-code
provider_ref:
---

# Issue 022: `DateRange` class is not `final`; sibling `PaymentMethod` sets the convention

## Review Comment

`app/Support/DateRange.php:9` declares `class DateRange`. The sibling class in the same `App\Support` namespace — `app/Support/PaymentMethod.php:5` — is `final class PaymentMethod`. Both are pure-static utility classes (no instance state, no constructor, no inheritance use-case), so the convention established by `PaymentMethod` is `final`.

Leaving `DateRange` non-final has two concrete consequences:

1. **Subclassing a static utility is an anti-pattern.** A future contributor who needs "DateRangeWithCustomDefaults" can `extends DateRange` and silently override the static methods, bypassing the validation in production code. The static methods become a footgun the type system cannot catch.
2. **Inconsistency in `App\Support`**. `PaymentMethod` and `DateRange` are the two inhabitants of this namespace; they should follow the same shape. The next reader (human or AI) who adds a third support class will look at the two existing ones and pick one as the template — better they pick a consistent one.

The fix is one keyword.

**Suggested fix:**

```php
final class DateRange
{
    public static function parseOrFail(Request $request): array { ... }
    public static function isValidDate(string $date): bool { ... }
}
```

If the project later introduces a `DateRangeInterface` (e.g. to support per-tenant defaults), `DateRange` becomes the `final` default implementation and the interface lives in the same namespace.

Note: this is a stylistic/architectural fix, not a runtime issue. The behavior of the class is unchanged. It is filed as `low` because the inconsistency is small and the fix is mechanical, but the convention is worth enforcing before a third support class lands.

## Triage

- Decision: `VALID`
- Notes: PaymentMethod at app/Support/PaymentMethod.php:5 is indeed `final`. DateRange is the only other class in App\Support and should follow the same convention. Both are pure-static utility classes with no inheritance use-case. Fix: add `final` keyword to class declaration.
- Verification: Full test suite run after fix — 13 pre-existing failures (all in CashRegisterStatusTest, CashRegisterApiTest, DailyServiceEntryPackageSuggestionTest — cash register stale/state logic, unrelated to DateRange). 690 tests pass, 0 failures related to this change.
