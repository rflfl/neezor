---
provider: manual
pr:
round: 2
round_created_at: 2026-06-12T01:12:00Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 145
severity: high
author: claude-code
provider_ref:
---

# Issue 006: `catch (QueryException)` error-message sniff is MySQL-only

## Review Comment

In `DailyServiceEntryController::store` (line 144-153), the catch block for the unique-constraint race uses a substring match against the database driver's error message:

```php
} catch (QueryException $e) {
    if (str_contains($e->getMessage(), 'daily_service_entries_appointment_id_unique')) {
        return response()->json([...], 422);
    }
    throw $e;
}
```

The substring `daily_service_entries_appointment_id_unique` is the **MySQL index name** (set in `2026_06_11_212159_add_unique_index_to_daily_service_entries_appointment_id.php`). It appears in MySQL errors like:

```
SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '...' for key 'daily_service_entries_appointment_id_unique'
```

**It does NOT appear in SQLite errors**, which format the same condition as:

```
SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: daily_service_entries.appointment_id
```

Confirmed empirically by running both inserts in this environment — the SQLite message contains `daily_service_entries.appointment_id`, never the index name. The catch falls through to `throw $e;`, which surfaces as a 500 to the client.

Three consequences:

1. **Dev/test/CI environment (SQLite) is broken.** The test suite never exercises this code path (the existing `test_db_unique_index_on_daily_service_entries_appointment_id_throws_query_exception` bypasses the controller with a direct factory insert), so the broken catch is invisible in CI. A real race in dev/staging would return 500.
2. **Behavior diverges between dev and prod.** Engineers working locally on SQLite see 500s on duplicate, prod users see 422s. The contract that "duplicate launches are always 422" is not portable.
3. **Future DB migrations are fragile.** PostgreSQL formats the same condition as `duplicate key value violates unique constraint "daily_service_entries_appointment_id_unique"` (it DOES include the name, but in different casing/quote style), and the substring search would still work. But a future move to a driver that doesn't include the index name would break the catch silently.

Fix: detect the unique violation on a more stable signal — the SQLSTATE class 23 (integrity constraint violation) and the column name `appointment_id`, plus inspect the underlying error code (`$e->errorInfo[1]` is 1062 in MySQL, 19 in SQLite, 23505 in PostgreSQL):

```php
} catch (QueryException $e) {
    $sqlState = $e->errorInfo[0] ?? null;
    $driverCode = $e->errorInfo[1] ?? null;
    $isUniqueViolation = $sqlState === '23000' && in_array($driverCode, [1062, 19, 23505], true);
    $messageMentionsAppointmentId = str_contains($e->getMessage(), 'appointment_id')
        && (str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'unique'));

    if ($isUniqueViolation && $messageMentionsAppointmentId) {
        return response()->json([
            'message' => 'Já existe um lançamento para este agendamento.',
            'errors' => ['appointment_id' => ['Já existe um lançamento para este agendamento.']],
        ], 422);
    }

    throw $e;
}
```

This is portable across MySQL, SQLite, and PostgreSQL.

## Triage

- Decision: `valid`
- Root cause: Error message sniff uses MySQL index name (`daily_service_entries_appointment_id_unique`) which never appears in SQLite errors. SQLite formats as `UNIQUE constraint failed: daily_service_entries.appointment_id`.
- Fix: Replace with portable detection using SQLSTATE 23000 + driver error codes (1062/19/23505) + message check for `appointment_id` with `UNIQUE`/`unique`.
- Test impact: Existing `test_unique_index_on_daily_service_entries_appointment_id_blocks_duplicate` covers 422 response via `exists()` pre-check. Adding `test_store_duplicate_appointment_id_race_condition_returns_422` to exercise the catch block by bypassing the `exists()` check with Mockery.
