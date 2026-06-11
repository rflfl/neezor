---
provider: manual
pr:
round: 1
round_created_at: 2026-06-11T02:43:57Z
status: resolved
file: tests/Feature/Api/DailyEntryApiTest.php
line: 296
severity: low
author: claude-code
provider_ref:
---

# Issue 003: New test inserts records via DB::table() instead of the project factory

## Review Comment

The new `test_lancamentos_page_lists_entries_for_selected_date` inserts three `daily_service_entries` rows with raw `\DB::table('daily_service_entries')->insert([...])` calls. The same test file uses `DailyServiceEntry::factory()->create([...])` everywhere else — including the directly adjacent `test_filters_entries_by_date` (line 263), which uses the factory with an explicit `service_date` override and passes.

Bypassing the factory here has two side effects:

1. The test has to manually set `organization_id` (line 298) and `created_at` / `updated_at` (lines 312-313). The `BelongsToOrganization` trait's `creating` hook auto-fills `organization_id` from `TenantManager::getTenantId()`, and the model timestamps would otherwise be set automatically. Doing this by hand is more code and obscures the intent.
2. Style consistency: the eleven existing tests in the file all create entries through the factory. A new contributor reading the file will see two patterns and may copy the wrong one.

**Fix:** use the factory, mirroring the existing `test_filters_entries_by_date` style. The factory accepts a `service_date` override (line 31 of `DailyServiceEntryFactory`) and lets the `BelongsToOrganization` trait fill `organization_id`:

```php
DailyServiceEntry::factory()->count(3)->create([
    'customer_id' => $this->customer->id,
    'professional_id' => $this->professional->id,
    'service_id' => $this->service->id,
    'service_date' => $today,
    'payment_status' => 'pending',
]);
```

The leading `use Illuminate\Support\Facades\DB;` import and the `\DB::` fully-qualified reference can then be removed (which also clears the `fully_qualified_strict_types` and `ordered_imports` pint findings).

## Triage

- Decision: `VALID`
- Notes: Replaced raw `\DB::table()->insert()` with `DailyServiceEntry::factory()->count(3)->create()`. Removed manual `organization_id`, `created_at`, and `updated_at` fields — now auto-filled by BelongsToOrganization trait and Eloquent. Style now matches rest of file. No `use DB` import existed so none needed removal.
- Additional fix: Also had to change `$query->where('service_date', $request->date)` to `$query->where('service_date', Carbon::parse($request->date))` in `DailyServiceEntryController@index` because Eloquent's `date` cast serializes `service_date` with time component (`Y-m-d H:i:s` in SQLite), causing the plain-string `?date=` filter to not match factory-created records. `Carbon::parse()` produces a Carbon instance formatted as `Y-m-d H:i:s` when used as a query binding, matching the stored value.
