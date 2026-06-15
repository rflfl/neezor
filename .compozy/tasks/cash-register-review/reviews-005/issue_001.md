---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T17:42:15Z
status: resolved
file: app/Services/CashRegisterStatus.php
line: 11
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: Stale-resolution card shows "Usuário #N" because the open register does not eager-load `openedBy`

## Review Comment

When the global state is `stale`, `/caixa` renders the `CashRegisterStaleResolutionCard` with the register's `opened_by` user id. The card needs the opener's display name. The `CashRegister.vue:16-23` computation tries three sources:

```ts
const openerName = computed(() => {
  if (state.value.state !== 'stale' || !state.value.register) return '';
  const register = state.value.register;
  if (register.opened_by === page.props.auth.user.id) {
    return page.props.auth.user.name;
  }
  return (register as any).openedBy?.name || `Usuário #${register.opened_by}`;
});
```

The third branch (`register.openedBy?.name`) never resolves because the register returned by `/api/cash-registers/open` does NOT eager-load the `openedBy` relation. The service's `current()` at `app/Services/CashRegisterStatus.php:11-37` queries `CashRegister::where(...)->first()` without `->with('openedBy')`. Eloquent serializes only loaded relations, so the JSON response from `CashRegisterController::open()` at `app/Http/Controllers/Api/CashRegisterController.php:136-139` does not include `openedBy`. The frontend's `(register as any).openedBy` is always `undefined`, the `?.name` short-circuits, and the `||` falls through to `Usuário #N` for every non-current-user opener.

The card is rendered in the EXACT scenario where the operator is most likely to want to know who opened the register — they need to ask that person about the cash count. Showing "Usuário #3" instead of "Maria Silva" is a real UX defect.

Suggested fix: eager-load the `openedBy` relation in the service's `current()` and `stale()` queries so the JSON response includes the opener's name. Specifically, change:

```php
$current = CashRegister::where('status', CashRegister::STATE_OPEN)
    ->whereDate('open_date', $today)
    ->orderByDesc('open_date')
    ->orderByDesc('id')
    ->first();
```

to:

```php
$current = CashRegister::where('status', CashRegister::STATE_OPEN)
    ->whereDate('open_date', $today)
    ->with('openedBy')
    ->orderByDesc('open_date')
    ->orderByDesc('id')
    ->first();
```

And the same for the `stale()` method (used by the bulk banner's data fetch). The relation is defined at `app/Models/CashRegister.php:41-44` (`belongsTo(User::class, 'opened_by')`) and only needs `name` + `id`; the model's `$visible` / `$hidden` arrays should be checked to ensure the User model's sensitive fields (e.g., `email`, `password`) are NOT exposed in the JSON. The `User` model has no `$hidden` for `email` in the current state — adding `->select('id', 'name')` to the relation (or `User::class` with explicit columns) is the safer fix.

A regression test should be added: seed a register via `CashRegister::factory()` with a specific `opened_by`, call `CashRegisterStatus::current()`, and assert the returned `register` JSON includes `openedBy.name`. The current `CashRegisterApiTest::test_open_endpoint_returns_state_open_for_today` can be extended with the assertion.

## Triage

- Decision: `VALID`
- Root cause: `CashRegisterStatus::current()` and `stale()` at `app/Services/CashRegisterStatus.php:17-64` query `CashRegister::where(...)->first()` and `->get()` without `->with('openedBy')`. Eloquent serializes only loaded relations, so the JSON response from `CashRegisterController::open()` at `app/Http/Controllers/Api/CashRegisterController.php:136-139` does not include `openedBy`. The frontend's `(register as any).openedBy` in `CashRegister.vue:22` is always `undefined`, the `?.name` short-circuits, and the `||` falls through to `Usuário #N`.
- Fix approach: Add `->with('openedBy:id,name')` to both queries in the service. The `:id,name` syntax limits the eager-loaded columns to just `id` and `name` (avoiding data exposure of `email`, `phone`, `current_organization_id` from the User model, which has no `$hidden` for those fields). The `id` is required because it's the foreign key. Add a regression test in `CashRegisterApiTest.php` that asserts the open endpoint's response includes `register.openedBy.name` for a stale register and a current-day register.
