---
provider: manual
pr:
round: 1
round_created_at: 2026-05-29T12:00:00Z
status: resolved
file: app/Http/Controllers/Api/ServicePackagePurchaseController.php
line: 21
severity: low
author: claude-code
provider_ref:
---

# Issue 005: Inconsistent fully-qualified class imports

## Review Comment

In `ServicePackagePurchaseController` (lines 21-22), `Customer` and `ServicePackageTemplate` are referenced using fully-qualified class names inline rather than imported at the top of the file:

```php
$customer = \App\Models\Customer::findOrFail($validated['customer_id']);
$template = \App\Models\ServicePackageTemplate::findOrFail($validated['package_template_id']);
```

Other controllers in the same codebase (e.g., `ServicePackageTemplateController`, `AppointmentController`) import models at the top with `use` statements. This inconsistency reduces readability and diverges from the project's established conventions. The classes are already present in the file's domain and should be imported consistently.

**Fix:** Add the imports at the top of the file and remove the FQCN prefixes:

```php
use App\Models\Customer;
use App\Models\ServicePackageTemplate;
```

Then replace the inline FQCN usages with the short class names.

## Triage

- Decision: `valid`
- Notes: Inconsistent import style confirmed. Added `use App\Models\Customer` and `use App\Models\ServicePackageTemplate` to the imports, removed FQCN prefixes from findOrFail calls.