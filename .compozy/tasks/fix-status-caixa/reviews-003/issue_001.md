---
provider: manual
pr:
round: 3
round_created_at: 2026-06-05T17:41:25Z
status: resolved
file: app/Services/CashRegisterStatus.php
line: 27
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: Soft-deleted open registers leak into "current" and "stale" queries

## Review Comment

`App\Models\CashRegister` uses `SoftDeletes`, but the new single-source-of-truth
service and the `stale` endpoint filter by `status = 'open'` without excluding
soft-deleted rows. A register that was soft-deleted by the admin (e.g., via
`DELETE /api/cash-registers/{id}`) but never closed will silently re-appear
as the "current" or "stale" register.

Affected sites (representative file is the first one):

- `app/Services/CashRegisterStatus.php:27-31` and `:37-41` — the `current()`
  method's two candidate queries.
- `app/Http/Controllers/Api/CashRegisterController.php:191-194` — the
  `stale()` endpoint's listing query.

The `BelongsToOrganization` global scope (in
`app/Models/Concerns/BelongsToOrganization.php`) does not filter
`deleted_at`. Eloquent's default scope on a model with `SoftDeletes` is
applied to `Model::find()` and `Model::all()` automatically, but **not** to
raw `where(...)` chains or to the `BelongsToOrganization`-scoped `first()`
calls here. So the queries return soft-deleted rows as if they were live.

The fix is one line in each of the three query sites — add
`->whereNull('deleted_at')`:

```php
$current = CashRegister::where('status', CashRegister::STATE_OPEN)
    ->whereNull('deleted_at')
    ->whereDate('open_date', $today)
    ->orderByDesc('open_date')
    ->orderByDesc('id')
    ->first();
```

The same applies to the `stale()` endpoint. The `CashRegister` model's
`destroy()` already calls `delete()` (which soft-deletes), so the bug is
exercisable today: an admin who deletes a stuck register without closing it
first leaves an "open" ghost row that pollutes the status indicator and
the cleanup banner.

A test that pins the behavior: create a soft-deleted open register and
assert that `CashRegisterStatus::current()` returns `'closed'` (assuming no
other register is open).

## Triage

- Decision: `invalid`
- Root cause analysis: The `CashRegister` model uses Laravel's `SoftDeletes` trait, which registers the `SoftDeletingScope` global scope (`Illuminate\Database\Eloquent\SoftDeletingScope`). This scope calls `$builder->whereNull($model->getQualifiedDeletedAtColumn())` on **every** query against the model — including the `where()` chains in both `CashRegisterStatus::current()` and the `stale()` controller endpoint. Soft-deleted rows are already excluded from all queries by default; `withTrashed()` would be needed to include them. The proposed `->whereNull('deleted_at')` fix is redundant. Adding it would be harmless but unnecessary.

- Confirmed via: `vendor/laravel/framework/src/Illuminate/Database/Eloquent/SoftDeletingScope.php:28` — `$builder->whereNull($model->getQualifiedDeletedAtColumn())` is applied globally.
