---
provider: manual
pr:
round: 8
round_created_at: 2026-06-15T03:11:10Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 30
severity: low
author: claude-code
provider_ref:
---

# Issue 032: `DailyServiceEntryController` and `ReportsController` handle `DateRange::parseOrFail` return value differently

## Review Comment

`DateRange::parseOrFail` returns a `[$startDate, $endDate]` pair of `Carbon` objects with `startOfDay()` and `endOfDay()` applied. The two callers handle the return value differently:

**`ReportsController::__invoke()` (line 37-38):** uses the Carbon objects directly:

```php
$periodEntries = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
    ->where('payment_status', 'paid');
```

**`DailyServiceEntryController::index()` (line 30):** converts back to date strings via `toDateString()`:

```php
$query->whereBetween('service_date', [$startDate->toDateString(), $endDate->toDateString()]);
```

Both work correctly today because `service_date` is a `$table->date('service_date')` column (`database/migrations/2026_04_24_023822_create_daily_service_entries_table.php:19`) — MySQL compares the date part regardless of whether the query parameter carries a time component. But the two approaches have materially different semantics if the column type ever changes to `datetime` (or if a future migration adds a `service_at` column alongside):

- Carbon objects → `WHERE service_date BETWEEN '2026-01-01 00:00:00' AND '2026-01-31 23:59:59'` — *inclusive* of the entire last day
- Date strings → `WHERE service_date BETWEEN '2026-01-01' AND '2026-01-31'` — *exclusive* of everything after `00:00:00` on the last day

A future migration that widens the column to `datetime` (e.g., to support sub-day timesheet granularity) would silently drop the last day's paid entries from `DailyServiceEntryController::index()` while preserving them in `ReportsController::__invoke()`. The two endpoints would report different numbers for the same date range, and the divergence would only show up as a customer complaint about a "missing" entry, not a test failure.

The helper already returns Carbon objects with the inclusive bounds — the `DailyServiceEntryController` is discarding the helper's intent. The fix is to drop the `toDateString()` conversion:

```php
if ($request->start_date || $request->end_date) {
    [$startDate, $endDate] = DateRange::parseOrFail($request);
    $query->whereBetween('service_date', [$startDate, $endDate]);
}
```

This brings the controller into parity with `ReportsController` and with the helper's own contract. The `service_date` column comparison remains correct (Eloquent converts the Carbon to a string in the generated SQL), and the future-proofing is free.

This is a design consistency fix, not a current bug — for a `date` column, both forms produce the same query result. The risk is latent and would only surface on a schema change. The fix is one-line and worth doing while the helper is fresh.

## Triage

- Decision: `VALID`
- Notes: `DateRange::parseOrFail()` returns Carbon with `startOfDay()`/`endOfDay()` — the helper's contract. All other callers (`ReportsController`, `DashboardController`) pass Carbon directly. `DailyServiceEntryController::index()` was the sole caller converting to date strings with `toDateString()`, silently discarding the inclusive-bounds intent. For a `date` column both forms produce identical SQL results, but if the column ever changes to `datetime`, the `toDateString()` form would exclude entries after `00:00:00` on the last day. Fix is removing `->toDateString()` calls — a one-line change bringing parity with every other caller.
