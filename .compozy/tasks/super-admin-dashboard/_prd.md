# PRD: Super-Admin Dashboard

## Overview

The Super-Admin Dashboard is a first-class, audit-logged console that gives the Neezor founder (and at most one other operator) end-to-end visibility and control over the entire platform. It surfaces business health across all tenants in one place, lets the operator manage tenant organizations and their users, and provides the controls needed to handle subscriptions and billing today (manually) and tomorrow (via Asaas, Stripe, or both).

The product is multi-tenant SaaS for beauty salons. Until now, "admin" meant a per-tenant administrator. This PRD introduces a *platform* administrator — a person who can see across every tenant, suspend a misbehaving one, log in as a user to debug a support ticket, change a tenant's plan, and read the revenue and growth picture at a glance.

The dashboard is mounted at `/admin/*` on the main Neezor application, behind a new `super_admin` role. It reuses the existing Inertia + Vue 3 + shadcn/ui + ApexCharts stack and the existing per-tenant `Dashboard` / `Reports` metric shapes (cross-tenant aggregations are an evolution, not a rewrite).

## Goals

- Give the founder a single screen that answers "is the business growing, healthy, and which tenants need attention?" within 30 seconds of opening the app.
- Reduce support resolution time from "ask the user to share a screenshot" to "log in as the user and look" via single-use, audit-logged impersonation links.
- Make manual plan/status changes and trial extensions a one-click action from the tenant detail page, with full audit history.
- Lay a clean, pluggable billing foundation so the first payment provider (most likely Asaas for the Brazilian market) can be integrated later without rewriting the admin UI.
- Maintain a complete audit trail of every super-admin action — who, what, when, on which tenant, from which IP — to support LGPD accountability and the founder's own peace of mind.

Success criteria for MVP launch:

- The founder can open `/admin`, see total active tenants, MRR estimate, new signups in the last 30 days, and a list of the most active and least active tenants in under 5 seconds.
- A support request like "my customer screen is broken" can be resolved in under 2 minutes: search the tenant, impersonate a user, reproduce the bug, exit impersonation.
- A request like "give this tenant 14 more trial days" can be completed in under 30 seconds with a single click and a confirmation modal.
- Every one of the above actions is recorded in the audit log and viewable later with date and actor filters.

## User Stories

### Primary persona: Platform Operator (the founder, 1–2 people)

- As a platform operator, I want to see total active tenants, MRR, new signups, and trial→paid conversion on one dashboard so I can answer "is the business healthy?" without exporting data.
- As a platform operator, I want a list of all tenants with status, plan, last activity, and customer count so I can spot stuck or churning tenants.
- As a platform operator, I want to click on a tenant and see its full state — plan, status, users, recent transactions, last login — so I can investigate without leaving the admin area.
- As a platform operator, I want to suspend or reactivate a tenant with one click so I can stop abuse or restore service fast.
- As a platform operator, I want to impersonate a tenant user via a single-use, time-limited magic link (with a mandatory reason) so I can debug support issues without sharing passwords.
- As a platform operator, I want a persistent and unmistakable "you are impersonating X" banner on every page with a one-click "exit impersonation" action so I never forget I'm acting as someone else.
- As a platform operator, I want to change a tenant's plan, change its status, and extend its trial from the tenant detail page so I can handle billing exceptions in one place.
- As a platform operator, I want to see the full history of plan/status changes per tenant so I can answer "when did this tenant move off trial?" months later.
- As a platform operator, I want a global audit log of every state-changing action I (or any other super-admin) take, filterable by actor, tenant, action type, and date, so I have accountability.
- As a platform operator, I want to be able to export the filtered audit log to CSV so I can share it with legal or a DPO.

### Secondary persona: Future CS/Support Operator (not in MVP, but the design must not block them)

- A future role with read-only access to tenant details and the audit log, but no write actions. The role system must support adding this without restructuring.

### Edge cases

- A super-admin who has been removed (no longer flagged) mid-session must be locked out of `/admin/*` on the next request and any in-progress impersonation must be terminated.
- A magic link that has already been used, expired, or been revoked must show a clear error and never authenticate.
- A tenant in `suspended` state must still be visible and inspectable by the super-admin, but its users must not be able to log in.

## Core Features

### F1. Access control and routing

