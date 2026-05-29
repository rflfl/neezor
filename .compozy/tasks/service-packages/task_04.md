---
status: completed
title: Service Package Form Requests
type: backend
complexity: low
dependencies:
  - task_02
---

# Service Package Form Requests

## Overview

Create the four Form Request classes for validating package template and purchase API requests. Follow the existing pattern from `StoreMonthlyExpenseRequest` and similar files: `authorize()` returning `auth()->check()`, `rules()` with appropriate validators, and custom `messages()` for Portuguese feedback.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `StoreServicePackageTemplateRequest` MUST validate: `name` (required, string, max 255), `sessions_quantity` (required, integer, min 1, max 100), `price` (required, decimal, min 0.01), `is_active` (optional, boolean)
- `UpdateServicePackageTemplateRequest` MUST validate same fields as store but all optional (use `sometimes`)
- `StoreServicePackagePurchaseRequest` MUST validate: `customer_id` (required, exists:customers,id), `package_template_id` (required, exists:service_package_templates,id where is_active=true), `payment_method` (required, in:cash,card,pix)
- `UsePackageSessionRequest` MUST validate: `purchase_id` (required, exists:service_package_purchases,id), `appointment_id` (nullable, exists:appointments,id), `daily_entry_id` (nullable, exists:daily_service_entries,id); at least one of appointment_id or daily_entry_id must be present
- All requests MUST return custom Portuguese validation messages
</requirements>

## Subtasks
- [x] 4.1 Create `app/Http/Requests/StoreServicePackageTemplateRequest.php`
- [x] 4.2 Create `app/Http/Requests/UpdateServicePackageTemplateRequest.php`
- [x] 4.3 Create `app/Http/Requests/StoreServicePackagePurchaseRequest.php`
- [x] 4.4 Create `app/Http/Requests/UsePackageSessionRequest.php`
- [x] 4.5 Write unit tests for validation rules

## Implementation Details

Follow existing request patterns. Use `sometimes` for update fields, `Rule::in()` for enums, `exists:` for foreign keys. See TechSpec "API Endpoints" for field definitions.

### Relevant Files
- `app/Http/Requests/StoreMonthlyExpenseRequest.php` — request pattern with custom messages
- `app/Http/Requests/StoreServiceRequest.php` — another reference
- `app/Http/Requests/UpdateServiceRequest.php` — update request pattern

### Dependent Files
- `app/Http/Controllers/Api/ServicePackageTemplateController.php` — will use requests (task 06)
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — will use requests (task 07)
- `app/Http/Controllers/Api/UsePackageSessionController.php` — will use request (task 12)

## Deliverables
- Four Form Request files with correct validation rules and custom messages
- Unit tests for each validation rule

## Tests
- Unit tests:
  - [ ] StoreServicePackageTemplateRequest rejects missing name
  - [ ] StoreServicePackageTemplateRequest rejects sessions_quantity < 1 or > 100
  - [ ] StoreServicePackageTemplateRequest rejects negative price
  - [ ] UpdateServicePackageTemplateRequest accepts partial updates (only name, for example)
  - [ ] StoreServicePackagePurchaseRequest rejects invalid customer_id
  - [ ] StoreServicePackagePurchaseRequest rejects inactive template
  - [ ] StoreServicePackagePurchaseRequest rejects invalid payment_method
  - [ ] UsePackageSessionRequest requires at least appointment_id OR daily_entry_id
  - [ ] UsePackageSessionRequest rejects non-existent purchase_id
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- All validation rules enforced correctly
- Portuguese custom messages displayed on validation failure