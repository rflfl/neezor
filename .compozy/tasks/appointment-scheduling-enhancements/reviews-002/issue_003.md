---
provider: manual
pr:
round: 2
round_created_at: 2026-06-17T14:10:21Z
status: resolved
file: app/Http/Controllers/Api/AppointmentController.php
line: 160
severity: low
author: claude-code
provider_ref:
---

# Issue 003: Dead `new Collection` assignment in storeSeries

## Review Comment

`AppointmentController::storeSeries` (line 160) declares:

```php
$sessions = new Collection;

try {
    [$sessions, $conflicts] = DB::transaction(function () use (...) {
        $created = new Collection;
        ...
        return [$created, $conflicts];
    });
} catch (\RuntimeException $e) { ... }
```

The `$sessions = new Collection;` on line 160 is unconditionally overwritten by the destructuring assignment on line 163. The initial value is never read. It was likely left over from an earlier draft of the series branch (the new test for the `useSession` race condition was added in commit `73c7beed`, which may have introduced the try/catch wrapper without removing the pre-existing initializer).

The dead initializer is harmless but misleading to readers (and to static analysis if it ever gets enabled). The reviewer instinct when seeing `$sessions = new Collection;` followed immediately by `try { [$sessions, ...] = ... }` is to wonder whether the try/catch can leave `$sessions` uninitialized — it cannot, because the `try` body always assigns. Removing the dead line makes the flow obvious.

## Suggested fix

Delete line 160 (and let `[$sessions, $conflicts] = DB::transaction(...)` be the only assignment). Alternatively, move the declaration to just before the try block as `/** @var Collection $sessions */` with a docblock to satisfy static analyzers.

## Triage

- Decision: `valid`
- Notes: Confirmed at `app/Http/Controllers/Api/AppointmentController.php:160` that `$sessions = new Collection;` is the only statement before `try { [$sessions, $conflicts] = DB::transaction(...); } catch (...) { ... }`. The initializer is unconditionally overwritten by the destructuring assignment on line 163, and the `try` body always assigns (the `DB::transaction` callback unconditionally returns `[$created, $conflicts]`), so the initial value is never read. The `catch` re-throws via `ValidationException::withMessages`, so the surrounding function does not continue with an unset `$sessions` either. Fix: delete the dead line so the only assignment is the destructuring on line 163. No tests are required — the change is a code-quality cleanup that does not alter behavior, and the existing `AppointmentSeriesTest` (notably `test_series_creation_is_atomic_on_failure` and `test_returns_422_when_use_session_race_depletes_sessions_remaining_to_zero`) already covers the success and failure paths of the `try/catch` wrapper.