- A `super_admin` flag on user accounts (the only auth requirement for `/admin/*`).
- A new `/admin/*` route group guarded by an `EnsureSuperAdmin` check.
- Tenant resolution is explicitly bypassed for these routes — super-admin pages see all organizations.
- A CLI command to promote a user to super-admin (so a founder can bootstrap without UI work).
- A separate Inertia layout (`AdminLayout`) with its own navigation, visually distinct from the tenant app.

### F2. Platform dashboard (metrics)

A single screen with three groups of metrics and charts:

- **Acquisition & funnel**: total active tenants, total trial tenants, new signups per day (last 30 and last 90), trial→paid conversion rate, churned tenants in the period.
- **Revenue (MRR estimate)**: total MRR summed from each tenant's current plan price, split by plan (basic / pro / enterprise), expansion and contraction events (when a tenant changed plan), and revenue churn.
- **Operational health**: a sortable table of all tenants with columns: name, plan, status, customers, services performed, transactions logged, last user login, last activity timestamp. A "least active" view highlights tenants that look stuck.

All metrics support a date-range filter (last 7 / 30 / 90 days, custom range). Charts use the existing ApexCharts integration.

### F3. Tenant management

- A paginated, searchable, filterable list of all tenants (filter by status: active / trial / suspended; filter by plan; search by name, slug, or owner email).
- A tenant detail page that shows: organization info, current plan and status, current subscription history, list of users (with their per-tenant role), last 30 days of revenue and transactions, last login timestamps, and a recent activity timeline.
- Actions on the tenant detail page: **suspend**, **reactivate**, **change plan**, **change status**, **extend trial** (each with a confirmation modal that explains the impact on MRR or trial end date).
- Each action requires a short mandatory reason (free text, ≤ 250 chars) that is stored in the audit log.

### F4. User directory (cross-tenant)

- A paginated, searchable list of all users across all tenants.
- A user detail page showing every organization the user belongs to, their per-tenant role, last login, and recent activity.
- Actions: **impersonate** (single-use magic link), **force password reset** (sends a reset email to the user; super-admin never sees the new password).
- A super-admin can never edit another super-admin's account from this UI (defense in depth).

### F5. Impersonation (single-use magic link, audit-logged)

- Super-admin clicks "Impersonate" on a user → a modal asks for a reason (mandatory) and confirms.
- The system generates a signed, single-use, time-limited (TTL 15 minutes) token bound to: actor (super-admin), target user, tenant, and reason.
- The link is displayed in a confirmation modal and (optionally) emailed to the super-admin for use on another device.
- Visiting the link authenticates the super-admin as the target user, sets a `impersonating` flag on the session, and shows a persistent top banner on every page: "You are impersonating {user.name} ({user.email}) on {organization.name}. Reason: {reason}. [Exit impersonation]".
- "Exit impersonation" is the only way to leave the session — closing the tab does not count, and the session is otherwise kept alive.
- Both entry and exit are written to the audit log. The reason is recorded verbatim.
- A token is invalidated the moment it is used, on expiry, on explicit revocation, or when the target user's account is locked.

### F6. Billing control panel (pluggable, manual in MVP)

- A `Billing` section in the admin with three sub-views: **Plans**, **Subscriptions**, **Invoices / Events**.
- **Plans**: list of available plans (basic, pro, enterprise) with name, monthly price (BRL), short description, and a toggle for "active / archived". Super-admin can add a new plan, edit the price (with a confirmation modal showing the MRR impact), and archive a plan. Archived plans cannot be assigned to new tenants but remain on existing subscriptions.
- **Subscriptions**: a list of all tenant subscriptions with current plan, status, trial end date, and a history of changes. Each row links back to the tenant detail page.
- **Invoices / Events**: a chronological log of billing events (subscription created, plan changed, trial extended, manual credit applied, cancellation) across all tenants.
- The MVP ships with a `ManualBillingProvider` only. The UI is designed against a `BillingProvider` interface so that `AsaasBillingProvider` and `StripeBillingProvider` can be added later without UI changes. The interface includes: list plans, get current subscription, change plan, cancel, resume, extend trial, record a manual event.

### F7. Audit log

- A global, append-only `audit_log` of every state-changing super-admin action.
- Recorded fields: actor (super-admin user), action (e.g., `tenant.suspend`, `subscription.change_plan`, `user.impersonate.start`, `user.impersonate.end`, `plan.update_price`), target (type + id, e.g., `organization:42`), metadata (reason, before/after snapshots, IP, user agent), timestamp.
- A `/admin/audit-log` page with filters: actor, action type, target type, target id, date range, free-text search on metadata.
- The page supports CSV export of the current filtered view.
- Read access to the audit log is itself logged (a `audit_log.view` entry is written when someone opens the page).

