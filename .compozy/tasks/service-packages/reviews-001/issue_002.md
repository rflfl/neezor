---
provider: manual
pr:
round: 1
round_created_at: 2026-05-29T12:00:00Z
status: resolved
file: app/Policies/ServicePackageTemplatePolicy.php
line: 28
severity: high
author: claude-code
provider_ref:
---

# Issue 002: Policy allows non-admin update/delete of package templates

## Review Comment

The `ServicePackageTemplatePolicy` has an admin check on `create()` (line 13) but is missing it on `update()` (line 28) and `delete()` (line 35). The current implementation only verifies the user belongs to the same organization:

```php
public function update(User $user, ServicePackageTemplate $template): bool
{
    if (!$template->organization_id) return false;
    return $user->belongsToOrganization($template->organization_id);
}
```

However, the PRD explicitly states in Feature 1: "Apenas admins criam, editam e excluem modelos de pacote." The TechSpec confirms this in the Impact Analysis table (`ServicePackageTemplatePolicy` → "Admin-only access"). Any organization member — including attendants with read/write access — can currently edit or soft-delete package templates, which violates the requirement.

**Fix:** Add the admin check to `update()` and `delete()`:

```php
public function update(User $user, ServicePackageTemplate $template): bool
{
    $tenantId = \App\Services\TenantManager::getTenantId();
    return $tenantId && $user->isAdmin($tenantId);
}
```

Use the same pattern as the `create()` method. Note: `ServicePackagePurchasePolicy` correctly applies admin-only to `create()` and org-only to the remaining actions (purchase records are immutable financial records per ADR-002), so that policy is fine.

## Triage

- Decision: `valid`
- Notes: Policy violation confirmed. `update()` and `delete()` lacked admin check. Added same pattern as `create()` using `TenantManager::getTenantId()` and `isAdmin()`. Also added `organization_id === $tenantId` check to enforce org isolation (admin can only update/delete templates from their own org). Same pattern applied to both methods.