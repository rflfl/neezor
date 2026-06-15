---
status: completed
title: "Add DDL migrations: change `ENUM` + composite index"
type: backend
complexity: medium
dependencies:
  - task_06
---

# Task 07: Add DDL migrations: change `ENUM` + composite index

## Overview
Adds two new migration files — one per affected table — that change the `payment_method` `ENUM` to the new 5-value set on MySQL (no-op on SQLite), and adds the composite index `(organization_id, payment_status, service_date, payment_method)` on `daily_service_entries` to cover the new ReportsController aggregation. The DDL is wrapped in a driver check so SQLite tests see a no-op.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST add two new migration files under `database/migrations/`, one per affected table, each running `ALTER TABLE ... MODIFY payment_method ENUM('cash','pix','credit','debit','mixed') NULL` on MySQL only
- MUST add the composite index `(organization_id, payment_status, service_date, payment_method)` on `daily_service_entries` in the same daily-entries DDL migration (per TechSpec build order step 10, consolidated here)
- MUST wrap the DDL in `if (DB::getDriverName() === 'mysql') { ... }` so SQLite tests do not error
- MUST include a `down()` method that runs the inverse `MODIFY` to the old `ENUM('cash','pix','card','mixed')` (also MySQL-only)
- MUST use raw `DB::statement(...)` rather than `Schema::table(...)->change()` per ADR-005 implementation notes
- MUST run after the backfill migrations (task 06) — Laravel's timestamp-ordering ensures this
- MUST ship with a migration test asserting the new ENUM accepts the new values and rejects the old `'card'`
- MUST NOT add a `Schema::table()->change()` dependency on `doctrine/dbal` (out of stack convention)
</requirements>

## Subtasks
- [ ] 7.1 Create `database/migrations/YYYY_MM_DD_HHMMSS_change_payment_method_enum_on_daily_service_entries.php` with MySQL-only `MODIFY` and the composite index
- [ ] 7.2 Create `database/migrations/YYYY_MM_DD_HHMMSS_change_payment_method_enum_on_cash_transactions.php` with MySQL-only `MODIFY`
- [ ] 7.3 Add the composite index `(organization_id, payment_status, service_date, payment_method)` to the daily-entries migration (in the SQLite branch — SQLite supports `CREATE INDEX`; on MySQL it's part of the `ALTER TABLE`)
- [ ] 7.4 Add `down()` methods to both migrations that revert the ENUM and (on daily-entries) drop the index
- [ ] 7.5 Add a `PaymentMethodEnumChangeTest` that asserts: (a) on MySQL, the new values are accepted and `'card'` is rejected; (b) on SQLite, the migration is a no-op; (c) the index exists on `daily_service_entries`
- [ ] 7.6 Run `php artisan migrate:fresh` and `php artisan migrate:rollback` in the dev environment to verify reversibility
- [ ] 7.7 Run `composer run test` and confirm all green

## Implementation Details
See TechSpec "Development Sequencing" step 7 and step 10 (consolidated). The DDL is the second half of ADR-005's two-migration deploy. Per AGENTS.md, prod is MySQL 8.0+ where `ALGORITHM=INPLACE, LOCK=NONE` is supported; the migration does not need to specify these flags (they are MySQL server-side decisions) but the deploy docs should note the low-traffic-window requirement for older MySQL.

### Relevant Files
- `database/migrations/YYYY_MM_DD_HHMMSS_change_payment_method_enum_on_daily_service_entries.php` — new (DDL + composite index)
- `database/migrations/YYYY_MM_DD_HHMMSS_change_payment_method_enum_on_cash_transactions.php` — new (DDL)
- `database/migrations/2026_04_24_023822_create_daily_service_entries_table.php` — reference (current enum + existing indexes on L29–30)
- `database/migrations/2026_04_29_203909_create_cash_transactions_table.php` — reference (current enum on L17)

### Dependent Files
- `app/Support/PaymentMethod.php` — the new ENUM set MUST match `PaymentMethod::ALL` exactly
- `app/Http/Controllers/Api/ReportsController.php` (task 08) — depends on the new index for the aggregation query performance; depends on the new ENUM values being storable
- `database/migrations/*backfill*` (task 06) — the backfill MUST run before this DDL; Laravel timestamp ordering enforces this

### Related ADRs
- [ADR-002: Split payment_method.card into credit and debit](../adrs/adr-002.md) — defines the new ENUM values
- [ADR-005: Two-migration enum change (backfill then ALTER)](../adrs/adr-005.md) — direct implementation (DDL half)

## Deliverables
- 2 new migration files (DDL only, plus composite index on the daily-entries one)
- 1 new migration test (`PaymentMethodEnumChangeTest`)
- Unit + integration tests with 80%+ coverage **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] `PaymentMethodEnumChangeTest::test_mysql_modify_accepts_new_values` — on the MySQL connection (skipped on SQLite), insert `credit`/`debit`/`mixed` into `daily_service_entries.payment_method`; assert the inserts succeed
  - [ ] `PaymentMethodEnumChangeTest::test_mysql_modify_rejects_old_card_value` — on MySQL, attempt to insert `'card'`; assert it fails (no driver-level error swallowing)
  - [ ] `PaymentMethodEnumChangeTest::test_sqlite_migration_is_noop` — on SQLite, run `up()`; assert no DDL error
  - [ ] `PaymentMethodEnumChangeTest::test_composite_index_exists_on_daily_service_entries` — query `information_schema.statistics` (MySQL) or `pragma index_list` (SQLite) and assert the index `(organization_id, payment_status, service_date, payment_method)` exists
  - [ ] `PaymentMethodEnumChangeTest::test_migration_is_reversible` — run `up()` then `down()`; assert rollback succeeds
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- Both new DDL migrations exist and run cleanly under `php artisan migrate:fresh` (SQLite no-op; MySQL applies the new ENUM)
- Composite index exists on `daily_service_entries` after migration
- Migration test passes
- `composer run test` (97 + new) is green
- No data is changed in this task (DDL only)