### F8. Plan catalog and pricing

- A `plans` table seeded with the three launch plans (basic, pro, enterprise), each with a monthly BRL price that the super-admin can edit.
- Prices entered by the super-admin are the source of truth for MRR calculations and the amounts shown in the UI.
- Future payment providers (Asaas, Stripe) will read this same catalog so the dashboard and the billing provider never disagree on price.

## User Experience

### Primary user journey — "is the business healthy?"

1. Founder opens the Neezor app and clicks "Admin" in the top-right user menu.
2. Lands on `/admin` (the platform dashboard). Within 5 seconds reads: total active tenants, MRR, new signups this month, trial→paid conversion.
3. Scrolls to the operational health table. Sees "Salão Beleza Pura" hasn't logged activity in 14 days. Clicks the row.
4. Lands on the tenant detail page. Sees plan, status, last transactions, last login.
5. Notices the tenant is on `trial` and the trial ended 3 days ago but the tenant is still active. Clicks "Extend trial", enters 7 days, confirms with reason "manual goodwill".
6. Returns to the dashboard. The MRR tile and the trial tenant count both update.

### Primary user journey — "support: my customer screen is broken"

1. A salon owner emails support: "I can't see my customers."
2. Founder opens `/admin/users`, searches the owner's email, opens the user detail page.
3. Clicks "Impersonate", types reason "support ticket #1234 — customer list blank", confirms.
4. Copies the magic link, opens it in a new private window.
5. Authenticated as the salon owner, sees the customer screen, reproduces the bug.
6. Notices the persistent "you are impersonating" banner and clicks "Exit impersonation" when done.
7. Returns to `/admin/users` and opens the audit log to confirm the entry and exit are recorded.

### UX and accessibility considerations

- The admin layout is visually distinct from the tenant app (different accent color, "Admin Console" wordmark) so the founder never confuses the two contexts.
- All tables support keyboard navigation, sortable column headers, and pagination.
- All destructive actions (suspend, cancel, archive plan) require a typed confirmation or a confirmation modal that names the affected entity.
- Color is never the only signal for status — status badges always include a text label.
- The impersonation banner is high-contrast and persistent on every page until explicitly exited.
- All forms support keyboard submit, focus traps in modals, and ARIA labels on icon-only buttons.
- The admin area is in Portuguese (pt-BR) to match the rest of the Neezor UI, with English fallback for technical labels.

### Onboarding and discoverability

- The first time a super-admin logs in, the dashboard shows an empty state with a checklist: "Add your first plan", "Promote another operator", "Review the audit log". Each item is a link.
- A persistent "?" icon in the admin top bar links to a short in-app help page (3-4 sentences per major area).

## High-Level Technical Constraints

These are boundaries that shape the product. They are not implementation prescriptions — the TechSpec decides the how.

- **No new UI stack**: the admin console must reuse the existing Inertia + Vue 3 + shadcn/ui + Tailwind + ApexCharts stack. Introducing a second frontend framework (Nova, Filament, Backpack, etc.) is out of scope.
- **Multi-tenant isolation**: every super-admin query that touches business data must query across all organizations explicitly. The existing per-tenant `BelongsToOrganization` global scope is the default; the admin code path must opt out of it deliberately and visibly. A cross-tenant data leak is a P0 incident.
- **LGPD**: the super-admin role can read PII across all tenants. This makes the audit log a hard requirement, not a nice-to-have. The platform must support, in a future phase, the ability to honor a data subject's right to access and right to erasure per tenant.
- **Pluggable billing**: the billing UI is built against a `BillingProvider` interface. The MVP ships a `ManualBillingProvider` only. Asaas and Stripe are stubbed in code and selectable in config so the UI can already show "provider: Asaas" or "provider: manual" in the subscription view.
- **BRL-first**: all monetary values are displayed in Brazilian Real (BRL) with proper formatting. The plan price field accepts decimal input and stores cents.
- **Performance**: the dashboard must render in under 3 seconds for up to 500 tenants and 100,000 transactions. Cross-tenant aggregations are date-bounded to keep the scan window small; the dashboard snapshot is cached for 60 seconds.
- **Browser support**: same as the rest of the Neezor app (modern evergreen browsers, no IE).

## Non-Goals (Out of Scope)

The following are intentionally excluded from this PRD. They may be revisited in future phases.

