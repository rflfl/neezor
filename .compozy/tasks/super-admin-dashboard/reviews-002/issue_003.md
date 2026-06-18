---
provider: manual
pr:
round: 2
round_created_at: 2026-06-09T15:30:00Z
status: open
file: app/Http/Controllers/Admin/Billing/InvoiceController.php
line: 14
severity: high
author: claude-code
provider_ref:
---

# Issue 003: `InvoiceController::BILLING_ACTIONS` missing logged actions, includes orphaned actions

## Review Comment

`InvoiceController::index()` filters `AuditLog` by `BILLING_ACTIONS` to display billing-relevant events. The current constant (lines 14-26) has two problems:

**Missing entries — two actions logged by `TenantController` are absent:**
- `tenant.change_plan` — logged by `TenantController::changePlan()` at line 176
- `tenant.extend_trial` — logged by `TenantController::extendTrial()` at line 242

These events will not appear on the Invoices page even though they are directly billing-related (plan changes and trial extensions).

**Orphaned entries — five actions listed that no code path ever generates:**
- `subscription.change_plan`
- `subscription.cancel`
- `subscription.resume`
- `subscription.extend_trial`
- `subscription.manual_event`

No controller in this PRD (or the existing codebase) logs actions with the `subscription.*` prefix. They appear to be speculative names that were never implemented. The Invoices page will render empty sections for these action filters.

## Triage

- Decision: `VALID`
- Root cause: The constant was authored without cross-referencing the actual action names logged by `TenantController` and `PlanController`. No integration test verifies the Invoices page renders all expected event types.
- Fix approach: Add `tenant.change_plan` and `tenant.extend_trial` to the constant. Remove the five `subscription.*` entries unless a future PRD task plans to log them.
- Files affected:
  - `app/Http/Controllers/Admin/Billing/InvoiceController.php:14-26`
