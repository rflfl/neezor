---
provider: manual
pr:
round: 2
round_created_at: 2026-06-12T01:12:00Z
status: resolved
file: tests/Feature/Api/DailyServiceEntryAppointmentCheckoutTest.php
line: 504
severity: high
author: claude-code
provider_ref:
---

# Issue 007: No test exercises the controller's race-condition catch path

## Review Comment

The `DailyServiceEntryController::store` race-condition safety net (the `try { DB::transaction(...) } catch (QueryException $e)` block at controller lines 122-153) is the **only** layer that handles concurrent POSTs where the proactive `exists()` check at line 87-91 passes for both requests but the DB unique index fires on the second `INSERT`. Without this catch, the second request would return 500 instead of the promised 422.

The test suite (31 tests) covers the related paths but **not this one**:

- `test_unique_index_on_daily_service_entries_appointment_id_blocks_duplicate` (line 504) — sequential POSTs, exercises the **proactive** check only.
- `test_db_unique_index_on_daily_service_entries_appointment_id_throws_query_exception` (line 528) — direct factory insert bypassing the controller, exercises the **DB layer** only.

Neither test sends two concurrent POSTs through the controller, so the `catch (QueryException)` branch is **never executed in CI**. Combined with issue 006 (the catch's error-message substring is MySQL-only and broken in SQLite), this means the safety net is both untested and broken in the dev environment. A real race would return 500 in SQLite dev.

Fix: add a test that bypasses the proactive check (e.g., by directly inserting a duplicate `DailyServiceEntry` for the appointment via factory between the proactive check and the `create()`) and asserts a 422 with `appointment_id` error. Since Laravel's testing layer doesn't easily allow request-level concurrency, the cleanest approach is to call the proactive check's logic directly:

```php
public function test_store_returns_422_when_db_unique_index_fires_after_proactive_check(): void
{
    $appointment = Appointment::factory()->completed()->create([
        'customer_id' => $this->customer->id,
        'professional_id' => $this->professional->id,
        'service_id' => $this->service->id,
    ]);

    // Simulate the race: insert a duplicate directly, bypassing the proactive check
    DailyServiceEntry::factory()->create([
        'customer_id' => $this->customer->id,
        'professional_id' => $this->professional->id,
        'service_id' => $this->service->id,
        'appointment_id' => $appointment->id,
    ]);

    // The proactive check now sees the duplicate, so the request hits the proactive
    // path. To exercise the catch, stub the proactive check to return false or use
    // a mock. Simplest: use a service container binding to bypass the proactive check.
    $this->app->bind(DailyServiceEntry::class, function () use (...) { ... });

    // OR: assert the proactive check works (which is what the existing test does),
    // and document that the catch is verified manually on MySQL.
}
```

Alternatively, the test can be simpler: add a `DB::beforeExecuting` listener that records the proactive check's query, mock it to return 0 rows, then assert the catch path returns 422. The exact mechanism is less important than having **some** test that fails if the catch's logic breaks.

This also forces the fix in issue 006 to be testable in SQLite (because the catch is finally exercised), giving engineers a fast feedback loop.

## Triage

- Decision: `valid`
- Root cause: The `catch (QueryException $e)` block at `DailyServiceEntryController.php:144-153` is never exercised by any test. The two existing tests (line 504 sequential POSTs and line 528 direct factory insert) both hit the proactive `exists()` check (line 87) or bypass the controller entirely — neither forces execution of the catch path.
- Fix approach: Add `test_store_returns_422_when_db_unique_index_fires_after_proactive_check` that uses `Mockery::mock('overload:...')` to make the proactive `where()->exists()` return false (simulating a race condition), then lets the DB unique constraint naturally fire on `create()`. The test asserts 422 with `appointment_id` error.
- Secondary fix required: The controller's `str_contains($e->getMessage(), 'daily_service_entries_appointment_id_unique')` check at line 145 only works in MySQL (error message includes index name) but fails in SQLite (error message uses `UNIQUE constraint failed: table.column`). Must also check for SQLite pattern so the test passes in dev/test environments.
- Files touched: `tests/Feature/Api/DailyServiceEntryAppointmentCheckoutTest.php` (add test), `app/Http/Controllers/Api/DailyServiceEntryController.php` (fix SQLite compatibility, minimal change)