- **Real payment processing**: integrating Asaas, Stripe, Mercado Pago, or any other PSP. The MVP is manual-only behind a `BillingProvider` interface.
- **Customer-facing self-service billing portal**: tenants do not see or manage their own subscription from a portal in this PRD. The super-admin makes all changes.
- **Automated dunning, smart retries, or card updater flows**: only relevant once a real PSP is integrated.
- **Multi-role RBAC for the admin area**: only the `super_admin` role exists in the MVP. Read-only "support" and "finance" roles are deferred to Phase 2.
- **NFS-e emission and Brazilian tax compliance**: out of scope for this PRD.
- **Email delivery infrastructure**: transactional emails (magic links, password resets) require a working email provider. The MVP assumes the Resend integration mentioned in `AGENTS.md` is available or that emails are queued and retried; the PRD does not pick the provider.
- **Real-time dashboards / live updates**: the dashboard is a snapshot. Live push (WebSockets, SSE) is not in scope.
- **Export to PDF**: audit log CSV export is in scope; PDF export is not.
- **Tenant-side notifications** when the super-admin changes their plan or status: deferred.
- **Bulk operations** (e.g., suspend 10 tenants at once): one-by-one actions only in MVP.
- **API access to admin endpoints** for third parties: admin is a UI feature only.

## Phased Rollout Plan

### MVP (Phase 1) — "See, manage, and bill manually, all in one place"

**Scope**: F1 (access), F2 (dashboard), F3 (tenants), F4 (users), F5 (impersonation), F6 (manual billing), F7 (audit log), F8 (plan catalog).

**Success criteria to proceed to Phase 2**:
- Founder has used the dashboard daily for 2 consecutive weeks without falling back to database queries.
- At least 3 tenants have been successfully impersonated for support, each with a complete entry/exit record in the audit log.
- At least 5 manual plan or trial changes have been made through the UI, each visible in the subscription history.
- The audit log has been reviewed at least once for completeness and found to be trustworthy.

### Phase 2 — "Self-service and real billing"

- Tenant-facing billing portal: tenants see their own plan, status, and invoices (if any), can request a plan change.
- Asaas integration: real PIX/Boleto/cartão recorrente for BRL. The `AsaasBillingProvider` adapter is implemented; the UI is unchanged.
- Webhooks from Asaas update subscription state automatically.
- Dunning emails (smart retries) for failed payments.
- Read-only "support" role and "finance" role in the admin area.

**Success criteria to proceed to Phase 3**:
- At least 80% of new signups complete a paid conversion through the portal without super-admin intervention.
- Failed-payment dunning recovers at least 40% of failed charges automatically.
- At least 3 distinct roles are in use (super-admin, support, finance) with correct permission boundaries.

### Phase 3 — "Scale and compliance"

- Stripe integration for international tenants (BRL stays on Asaas; USD/EUR on Stripe).
- LGPD data subject request workflow: per-tenant data export and erasure, honoring the right to be forgotten.
- Real-time dashboard updates via WebSockets / SSE.
- Anomaly detection: alerts when a tenant's activity drops by >X% week-over-week, or when MRR drops by >Y% in 24 hours.
- API access to admin endpoints (with separate super-admin API tokens) for scripting and integration with BI tools.

**Long-term success criteria**:
- The platform is run by 2+ people with correct role separation and zero accidental cross-tenant data access.
- LGPD audits pass with no findings related to admin area access or audit completeness.
- The founder can answer any "how is the business doing?" question within 30 seconds from the dashboard.

## Success Metrics

Quantitative measures of success for the MVP launch:

- **Adoption**: the founder opens `/admin` at least 3 times per week within 4 weeks of launch.
- **Time to action**: median time from "support ticket received" to "impersonation entry" is under 5 minutes.
- **Audit completeness**: 100% of state-changing super-admin actions appear in the audit log (verified by integration tests).
- **Data isolation**: zero P0 incidents of cross-tenant data leakage in the first 90 days. The cross-tenant query path has explicit code review and a dedicated test suite.
- **Plan change correctness**: 100% of plan changes made through the UI result in the correct subscription record (no manual DB fixes required).
- **Impersonation safety**: zero successful uses of an expired, revoked, or reused magic link. Tested explicitly.
- **Dashboard performance**: `/admin` renders in under 3 seconds p95 with 500 tenants and 100k transactions in the database.

Business impact indicators (post-MVP):

