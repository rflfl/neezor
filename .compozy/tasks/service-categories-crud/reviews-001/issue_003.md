---
provider: manual
pr:
round: 1
round_created_at: 2026-06-08T02:59:32Z
status: resolved
file: app/Http/Controllers/Api/MonthlyExpenseController.php
line: 22
severity: critical
author: claude-code
provider_ref:
---

# Issue 003: Dead filter by legacy `category` column in index endpoints

## Review Comment

Both parent index endpoints still accept a legacy `?category=` filter that, after the data migration, matches against a `NULL` column. Any client still using the old parameter will silently get an empty list.

- `app/Http/Controllers/Api/ServiceController.php:13-20` — `->when($request->category, fn($q) => $q->where('category', $request->category))`
- `app/Http/Controllers/Api/MonthlyExpenseController.php:14-32` — same pattern at lines 22-24

The new `category_ids[]` filter was added below it (e.g. `ServiceController.php:17-20`), but the legacy filter was not removed. The TechSpec §"Backward-compat (preserved)" preserves the `GET /api/services/categories` and `GET /api/monthly-expenses/categories/list` *list* endpoints, but does **not** preserve the legacy `?category=` filter — that filter should be replaced by `?category_ids[]=`.

**Impact:** `GET /api/services?category=Cabelo` returns 0 results for any service that was created or migrated after this feature shipped, because `services.category` is now NULL. This is a silent data-loss-looking behavior for any external client (or future feature) that still uses the legacy parameter.

**Suggested fix:** remove the legacy `?category=` filter from both controllers. Keep the new `?category_ids[]=` filter. If backward-compat is required, log a deprecation warning when the legacy parameter is present.

```php
// ServiceController.php - replace lines 13-20
$query = Service::query()
    ->when($request->input('category_ids'), function ($q, $ids) {
        $ids = is_array($ids) ? $ids : explode(',', $ids);
        $q->whereHas('categories', fn($cq) => $cq->whereIn('service_categories.id', $ids));
    })
    ->orderBy('name');
```

## Triage

- Decision: `VALID`
- Root cause: `ServiceController::index()` line 16 and `MonthlyExpenseController::index()` lines 22-24 keep the legacy `?category=<name>` filter that targets the column the migration nulled out. Any client still using the old parameter silently receives an empty result set.
- Fix approach:
  - Drop the legacy `->when($request->category, …)`/`if ($request->has('category'))` blocks from both controllers.
  - Keep the new `?category_ids[]=` filter (already implemented).
  - Update the two tests that relied on the legacy filter to use `category_ids[]` instead:
    - `tests/Feature/Api/ServiceApiTest.php::test_filters_services_by_category` (line 145)
    - `tests/Feature/Api/MonthlyExpenseTest.php::test_filters_by_category` (line 165)
- Notes: Backward compatibility for `GET /api/services/categories` and `GET /api/monthly-expenses/categories/list` (list endpoints) is preserved; only the filter query parameter is removed.
