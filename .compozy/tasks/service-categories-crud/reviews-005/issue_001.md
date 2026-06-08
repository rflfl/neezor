---
provider: manual
pr:
round: 5
round_created_at: 2026-06-08T14:46:04Z
status: resolved
file: app/Http/Controllers/Api/ServiceController.php
line: 100
severity: high
author: claude-code
provider_ref:
---

# Issue 001: `category_ids: null` on update silently detaches all categories

## Review Comment

Both parent-update controllers use Laravel's `BelongsToMany::sync()` against `$request->input('category_ids', [])` after guarding on `$request->has('category_ids')`. When the client explicitly sends `category_ids: null` in the body, validation passes (the rules use `'nullable'`) and the controller falls through to the sync call. Laravel's `sync()` coerces `null` to `(array) null` = `[]` via `parseIds()`, then the `array_diff($current, array_keys([]))` branch detaches every currently-attached pivot row. **The user silently loses all existing categories on the service/expense with no error or warning.**

### Affected files (same root cause, dedup here)

- `app/Http/Controllers/Api/ServiceController.php:73-104` — `update()` validates with `'category_ids' => ['nullable', 'array']` (line 80), then runs the `if ($request->has('category_ids')) { $service->categories()->sync($request->input('category_ids', [])); }` block (lines 100-102).
- `app/Http/Controllers/Api/MonthlyExpenseController.php:50-60` — `update()` uses the same pattern: line 55 checks `$request->has('category_ids')`, line 56 calls `$monthlyExpense->categories()->sync($request->input('category_ids', []))`. The matching `UpdateMonthlyExpenseRequest` (`app/Http/Requests/UpdateMonthlyExpenseRequest.php:21`) also uses `'sometimes', 'nullable', 'array'`, so `null` passes validation.

The `store()` methods (`ServiceController::store` line 58 and `MonthlyExpenseController::store` line 39) have the same code shape, but the impact on store is lower: a `null` body on a new record just means "no categories", with no prior state to lose. The `update()` paths are the data-loss case.

### Reproduction (synthesized; no test currently covers this)

1. Tenant A has a service `id=1` linked to categories `[10, 20]`.
2. Client PATCHes `/api/services/1` with `Content-Type: application/json` and body `{"category_ids": null}` (or includes the field with an explicit JSON null).
3. Validation passes (`nullable`).
4. `$request->has('category_ids')` returns `true` (key present with value null).
5. `$service->categories()->sync(null)` runs — pivot table empties, no error returned.
6. `GET /api/services/1` now returns `categories: []` with no indication anything was lost.

### Why it matters

- **Silent data loss.** A frontend that accidentally serializes `null` (e.g., an empty form submit) or a third-party integrator that interprets `null` as "do not modify" will wipe categorization without warning. The migration in `2026_06_08_022000` spent significant effort preserving free-text categories through the pivot; an `update()` call can erase that work in one request.
- **Idempotency story is wrong.** The `if ($request->has('category_ids'))` guard's intent is "only touch pivot if the field was sent". Under the `nullable` rule, `null` is treated as "present" but `sync(null)` detaches everything — the exact opposite of the intended idempotency contract. The conventional semantics in the rest of the app are: omit the field → leave pivot alone; send `[]` → clear; send `[ids]` → set. Sending `null` should be rejected (422) as ambiguous, not silently destructive.
- **No test coverage.** Neither `tests/Feature/Api/ServiceApiTest.php` nor `tests/Feature/Api/MonthlyExpenseTest.php` exercises the `category_ids: null` update path. The `withoutCategory()` factory state, the `test_old_category_field_is_accepted_and_ignored` (line 65) and `test_categories_endpoint_sources_from_expense_categories` (line 477) all send the *legacy* `category` string field, not the new `category_ids` array with `null`.

### Suggested fix

Pick **one** of the following (per controller) and apply symmetrically:

**Option A (preferred — reject `null` explicitly):** change the Form Request rules so `null` is not allowed when the field is present, and keep the `sync()` only when the field has a real value.

In `UpdateMonthlyExpenseRequest::rules()`:
```php
'category_ids' => ['sometimes', 'array'],
'category_ids.*' => ['integer', 'exists:expense_categories,id,organization_id,' . TenantManager::getTenantId()],
```
(Drop `'nullable'`.)

In the controllers, replace the guard with a type check:
```php
if ($request->has('category_ids') && is_array($request->input('category_ids'))) {
    $service->categories()->sync($request->input('category_ids'));
}
```

**Option B (preserve-as-empty contract):** if the team wants `null` to mean "no change" (matching the `has()` guard's intent), keep the rule but skip the sync when the value is `null`:
```php
$ids = $request->input('category_ids');
if ($request->has('category_ids') && $ids !== null) {
    $service->categories()->sync($ids);
}
```

Either fix is acceptable. **The key is to never reach `sync(null)`.**

Add a test in `ServiceApiTest` and `MonthlyExpenseTest` that creates a service/expense with categories, PATCHes with `category_ids: null`, and asserts the existing categories are preserved (Option B) or a 422 is returned (Option A).

## Triage

- Decision: `VALID`
- Root cause: `nullable` in validation rules allowed `null` to pass validation on update. Then `$request->has('category_ids')` returned true (key present with null), and `sync(null)` (coerced to `[]` by Laravel's `parseIds()`) detached all existing pivot rows — silent data loss.
- Fix applied (Option A — reject null explicitly):
  1. `ServiceController@store` (line 40): dropped `nullable` from `category_ids` rule → `null` now fails validation (422)
  2. `ServiceController@update` (line 80): changed to `['sometimes', 'array']` — `null` now fails validation (422)
  3. `ServiceController@store` (line 58): added `if ($request->has('category_ids'))` guard for defense-in-depth
  4. `ServiceController@update` (line 100): added `&& is_array(...)` guard for defense-in-depth
  5. `MonthlyExpenseController@store` (line 39): added `if ($request->has('category_ids'))` guard for consistency
  6. `MonthlyExpenseController@update` (line 55): added `&& is_array(...)` guard for defense-in-depth
  7. `UpdateMonthlyExpenseRequest`: dropped `nullable` from `category_ids`
  8. `StoreMonthlyExpenseRequest`: dropped `nullable` from `category_ids` for consistency
- Tests added: `ServiceApiTest::test_rejects_null_category_ids_on_update` and `MonthlyExpenseTest::test_rejects_null_category_ids_on_update` — both assert 422 + existing categories preserved
- Extra files touched (justified by deduplicated issue): `MonthlyExpenseController.php`, `UpdateMonthlyExpenseRequest.php`, `StoreMonthlyExpenseRequest.php` — same root cause in the same issue
- Verification: 556 passed, 4 skipped (pre-existing), 0 failures