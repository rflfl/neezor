---
provider: manual
pr:
round: 1
round_created_at: 2026-06-09T13:11:47Z
status: resolved
file: app/Http/Controllers/Admin/TenantController.php
line: 131
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: `SuspendTenantRequest` reused for `reactivate` with misleading name

## Review Comment

At line 131, `reactivate()` type-hints `SuspendTenantRequest`:

```php
public function reactivate(Organization $organization, SuspendTenantRequest $request): JsonResponse
```

The class is named for suspension but happens to work for reactivation because both actions require the same validation (`reason: required|string|min:5|max:250`). This is confusing and fragile — if `reactivate` ever needs different validation (e.g., a different min length, or an optional field), the shared request class forces unrelated changes.

**Fix:** Create a dedicated `ReactivateTenantRequest` class (or rename the existing class to `TenantReasonRequest` to reflect its generic purpose). The former is preferred for clarity and future flexibility.

## Triage

- Decision: `VALID`
- Notes: The `reactivate()` method was type-hinting `SuspendTenantRequest`, which is semantically incorrect — that class is named for suspension purposes. While both actions currently share the same validation rules (`reason: required|string|min:5|max:250`), using a dedicated class allows each to evolve independently. Created `ReactivateTenantRequest` with identical rules, updated the controller type-hint, and added validation tests for reactivate (short/long reason). All 32 tests pass.
