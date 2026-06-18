---
provider: manual
pr:
round: 2
round_created_at: 2026-06-09T15:30:00Z
status: open
file: tests/Feature/Admin/TenantManagementTest.php
line: 15
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: `TenantManagementTest` extends `TestCase` instead of `AdminTestCase`

## Review Comment

`TenantManagementTest` at line 15 extends `Tests\TestCase` directly instead of the abstract `Tests\Feature\Admin\AdminTestCase` that was created for super-admin feature tests.

The test manually duplicates the `setUp()` logic that `AdminTestCase` already provides:

```php
// TenantManagementTest (line 25-36):
protected function setUp(): void
{
    parent::setUp();
    TenantManager::clearCurrentTenant();
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->org = Organization::factory()->create([...]);
}

// AdminTestCase (line 16-22):
protected function setUp(): void
{
    parent::setUp();
    TenantManager::clearCurrentTenant();
    $this->superAdmin = User::factory()->create(['is_super_admin' => true]);
}
```

**Impact:** Minimal code duplication in this case, but `TenantManagementTest` misses out on future shared setup logic added to `AdminTestCase` (e.g., common assertions, helper methods, trait additions). If the `superAdmin` factory definition changes, only `AdminTestCase` would need updating — but this test would be left behind.

## Triage

- Decision: `VALID`
- Root cause: The test was authored before or concurrently with `AdminTestCase` and was not refactored to use it.
- Fix approach: Change `extends TestCase` to `extends AdminTestCase` and remove the duplicated `use RefreshDatabase`, `User $superAdmin` property declaration, and the `TenantManager::clearCurrentTenant()` + `$this->superAdmin` creation from `setUp()`.
- Files affected:
  - `tests/Feature/Admin/TenantManagementTest.php:15`
