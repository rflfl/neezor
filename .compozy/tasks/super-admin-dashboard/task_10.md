---
status: completed
title: "Impersonation UX: ImpersonationMagicLink Mailable + email view + ImpersonationModal.vue + ImpersonationBanner.vue + wire impersonation shared prop"
type: frontend
complexity: high
dependencies:
  - task_09
---

# Task 10: Impersonation UX: ImpersonationMagicLink Mailable + email view + ImpersonationModal.vue + ImpersonationBanner.vue + wire impersonation shared prop

## Overview

The user-facing half of impersonation: the `ImpersonationMagicLink` Mailable (queued) with its Blade view, the `ImpersonationModal.vue` that the super-admin sees after clicking "Impersonate" (with a copy button and an optional "send by email" toggle), the persistent `ImpersonationBanner.vue` that renders on every page while impersonating, and the wiring of the `impersonation` shared prop in `HandleInertiaRequests`. Also extends the `start` controller method to queue the email when the toggle is on. This task makes impersonation feel real to the founder.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST create `app/Mail/ImpersonationMagicLink.php` (Mailable + `ShouldQueue`) modeled on `app/Mail/MonthlyReport.php` (constructor with readonly properties: `$url`, `$targetUser`, `$organization`, `$reason`, `$expiresAt`; `envelope()` and `content()` with `view: 'emails.admin.impersonation-magic-link'`)
- MUST create the Blade view `resources/views/emails/admin/impersonation-magic-link.blade.php` exposing `$url`, `$targetUser->name`, `$targetUser->email`, `$organization->name`, `$reason`, `$expiresAt`; must follow the styling of the existing `resources/views/emails/appointment/confirmation.blade.php`
- MUST update `ImpersonationController::start` to accept an optional `send_by_email` boolean in the request body and queue the Mailable when true
- MUST create `resources/js/Components/Admin/ImpersonationModal.vue` (modal that shows the URL, a "Copy" button, the expiry time, and a "Send by email" toggle; calls the start action via Ziggy)
- MUST create `resources/js/Components/Admin/ImpersonationBanner.vue` (persistent, high-contrast top banner: "You are impersonating {user.name} ({user.email}) on {org.name}. Reason: {reason}. [Exit impersonation]")
- MUST mount `ImpersonationBanner.vue` in BOTH `resources/js/Layouts/AppLayout.vue` AND `resources/js/Layouts/AdminLayout.vue` so it renders on every page (including tenant pages when impersonating)
- MUST update `HandleInertiaRequests::share()` to source `impersonation` from `session('impersonation')` and expose it as a top-level prop (not on `auth.user`)
- MUST update the `usePage<...>` type in `AppLayout.vue` to include `impersonation` (already partially typed in task_02)
- MUST make the "Exit impersonation" banner button POST to `/admin/impersonation/exit` and follow the redirect
- MUST ensure the impersonation banner is impossible to dismiss without exiting (no close button; only the explicit "Exit" button)
</requirements>

## Subtasks

- [ ] 10.1 Create `ImpersonationMagicLink` Mailable
- [ ] 10.2 Create the email Blade view
- [ ] 10.3 Update `ImpersonationController::start` to accept `send_by_email` and queue the Mailable when true
- [ ] 10.4 Create `ImpersonationModal.vue` (URL display + copy + send-by-email toggle)
- [ ] 10.5 Create `ImpersonationBanner.vue` (persistent banner with Exit button)
- [ ] 10.6 Mount `ImpersonationBanner.vue` in both `AppLayout.vue` and `AdminLayout.vue`
- [ ] 10.7 Update `HandleInertiaRequests::share()` to expose `impersonation` from `session('impersonation')`
- [ ] 10.8 Update the `usePage<...>` type in `AppLayout.vue` (and any shared types) to include `impersonation`

## Implementation Details

See TechSpec "Data flow for impersonation entry" and "API Endpoints" (the exit route).

