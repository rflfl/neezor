---
provider: manual
pr:
round: 1
round_created_at: 2026-06-05T16:36:26Z
status: resolved
file: app/Http/Middleware/HandleInertiaRequests.php
line: 46
severity: low
author: claude-code
provider_ref:
---

# Issue 008: Inertia auth.user.role type is narrower than the runtime value

## Review Comment

`app/Http/Middleware/HandleInertiaRequests.php:46` sets the shared
`auth.user.role` to `$user->getRoleForOrganization($tenant)`, which returns
`?string` — any value the `organization_user` pivot's `role` column holds.
The TypeScript declaration in
`resources/js/Layouts/AppLayout.vue:20` and
`resources/js/Components/CashRegisterStatusBanner.vue:24` narrows this to
`role: 'admin' | 'attendant'`.

The runtime coercion to `'attendant'` for the `null` case hides any custom
roles an organization might introduce. The Vue `isAdmin` checks
(`page.props.auth.user?.role === 'admin'`) work today, but a future custom
role string (e.g., `'manager'`) would silently pass through the middleware
as-is while TypeScript would reject it at the consumer.

Two options:

1. Type the role as `string` in TypeScript and document the legal values in a
   JSDoc, leaving runtime flexibility.
2. Constrain the role server-side: cast to a typed enum on the way out of
   the middleware (`'admin' | 'attendant'`) and reject unknown roles with a
   500 in non-prod to surface drift early.

Option 1 is the lighter touch. Option 2 is the safer one for a multi-tenant
SaaS where pivot data could come from a legacy import.

## Triage

- Decision: `VALID`
- Notes: The TypeScript `'admin' | 'attendant'` union does not match the PHP `?string` return type. Applied Option 2 (server-side constraint): modified `User::getRoleForOrganization()` to return only `'admin'` or `'attendant'`, defaulting to `'attendant'` for any null/unknown value. Updated `HandleInertiaRequests.php` to delegate entirely to the constrained method. Added 5 test cases covering admin, attendant, unknown role, null org, and unassociated user. All 392 tests pass (0 failures).
