---
provider: manual
pr:
round: 1
round_created_at: 2026-06-12T17:21:11Z
status: resolved
file: database/migrations/2026_06_12_000001_backfill_payment_method_card_to_credit_on_daily_service_entries.php
line: 14
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: Backfill migration silently corrupts data on MySQL production

## Review Comment

The backfill migration runs **before** the `ALTER TABLE` migration that changes the ENUM, and tries to write `'credit'` to a column whose ENUM is still `('cash','pix','card','mixed')`. The value `'credit'` is not in the old ENUM, so the write is invalid.

On SQLite (the test environment) the column is `TEXT` and the UPDATE works — this is why the test suite (689 passing) does not catch the issue. On the MySQL production deploy the behaviour is:

- **With default `sql_mode` (STRICT_TRANS_TABLES, common in MySQL 5.7+/8.0):** the UPDATE throws `ERROR 1265 (Data truncated for column 'payment_method')`. The migration fails; depending on `migrate --force` flags, the deploy halts.
- **With the `withoutCheckConstraints` helper (which sets `sql_mode = ''`):** the strict check is disabled, MySQL silently coerces the invalid value to the empty string. The migration reports "Backfilled N rows" and the row's `payment_method` becomes `''` instead of `'credit'`. Data is lost and the log falsely reports success.

The same problem affects:
- `database/migrations/2026_06_12_000002_backfill_payment_method_card_to_credit_on_cash_transactions.php` (same pattern, same MySQL failure)
- The `down()` methods of both migrations: trying to write `'card'` to a column whose ENUM is currently the *new* set fails symmetrically.

**Why this contradicts the TechSpec / ADR-005:** ADR-005 motivates "backfill first, then DDL" with "if the DDL fails, the backfill is already safe to re-run". That reasoning assumes the backfill is writing a value *already in the ENUM* (i.e., the value was always there). Here the backfill is **changing** the value to a brand-new token that the column does not yet allow — so the backfill needs the new ENUM in place first. The TechSpec build order is wrong for this specific case (changing a value is not the same as removing a value).

**Suggested fix:** reverse the order of the two steps per table, or do both in the same migration:
- Option A (minimum diff): swap the timestamps so the DDL migration sorts first, and the backfill sorts second. Rename `2026_06_12_000003` to `2026_06_12_000001` and `2026_06_12_000001` to `2026_06_12_000003`, and the same for the cash-transactions pair.
- Option B (cleanest): in the DDL migration, keep the old ENUM value `('cash','pix','card','mixed')` and **add** the new values: `ENUM('cash','pix','card','credit','debit','mixed')`. Run that first. Then the backfill UPDATE writes `'credit'` (now valid) and the final DDL strips `'card'` from the ENUM. Three migrations per table, but each is single-purpose and atomic.
- Also remove the `withoutCheckConstraints` helper — it is dead code on SQLite (no CHECK constraints exist on a TEXT column) and actively harmful on MySQL (masks data corruption by disabling strict mode).
- Add a test that simulates MySQL strict ENUM behaviour (e.g., a check-constraint trigger on SQLite, or a dedicated MySQL CI job) so this regression is caught before the prod deploy.

## Triage

- Decision: `VALID`
- Status: `critical`

### Root cause

The backfill migration runs the UPDATE `SET payment_method = 'credit'` for rows where `payment_method = 'card'` **before** the DDL migration alters the MySQL ENUM to include `'credit'`. On SQLite (TEXT column) this works silently. On MySQL, the UPDATE either errors or silently corrupts data to an empty string.

The same problem affects the `down()` methods in reverse: they try to write `'card'` to a column whose ENUM has already dropped `'card'`.

Additionally, the `withoutCheckConstraints` helper is actively harmful: on MySQL it disables strict mode (`sql_mode = ''`), causing silent data truncation instead of a hard error.

### Fix approach

Replace the 4 broken migrations with 2 self-contained, fully reversible migrations (one per table). Each migration:

1. **Expands** the ENUM to include both old and new values (`'card'` + `'credit','debit'`)
2. **Backfills** data (`card` → `credit`)
3. **Contracts** the ENUM to remove the old value (`'card'`)
4. Does the same in reverse for `down()`

This eliminates cross-migration ordering issues entirely and makes each migration correct in both directions. The `withoutCheckConstraints` helper is removed entirely.

Files changed:
- `database/migrations/2026_06_12_000001_backfill_payment_method_card_to_credit_on_daily_service_entries.php` → deleted (replaced)
- `database/migrations/2026_06_12_000002_backfill_payment_method_card_to_credit_on_cash_transactions.php` → deleted (replaced)
- `database/migrations/2026_06_12_000003_change_payment_method_enum_on_daily_service_entries.php` → deleted (replaced)
- `database/migrations/2026_06_12_000004_change_payment_method_enum_on_cash_transactions.php` → deleted (replaced)
- `database/migrations/2026_06_12_000001_update_payment_method_on_daily_service_entries.php` → created (combined)
- `database/migrations/2026_06_12_000002_update_payment_method_on_cash_transactions.php` → created (combined)
- `tests/Feature/Api/PaymentMethodBackfillTest.php` → updated file paths
- `tests/Feature/Api/PaymentMethodEnumChangeTest.php` → updated file paths