The Mailable follows the exact pattern of `MonthlyReport` (constructor property promotion, `ShouldQueue`, `envelope()` with `from`/`subject`, `content()` with `view:`). The email is sent to `$actor->email` (the super-admin's email), not the target user's.

The modal is a copy of the existing `resources/js/Components/ConfirmationModal.vue` pattern but with a "Copy" button that uses `navigator.clipboard.writeText(url)`. The "Send by email" toggle, when checked, adds `send_by_email: true` to the request body; when unchecked, the URL is shown in the modal but the email is not queued.

The banner is a high-contrast (`bg-amber-500 text-amber-950` or similar) full-width strip with a bold "Exit impersonation" button. The "Exit" button is a small `<form>` that POSTs to the exit route and follows the redirect (the server returns a 302).

The `impersonation` shared prop shape: `{ actor_id, actor_name, target_user_id, target_user_name, target_user_email, organization_id, organization_name, reason, started_at }`. The banner reads each field; if the prop is `null`, the banner does not render.

### Relevant Files
- `app/Mail/ImpersonationMagicLink.php` — new file
- `resources/views/emails/admin/impersonation-magic-link.blade.php` — new file
- `app/Http/Controllers/Admin/ImpersonationController.php` — small modification to `start` (accept new param, queue email)
- `app/Http/Middleware/HandleInertiaRequests.php` — extend `share()` with the new prop
- `resources/js/Layouts/AppLayout.vue` — mount the banner, update type
- `resources/js/Layouts/AdminLayout.vue` — mount the banner
- `resources/js/Components/Admin/ImpersonationModal.vue` — new file
- `resources/js/Components/Admin/ImpersonationBanner.vue` — new file

### Dependent Files
- `app/Http/Controllers/Admin/ImpersonationController.php` (from task_09) — `start` is extended
- `app/Http/Controllers/Admin/ImpersonationExitController.php` (from task_09) — exit route already exists
- `resources/js/Layouts/AdminLayout.vue` (from task_02) — banner is added to it
- `resources/js/Layouts/AppLayout.vue` (existing) — banner is added to it and type updated
- `resources/js/Components/ConfirmationModal.vue` (existing) — pattern to follow for the new modal

### Related ADRs
- [ADR-001: Pluggable Platform Console for Super-Admin](../adrs/adr-001.md) — defines F5 (impersonation) and the persistent banner requirement
- [ADR-002: No-Tenant Mode for Cross-Tenant Admin Queries](../adrs/adr-002.md) — relevant because the banner renders on tenant pages (set by the consume action in task_09)
- [ADR-003: Signed URL + DB-Backed Single-Use Token for Impersonation Magic Link](../adrs/adr-003.md) — the lifecycle conventions; the banner reflects the `impersonation` session payload

## Deliverables

- `ImpersonationMagicLink` Mailable (queued)
- `impersonation-magic-link.blade.php` email view
- 2 Vue components (`ImpersonationModal.vue`, `ImpersonationBanner.vue`)
- Updated `HandleInertiaRequests` to share `impersonation`
- Updated `ImpersonationController::start` to queue the email on demand
- Updated `AppLayout.vue` + `AdminLayout.vue` to mount the banner
- Unit tests for the Mailable **(REQUIRED)**
- Integration tests for the queueing behavior and the shared prop **(REQUIRED)**

## Tests

- Unit tests (`tests/Feature/Mail/ImpersonationMagicLinkTest.php`):
  - [ ] `ImpersonationMagicLink` is queued (assert `implements ShouldQueue`)
  - [ ] `Mailable::build()` (or `content()`) returns the expected view
  - [ ] The envelope's `subject` is human-readable
- Integration tests:
  - [ ] `POST /api/admin/users/{user}/impersonate` with `{reason, send_by_email: true}` queues `ImpersonationMagicLink` (assert via `Mail::assertQueued`)
  - [ ] `POST /api/admin/users/{user}/impersonate` with `{reason, send_by_email: false}` does NOT queue the Mailable
  - [ ] After a successful consume (from task_09), `GET /dashboard` (or any tenant page) includes the impersonation banner in the HTML
  - [ ] `GET /dashboard` while impersonating exposes `impersonation` in the Inertia shared props (assert via the response payload or a test that reads `Inertia::getShared()`)
  - [ ] The banner contains the target user's name, email, organization name, and reason
  - [ ] The "Exit impersonation" button on the banner POSTs to `/admin/impersonation/exit`
  - [ ] After exit, the banner is no longer present in the HTML
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- All tests passing
- Test coverage >=80%
- The Mailable is queued and renders with the correct view, subject, and recipient
- The modal shows the URL, has a working "Copy" button, and offers a "Send by email" toggle
- The banner renders on every page (tenant + admin) when impersonating, with all required fields populated
- The "Exit" button posts to the correct route and clears the session
- Existing 97-test baseline still passes unchanged
