---
status: completed
title: Extend CustomerController with Package Ledger
type: backend
complexity: low
dependencies:
  - task_02
---

# Extend CustomerController with Package Ledger

## Overview

Extend the existing `CustomerController::show()` method to include the customer's package purchases and usage counts in the response. This enables the customer detail page to display the package ledger (PRD Feature 4) without a new endpoint.

## <critical>
- READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

## <requirements>
- `show(Customer $customer)` MUST eager-load `servicePackagePurchases` relationship with `template` loaded
- Returned purchases MUST include computed `sessions_used` (sessions_total - sessions_remaining)
- Purchases with `sessions_remaining > 0` should appear first (active), then by purchase_date desc
- Each purchase in the response MUST include: id, template_name, sessions_total, sessions_used, sessions_remaining, purchase_date, status (ativo/concluido based on sessions_remaining)
- Do NOT create a new endpoint — extend existing `GET /api/customers/{id}`
</requirements>

## Subtasks
- [x] 9.1 Read `app/Http/Controllers/Api/CustomerController.php` to understand current response structure
- [x] 9.2 Add relationship loading for `servicePackagePurchases` with `template`
- [x] 9.3 Transform purchase data to include sessions_used and status
- [x] 9.4 Write feature tests for extended response

## Implementation Details

See TechSpec "Integration Points - Customer Detail (Ledger)" section. Follow existing response transformation patterns.

### Relevant Files
- `app/Http/Controllers/Api/CustomerController.php` — controller to modify
- `app/Models/ServicePackagePurchase.php` — model with relationship

### Dependent Files
- `resources/js/Pages/Customer.vue` — will display package ledger (task 14)

## Deliverables
- Modified CustomerController with package ledger in response
- Feature tests for extended customer response

## Tests
- Unit tests: N/A (covered by integration tests)
- Integration tests:
  - [ ] GET /api/customers/{id} includes `service_package_purchases` array
  - [ ] Each purchase includes template_name, sessions_total, sessions_remaining, sessions_used, purchase_date
  - [ ] Sessions_used = sessions_total - sessions_remaining
  - [ ] Status is "ativo" when sessions_remaining > 0, "concluido" otherwise
  - [ ] Purchases are ordered: active first, then by purchase_date desc
  - [ ] Only purchases from current organization are returned (multi-tenant)
- Test coverage target: >=80%
- All tests must pass

## Success Criteria
- All tests passing
- Customer detail response includes complete package ledger