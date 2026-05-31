---
provider: manual
pr:
round: 1
round_created_at: 2026-05-29T12:00:00Z
status: resolved
file: app/Http/Controllers/Api/ServicePackageTemplateController.php
line: 19
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: Index endpoint hides inactive templates from admin

## Review Comment

`ServicePackageTemplateController::index()` (line 19) unconditionally filters by `is_active = true`:

```php
$templates = ServicePackageTemplate::query()
    ->where('is_active', true)
    ->orderBy('name')
    ->paginate(20);
```

The PRD states that admins can "ativados ou inativados" templates and explicitly requires managing (creating, editing, activating/inactivating) templates. An admin who has inactivated a package (to retire it from sale) cannot see it in the list to re-activate it. This effectively makes inactive templates invisible and unmanageable through the API, contradicting Feature 1.

**Fix:** Remove the `is_active = true` filter, or add a query parameter to optionally filter by active status:

```php
$query = ServicePackageTemplate::query()
    ->when($request->boolean('active_only', true), fn($q) => $q->where('is_active', true))
    ->orderBy('name');

return $query->paginate(20);
```

This preserves the UX-friendly default (show only active templates on the list page) while allowing admins to see and manage inactive templates when needed. The Vue `Packages.vue` page can optionally add a toggle to show all templates.

## Triage

- Decision: `valid`
- Notes: Filter confirmed too restrictive. Added `when($request->boolean('active_only', true), ...)` to allow optional filtering. Default behavior preserved (show only active templates). Also fixed `PackageComponentTest.php` setUp to use deterministic template name 'Pacote Manicure' to avoid flaky test (factory random name conflicted with test assertion).