- Reduction in time spent on manual support actions (target: 50% reduction in "look at this user's data" requests).
- Faster resolution of billing exceptions (target: median time-to-resolve under 1 hour).
- Reduction in accidental overage / under-billing caused by drift between code and database state.

## Risks and Mitigations

- **Cross-tenant data leak** (forgetting to opt out of the `BelongsToOrganization` global scope on a new admin endpoint).
  - Mitigation: a dedicated test suite that, for every `/admin/*` route, asserts the response includes data from at least two different tenants when more than one exists. A "no super-admin endpoint is added without a test that proves cross-tenant aggregation" rule.
  - Mitigation: an `AdminQuery` base class / namespace that all super-admin queries go through, with a code review checklist.

- **Impersonation abuse or forgotten impersonation** (super-admin forgets to exit and acts as the wrong user).
  - Mitigation: the persistent banner is impossible to dismiss without exiting.
  - Mitigation: single-use, 15-minute-TTL tokens.
  - Mitigation: every entry and exit is audit-logged with a mandatory reason.
  - Mitigation: future option to require re-authentication every N minutes while impersonating.

- **Manual billing drift** (super-admin forgets to update a subscription after a manual payment).
  - Mitigation: every plan/status change requires confirmation showing the impact on MRR or trial.
  - Mitigation: the subscription history view makes it obvious when a tenant's last change was.

- **LGPD exposure** (super-admin sees all PII across all tenants).
  - Mitigation: the super-admin role is limited to 1–2 people, promoted explicitly via CLI.
  - Mitigation: the audit log records every PII access pattern, ready for future DPO review.
  - Mitigation: the design anticipates a Phase 3 per-tenant data export and erasure workflow.

- **Performance at scale** (cross-tenant queries get slow as the customer base grows).
  - Mitigation: date-bounded aggregations with sensible defaults (last 30/90 days).
  - Mitigation: a 60-second snapshot cache for the main dashboard.
  - Mitigation: indexes on the existing `organization_id` + `created_at` columns are reused.

- **Scope creep into "build a real billing system"** (tempting to start integrating Asaas in MVP).
  - Mitigation: the ADR-001 explicitly defers Asaas/Stripe to Phase 2. The MVP ships only the `ManualBillingProvider` and stubs the others.
  - Mitigation: the success criteria for MVP are met by manual billing alone.

- **Founder fatigue** (the console is built, but only used once and then forgotten).
  - Mitigation: the dashboard is designed to be opened daily, not weekly. The first 5 seconds answer the most important question.
  - Mitigation: a "least active tenants" surface surfaces tenants that need attention, creating a reason to open the console.

- **Stale plan prices** (price list in admin drifts from what was promised on the marketing site).
  - Mitigation: the `plans` table is the single source of truth. The marketing site (out of scope for this PRD) must read from it in a future phase.

## Architecture Decision Records

- [ADR-001: Pluggable Platform Console for Super-Admin](adrs/adr-001.md) — Build `/admin/*` as a first-class Inertia/Vue console with a `BillingProvider` interface, manual-only billing in MVP, Asaas/Stripe stubbed for Phase 2.

## Open Questions

- **What plan prices and SKUs ship at launch?** The PRD assumes three plans (basic, pro, enterprise) with editable BRL prices, but the actual price points and feature limits per plan are not yet decided. This is a go-to-market decision the founder needs to make before launch.
- **Should the magic link be emailed to the super-admin, only displayed in the modal, or both?** Display-only is simpler and never depends on email delivery; emailing is convenient on a second device. The MVP can support both behind a toggle.
- **What is the retention policy for the audit log?** LGPD and good operational hygiene suggest 5+ years, but the database size implications for an append-only log should be considered. A future archive/cold-storage policy is out of scope for MVP.
- **Does the super-admin need to be notified when a tenant's MRR changes automatically** (e.g., when a tenant's plan is updated by a Phase 2 self-service portal)? Phase 2 will revisit this.
- **Should the "least active tenants" view include tenants in `suspended` status?** Today it should probably exclude them; the founder wants to see *live* tenants that are going quiet, not suspended ones they already know about. The exact definition of "activity" (last login, last transaction, last customer created) needs a default.
- **What happens to a tenant's data when the super-admin permanently deletes an account?** There is no permanent delete in the MVP — only suspend. A future "right to erasure" workflow (LGPD Art. 18) is in Phase 3.
- **Should the admin dashboard be available in English in addition to pt-BR?** The MVP is pt-BR only, matching the rest of the app. A toggle is a small future addition.
