# State

**Last Updated:** 2026-08-26T00:00:00-03:00
**Current Work:** Spec-debt sweep ("pente fino") on branch `refactor/pente-fino-specs-pendentes`
(from `develop`). First item — propagating the landing page rebrand palette to the logged-in app
— has its P1 shipped (tokens + dark mode toggle + core pages; see AD-014). P2/P3 (remaining
~24 files, old-token removal) not started. AD-011 through AD-013 (org user management, professional
availability, public booking) were confirmed merged to `develop` today (`git merge-base
--is-ancestor` for all four feature branches returns true) — this doc's four "not yet merged"
notes below were stale and have been corrected. Note: `develop` has ~15 commits past v0.9.0
(Public Booking) that ROADMAP.md never got entries for — landing page rebrand (3 commits, see
`docs/technical/LANDING_REBRAND.md`), SEO meta tags, registration hardening (rate limit/honeypot/
reCAPTCHA v3), Clarity analytics, favicon, phone settings persistence, and a handful of bugfixes
(admin `/admin/tenants` 500, billing `api_key` source, daily-entries select lists). Not backfilled
here — out of scope for this sweep unless the user asks — flagging so it isn't mistaken for
already covered.

---

## Recent Decisions (Last 60 days)

### AD-014: Dashboard Rebrand & Dark Mode — P1 shipped, palette reconciled against real LP colors (2026-08-26)

**Decision:** Started the "pente fino" spec-debt sweep on branch `refactor/pente-fino-specs-pendentes`,
first item being the never-started TODO in `docs/technical/LANDING_REBRAND.md` ("propagate the
LP rebrand to the app"). Found that doc's own reference palette (`rebrand.*` tokens) was itself
stale — the real, shipped `Welcome.vue` uses a different dark/gold palette entirely (hardcoded
hex in a `<style scoped>` block, from a later rebuild). User decided: the real `Welcome.vue`
palette is canonical, not the doc's `rebrand.*` tokens; connect the 50 files of already-written
but never-wired `dark:` classes (found `darkMode: 'class'` configured with zero toggle
mechanism) rather than defer it. Full spec/design/tasks at
`.specs/features/dashboard-rebrand/{spec,design,tasks}.md`.
**P1 shipped**: `tailwind.config.js`'s `primary`/`gold`/`teal` scales replaced in place (same
class names, new hex, HSL-interpolated from `Welcome.vue`'s real CSS custom properties) —
`coral` and the stale `rebrand.*` namespace retired. New `useTheme` composable (first
`localStorage` usage in the app) wired into `AppLayout.vue`'s header as a `PhSun`/`PhMoon`
toggle. `components/ui/Button.vue` got real `dark:` variants (had none). Verified visually via
Playwright MCP against a real login session in both themes.
**Key finding during T11 verification**: keeping token *names* in place while only swapping hex
meant `Dashboard.vue`/`Appointments.vue`/`Customers.vue`/`Customer.vue`/`AppointmentCard.vue`/
`NewAppointmentModal.vue` needed **zero code changes** — they inherited the new palette for
free (several already had 20-30+ pre-existing `dark:` classes, unexpectedly complete). The one
real bug found: T01 initially set `primary.DEFAULT` to the darkest scale step (near-black),
which broke every `bg-primary/10`-style translucent tint in dark mode (dark tint on dark
background = invisible) — old token set's DEFAULT always sat at the mid-tone step; fixed by
restoring that convention (`fix(rebrand)` commit, see `tasks.md` P1 execution notes).
**Also fixed as part of this sweep, unrelated to the rebrand itself**: `.specs/project/STATE.md`
and `ROADMAP.md` had four features (`cash-reconciliation`, `organization-user-management`,
`professional-availability`, `public-booking`) marked "not yet merged to develop" — confirmed via
`git merge-base --is-ancestor` that all four were in fact merged; corrected.
**Pending**: P2 (remaining ~24 non-admin files) and P3 (old-token removal) not started — see
`tasks.md` T12-T37. `ROADMAP.md` also still doesn't have entries for ~15 commits past v0.9.0
(landing rebrand itself, SEO meta, registration hardening, Clarity analytics, a few bugfixes) —
flagged, not backfilled, out of scope for this feature.

### AD-013: Public Booking — self-scheduling link, AvailabilityChecker as a hard block (2026-08-01)

**Decision:** Built the public self-scheduling flow the whole session's PO sequence was leading
to: `GET /agendar/{slug}` (Inertia, no auth) shows the org + active services + active
professionals; `GET /api/public/{slug}/availability` lists real open slots via a new
`AvailableSlotFinder` service (generates candidates stepped by the service's `duration_minutes`
from `opens_at`, filters through `AvailabilityChecker::isAvailable()`); `POST
/api/public/{slug}/appointments` **revalidates availability at write time** (the hard block AD-012
was built for — advisory-only there, rejecting here) before creating anything. Full spec/design/
tasks at `.specs/features/public-booking/{spec,design,tasks}.md`.
**Key reuse, not rebuild:** `AppointmentCreated`'s two existing listeners
(`SendAppointmentConfirmation`, `NotifyAdminsOfNewAppointment`) fire on the public-created
appointment with zero new code — confirmed via a dedicated test
(`test_store_queues_confirmation_email_and_admin_notification`).
**Two research findings that shaped the design, both flagged in spec.md before writing any code:**
1. `AppointmentPolicy::create()` requires an authenticated `User` — unusable for an anonymous
   flow. `PublicBookingController` resolves the `Organization` by slug and calls
   `TenantManager::setCurrentTenant()` manually, unlike `OrganizationInvitationAcceptController`
   (AD-011) which deliberately avoids setting tenant since it looks up by token *across*
   organizations — here the org is already known from the slug, so setting tenant up front is the
   right call, not the wrong one.
2. `ConsentLog` (existing LGPD consent ledger) is `user_id NOT NULL` — can't capture consent from
   a `Customer`, who never has an account. Built a separate `customer_consents` table rather than
   retrofitting a legally-sensitive table already in production with nullable dual-FKs.
**Refactor along the way:** `AppointmentController::buildServiceSnapshot()` (private, computes
`ends_at` + commission split from a `Service`) was extracted into a `BuildsAppointmentSnapshot`
trait so `PublicBookingController` doesn't duplicate — and risk silently diverging from — that
formula. Pure extraction, verified via the full existing `AppointmentController` test suite (173
tests) staying green with zero changes.
**Process note:** first fully "no surprises" feature of the three built this session — no
mid-execution scope corrections, no flaky-test investigation, no dependency the Design phase
missed. Likely because it's the one built with the most upstream groundwork already in place
(AvailabilityChecker, BusinessHour, ProfessionalTimeBlock all shipped in AD-012 specifically to
make this straightforward). One near-miss caught before it became a bug: hardcoded a fixed past
date ('2026-06-09') in test fixtures copied from AD-012's AvailabilityChecker tests, which don't
care about past/future — but this feature's `after_or_equal:today` validation does. Caught
immediately by the RED/GREEN cycle (tests failed with a validation error, not a logic bug), fixed
by computing a dynamic future Tuesday instead.
**Impact:** New table `customer_consents`, new `AvailableSlotFinder`/`BuildsAppointmentSnapshot`,
new `PublicBookingController`, new `PublicBooking/Show.vue` (4-step wizard: service → professional
→ date/slot → customer info + consent). `composer run test`: 1573 passed, 8 skipped, 0 failed.
**Pending:** merged to `develop` (confirmed 2026-08-26); visual browser walkthrough still pending
(same recurring gap as AD-009 through AD-012 — worth actually addressing at some point rather than
repeating the same caveat five times).

### AD-012: Professional Availability — business hours + time blocks, advisory-only for now (2026-08-01)

**Decision:** Built salon-wide weekly business hours (`business_hours`, 7 rows/org, admin-only
write) and per-professional one-off time blocks (`professional_time_blocks`, whole-day or a
specific window, any org member can manage — reuses `ProfessionalPolicy::update()`, no new Policy
class), combined into a new `AvailabilityChecker` service (`isAvailable()`/`unavailabilityReason()`
returning `salon_closed`|`outside_business_hours`|`professional_blocked`|`professional_booked`|
`null`) and a batch `Collection::loadAvailability()` macro mirroring the existing `loadHasConflict`
N+1-avoidance pattern. Wired into `AppointmentController` as a new `outside_availability` field —
**advisory only**, never blocks create/update, exactly like the existing `has_conflict` badge. Full
spec/design/tasks at `.specs/features/professional-availability/{spec,design,tasks}.md`.
**Key finding, fixed along the way (G4):** `Appointment::computeHasConflict()` (and the
`loadHasConflict` macro) compared `starts_at` for exact equality, not real interval overlap — two
series appointments at 10:00-11:00 and 10:30-11:30 for the same professional genuinely overlap but
weren't flagged. Fixed to `o.starts_at < this.ends_at AND o.ends_at > this.starts_at`, scope
unchanged (still series-only — `outside_availability` is the new, broader, non-series-scoped
concept; `AvailabilityChecker` does its own overlap check rather than calling
`computeHasConflict()`, deliberately not reusing the series-scoped one).
**Process notes:**
1. Fixing the overlap math required a prerequisite fix to `AppointmentFactory`: `ends_at` was
   computed from the factory's own internally-random `starts_at` in `definition()`, so a test
   overriding only `starts_at` left `ends_at` stale — invisible under the old exact-match bug,
   would have made every new overlap test flaky. Fixed via `afterMaking()` recomputing `ends_at`
   from the final attributes (commit `27ed4f23`).
2. A *second*, subtler flake surfaced during the T12 full-suite gate: `loadHasConflict`'s
   `$seriesAppointments` filter excludes candidates by their **own** status
   (`cancelled`/`no_show`), separately from `computeHasConflict()`'s filtering of the *other*
   appointment's status — an existing, undocumented distinction. Two appointments in a new bulk
   test didn't pin an explicit `status`, so `AppointmentFactory`'s random default occasionally
   excluded one from evaluation (~40% failure rate). The first full-suite occurrence was wrongly
   written off as unrelated noise in the `loadAvailability` commit message; it recurred on the next
   full run, was actually investigated this time, and traced to the real cause (commit `cd551c8a`).
   **Lesson for next time:** a test failure that "doesn't reproduce in isolation" but occurs in a
   full-suite run is not evidence of harmless flakiness — it's evidence the reproduction attempt
   was too shallow (isolated runs happened to get lucky too, on the first attempt). Rerun several
   times, isolated, before writing anything off.
3. T9/T10/T11 (frontend) were delegated to 3 parallel sub-agents, same pattern as the previous two
   features — but all three failed mid-task on the session's usage limit before committing
   anything (one left a single harmless uncommitted import-line edit, discarded). Finished all
   three directly instead; same deliverables, same gate checks. Worth remembering: parallel
   sub-agent delegation consumes from the same session budget as direct work, and a long session
   with two prior full-feature builds already behind it may not have budget left for a third
   round of delegation — check budget/time-of-day before assuming sub-agents are "free" parallelism.
**Impact:** New tables `business_hours`/`professional_time_blocks`, new
`AvailabilityChecker` service, new `BusinessHourController`/`ProfessionalTimeBlockController`,
`outside_availability` wired into `AppointmentController` (index/show/update/storeSeries) and
`AppointmentCard.vue` (new amber badge, unlike the red conflict badge not restricted to series
appointments), new "Horário de Funcionamento" section in `Organization.vue`, new time-block modal
in `Professionals.vue`. `composer run test`: 1554 passed, 8 skipped, 0 failed.
**Pending:** merged to `develop` (confirmed 2026-08-26); visual browser walkthrough still pending
(same recurring gap as AD-009/AD-010/AD-011).

### AD-011: Organization User Management — invite by email, roles, removal, org switcher (2026-08-01)

**Decision:** Built full team management for the multi-tenant app: `OrganizationUserController`
was previously read-only (`index()` only — no way to invite, promote/demote, or remove anyone).
Added invite-by-email (`OrganizationInvitation` model, opaque 64-char token hashed with SHA-256,
7-day expiry, same shape as `ImpersonationToken` but with an accept/revoke ledger instead of
single-use — mirrors that precedent rather than reinventing it), a public accept flow covering 3
scenarios (new account, existing account already logged in as the invited email, existing account
not logged in — the last one sets `session('url.intended')` by hand since the accept route isn't
behind the `auth` middleware that would normally do that), role change + removal with a last-admin
guard, and — because this is the first feature to make multi-org membership actually reachable — an
organization switcher (header dropdown + `POST /api/organization/switch`, only rendered when a user
belongs to more than one org). Full spec/design/tasks at
`.specs/features/organization-user-management/{spec,design,tasks}.md`.
**Key technical finding:** `UserCurrentOrganizationFinder` resolves `current_organization_id` by
checking only the target organization's `status`, never whether the user still belongs to it. This
was harmless before (nothing could remove a user from an org), but member removal is exactly the
feature that makes it reachable — fixed by clearing/reassigning `current_organization_id` on
removal (ORGU-03, tested).
**Key technical decision:** invitation lookups (`OrganizationInvitation::where('token_hash', ...)`)
explicitly call `->withoutGlobalScope('organization')`. The `BelongsToOrganization` trait's scope is
a no-op with no tenant set, which is true for a real guest request in production — but
`Tests\TestCase::setUp()` always pre-sets a default tenant for test convenience, so tests silently
failed to find invitations belonging to a *different* test-created org until the scope was
explicitly bypassed. Worth remembering for any future public/guest-facing controller that queries a
`BelongsToOrganization` model by something other than the current tenant.
**Corrections made mid-session:** two claims from earlier in this session's PO analysis turned out
to be wrong on closer inspection — the appointment-reminder scheduler was already wired in
`routes/console.php` (Laravel 11+ moved scheduling there from `app/Console/Kernel.php`, which is
what an earlier grep had checked instead), and transactional e-mail is more built-out than
`CLAUDE.md`'s "Known Gaps" section suggests (`AppointmentConfirmation` already fires via event
listener, `MonthlyReport` is already scheduled). Neither `CLAUDE.md` nor `AGENTS.md` has been
corrected yet — flagged here so it isn't lost.
**Scope decision made mid-conversation, not upfront:** the org-switcher (ORGU-06) wasn't in the
original spec — it was added after the user pushed back on treating "no way to switch active org"
as pre-existing/out-of-scope, correctly pointing out that this feature is what makes the gap
reachable for the first time. Bundled as a P2 story in the same spec rather than a separate feature,
since it's small (one endpoint, one dropdown) and tightly coupled to ORGU-02/03.
**Process note:** same branch-hygiene mistake as AD-010 happened again — the first commit
(spec+design+tasks docs) landed on `develop` before the feature branch was created, caught and
moved with `git branch` + `git reset --hard origin/develop` before any further work (safe only
because nothing had been pushed). Also found during Tasks execution: T3 (`store()`, invite
creation) needs `URL::temporarySignedRoute('invitations.show', ...)`, and that named route is only
defined in T4 — a real dependency the Design phase missed by scoping T3 as depending only on
T1/T2. Executed T4 before T3 to resolve it; tasks.md updated to record this rather than silently
reordering.
**Impact:** New table `organization_invitations`, new model/policy-free (uses the same inline
`abort_if(!$user->isAdmin(...))` guard as `OrganizationController::update()`, no dedicated Policy
class) controllers (`OrganizationInvitationController`, `OrganizationInvitationAcceptController`,
`OrganizationSwitchController`), extended `OrganizationUserController` (update/destroy),
`auth.user.organizations` added to Inertia shared props, new `Equipe` section in `Organization.vue`,
new public `Pages/Invitations/Accept.vue`, new org-switcher dropdown in `AppLayout.vue`.
`composer run test`: 1516 passed, 8 skipped, 0 failed. Frontend tasks (T7/T8/T9) were delegated to 3
parallel sub-agents (genuinely disjoint `.vue` files, no shared-file risk) with fully self-contained
prompts (exact API contracts, exact files to read for visual precedent, exact gate-check and commit
instructions); all three passed gate checks and were spot-checked by hand afterward rather than
trusted blindly.
**Pending:** merged to `develop` (confirmed 2026-08-26); visual browser walkthrough still pending
(same recurring gap as AD-009/AD-010).

### AD-010: Cash Reconciliation — brought back "conferência" without reviving the CashRegister session gate (2026-08-01)

**Decision:** Client asked for the ability to reconcile revenue (expected vs. counted) that was
lost when `CashRegister` was removed (`remove-cash-register-session`, PR #55) — but the removal's
whole point was that the open/close session gate blocked writes for zero benefit. Built a narrower
replacement instead of reviving the session concept: a new `cash_reconciliations` table — one
immutable snapshot row per reconciliation (`expected_amount` calculated from paid
`DailyServiceEntry` + `CashTransaction` in a date range, `counted_amount` entered manually,
`difference_amount` derived), created via `POST /api/cash-reconciliations` with **no update/delete
route at all** (`apiResource(...)->only(['index','store'])`) — same append-only-ledger pattern as
`loyalty_point_transactions`/`audit_logs`, no soft deletes. Scope = total revenue across all
payment methods (not just physical cash — the client's original pain was never about counting
cash drawers). Any org member can create/view (matches `CashTransactionPolicy`). UI: new
"Conferência" tab in `Reports.vue`, 6th tab alongside resumo/despesas/pagamentos/transacoes/
desempenho.
**Reason:** The non-negotiable constraint carried over from the removal spec — creating a
reconciliation must never block, and must never be blocked by, any `CashTransaction`/
`DailyServiceEntry` write. Explicitly tested (`test_creating_a_reconciliation_does_not_block_
subsequent_cash_writes`).
**Impact:** New table/model/policy/request/controller (`CashReconciliation*`), 2 new routes,
10 new Feature tests (`tests/Feature/Api/CashReconciliationTest.php`). `composer run test`:
1472 passed, 8 skipped, 0 failed. Full spec at `.specs/features/cash-reconciliation/spec.md`.
**Process note:** Work started directly on `develop` by mistake (first commit landed there before
being caught and moved) — the spec itself documented the intended branch
(`feature/cash-reconciliation`) but the branch wasn't actually created first. Moved the commit
after the fact with `git branch` + `git reset --hard origin/develop` (safe here only because
nothing had been pushed yet). Lesson: create the feature branch as the very first step of Execute,
before the first file write, not after.
**Pending:** Not yet merged to `develop`; visual browser walkthrough still pending (same recurring
gap as AD-009).

### AD-009: Loyalty Points Program — gross_amount becomes net to keep reports correct for free (2026-07-21)

**Decision:** Built the "Programa de fidelidade (pontos)" backlog item end-to-end: customers earn
1 point per R$ spent (ratio configurable per org, toggle in `Settings.vue`), redeem points as a R$
discount on a future `DailyServiceEntry`, admin can manually adjust with a mandatory reason, and
balance is always `SUM(points)` over a new append-only `loyalty_point_transactions` ledger — never
denormalized. Full spec/design/tasks at `.specs/features/loyalty-points/{spec,design,tasks}.md`.
**Key technical decision**: `daily_service_entries.gross_amount` was redefined to hold the NET
(post-discount) amount rather than adding a separate discount-subtracting step to every report
aggregate. `ReportsController` sums `gross_amount` as `revenue` in 5+ places (dashboard, chart, top
services, PDF, professional performance) — making `gross_amount` already-net means zero of those
queries needed to change, and `profit = revenue - commission - expenses` is automatically correct
without touching a single report query. The trade-off: commission needed a separate `original_amount`
base (pre-discount price) so the professional's commission isn't reduced by a discount that's a
salon cost, not a professional cost — this mirrors the `original_appointment_price` pattern already
established on this exact model, so it cost nothing extra in complexity. Manually verified via
`php artisan tinker`: a period with a 1000+200(net 150) entries reported `revenue=1150`, confirming
the net-amount design holds in practice, not just in unit tests.
**Reason:** Discovered while writing the design doc — the alternative (keep `gross_amount` as the
full price, add `loyalty_discount_amount`, update every report aggregate to subtract it) is strictly
more surface area and strictly higher risk of silently overstating profit if any one aggregate were
missed.
**Impact:** New table `loyalty_point_transactions`, 2 new columns on `organizations`, 4 new nullable
columns on `daily_service_entries` (`original_amount`, `loyalty_points_earned`,
`loyalty_points_redeemed`, `loyalty_discount_amount`), new `LoyaltyPointService` (16 unit tests),
wired into `DailyServiceEntryController` (7 new tests), new
`GET/POST /api/customers/{id}/loyalty-history|loyalty-adjustments` and
`GET/PUT /api/organization/loyalty-settings` endpoints, UI in `Settings.vue`/`Customer.vue`/
`DailyEntries.vue`. `composer run test`: 1452 passed, 8 skipped, 0 failed.
**Process note:** `Agent` tool's `isolation: "worktree"` defaults to branching from `main`, which
lags significantly behind `develop` in this repo (missing the entire subdomain-tenancy and cash-
register refactors). Two of five parallel sub-agent tasks in this feature failed or needed manual
recovery because of this (one agent self-detected and fast-forward-merged `develop` before
proceeding; another correctly reported itself Blocked rather than guessing). Prefer implementing
directly (no worktree isolation) for tasks that depend on very recent `develop` history until this
is fixed, or explicitly instruct sub-agents to rebase onto `origin/develop` first.

### AD-008: Remove Subdomain-Based Tenancy — in progress, T6 cancelled after incomplete blast-radius research (2026-07-21)

**Decision:** Removing subdomain-based multi-tenancy entirely (single application domain; tenant
resolved purely via `current_organization_id`/`UserCurrentOrganizationFinder`, already the existing
fallback). Motivated by both infra cost (wildcard DNS/TLS per tenant) and UX cost (a user who
doesn't know their subdomain can't reach the right login). Full spec at
`.specs/features/remove-subdomain-tenancy/{spec,design,tasks}.md`. T1-T5 shipped: `TenantMiddleware`
and `HandleInertiaRequests` now resolve tenant solely via `UserCurrentOrganizationFinder` (fixing a
latent bug along the way — `HandleInertiaRequests` filtered `status = 'active'` only, missing
`'trial'` orgs, now aligned with every other resolution path); `LoginResponse`/`RegisterResponse`
dropped the cross-host redirect dance; `SubdomainTenantFinder`, `SubdomainUrlBuilder`, and
`config/multitenancy.php` deleted along with their tests; `AppLayout.vue`'s subdomain footer
removed.
**T6 course-correction:** the plan originally included a destructive migration dropping
`organizations.slug` + deleting `OrganizationSlugService`, based on an initial codebase scan that
concluded "no consumer other than subdomain routing exists." That scan was wrong — while
implementing T6, found `organizations.slug` is actively used as a human-readable tenant identifier
in the super-admin console: `TenantController::index()` search (`app/Http/Controllers/Admin/TenantController.php:45`),
`PlatformMetricsService` tenant payloads, and 3 Vue pages (`Admin/Tenants/Index.vue`,
`Admin/Tenants/Show.vue`, `Admin/Users/Show.vue`). Stopped before running the migration, reverted
the in-progress model/factory/test edits, and confirmed with the user: keep `slug` and
`OrganizationSlugService` entirely — only their (already-removed) role in subdomain auth routing
goes away. `spec.md`/`design.md`/`tasks.md` updated to record T6 as cancelled rather than silently
dropped.
**Reason:** User's call once presented with the corrected scan — decoupling from subdomain routing
was the actual goal; removing a still-useful admin-console identifier was never the intent, it was
an artifact of incomplete initial research.
**Impact:** Confirms the Knowledge Verification Chain's codebase-first step needs to include
*every* consumer surface (including the super-admin console, which lives in a separate route/page
tree from the tenant app) before declaring a column "dead." See new Lesson Learned L-002.

### AD-007: Customer Consolidated History fixed a live field-mismatch bug in the same pass (2026-07-21)

**Decision:** While building the "Histórico do cliente consolidado" feature (stats block +
paginated history on `Customer.vue`), discovered `Customer.vue` was reading
`apt.scheduled_at`/`apt.total_price` (Appointment has no such columns — real ones are
`appointment_date`+`starts_at` and `service_price`) and `entry.price` (DailyServiceEntry's real
column is `gross_amount`). Both silently rendered `Invalid Date`/`R$ 0,00` in production. User
chose to fix this in the same pass rather than defer it, since it's the exact section being
touched. Full spec at `.specs/features/customer-consolidated-history/spec.md`.
**Reason:** Fixing separately would have meant touching the same lines twice and shipping a new
feature next to a visibly broken table.
**Impact:** Also replaced the old unbounded `$customer->load(['appointments',
'dailyServiceEntries'])` eager load in `CustomerController::show()` with a `stats` block computed
server-side, plus real pagination via the existing `/api/appointments` and
`/api/daily-service-entries` endpoints (new `customer_id` filter added to both). No more unbounded
payload growth for long-time customers.

### AD-006: Professional↔User linking shipped with minimal scope (2026-07-21)

**Decision:** Resolved the AD-005 deferred idea. Added `professionals.user_id` (nullable FK,
`nullOnDelete`, unique per `organization_id`) plus `GET /api/organization/users` and validation on
`ProfessionalController::store/update`. `ReportsController::professionalsPerformance` now checks
`$user->isAdmin($organizationId)`: admins see all professionals (unchanged), a linked attendant
sees only their own row, an unlinked attendant sees an empty list. User explicitly chose the
minimal scope for both open questions: (1) this only restricts the Performance Dashboard, no other
screen (agenda, lançamentos, etc.); (2) the link is created by an admin editing an existing
Professional's form — no combined "invite attendant + create professional" flow. Full spec at
`.specs/features/professional-user-linking/{spec,tasks}.md`.
**Reason:** A general-purpose linkage (invite flow, multi-screen restriction) would have expanded
scope well past what was needed to unblock the one dashboard that motivated this work.
**Impact:** `professionals.user_id` now exists and can be reused by future features (e.g. "minha
agenda" for attendants) without another schema migration — see the new Deferred Idea below for
that potential follow-up.

### AD-005: Professional Performance Dashboard ships without Professional↔User linkage (2026-07-20)

**Decision:** During Specify for the "Dashboard de performance por profissional" backlog item, the
user's original ask for permissions ("attendant vê só o próprio") turned out to be unimplementable
as-is: `professionals` has no `user_id` and no relation to `User` at all — it's a pure organization-
scoped record (name, phone, comissão padrão). User chose to simplify: this version has no
per-user restriction, same access as the rest of `/relatorios` (any authenticated org user sees all
professionals). Full spec at
`.specs/features/professional-performance-dashboard/spec.md`.
**Reason:** Adding `professionals.user_id` would have expanded scope significantly (migration,
account-linking UI, auth changes) for a feature that was meant to be Medium-sized. Restricting by
"logged-in professional" is deferred until that linkage exists for another reason.
**Impact:** Shipped `GET /api/reports/professionals-performance` + "Desempenho" tab in `Reports.vue`.
See Deferred Ideas below for the linkage follow-up.

### AD-004: Remove the cash register session concept entirely (2026-07-20)

**Decision:** During Specify for the "v0.5.3 Sangria/Suprimento UX" backlog item, the user
clarified the real ask is much bigger: remove the `CashRegister` open/close session concept
entirely (no physical cash reconciliation happens, so it's pure bureaucracy blocking writes) and
replace it with a continuous, always-on financial report. Full spec written at
`.specs/features/remove-cash-register-session/spec.md`. Key decisions: (1) no physical cash
counting ever mattered, safe to remove; (2) destructive migration OK (same precedent as the
Packages refactor — MSESS-ADR-005); (3) keep the 4 `CashTransaction` types
(income/expense/withdrawal/supply), just drop the "caixa aberto" gate and `cash_register_id`; (4)
no formal period closing — reports stay date-range-driven like `/api/reports` already is; (5)
cash-register open/close email notifications are removed outright, no replacement (a periodic
summary email is explicitly a separate, out-of-scope feature); (6) a single new `/financeiro` page
replaces `/caixa` + `/caixa/transacoes/{type}`.
**Reason:** The open/close gate blocks `DailyServiceEntryController`/`CashTransactionController`
writes for a control that provides zero value in practice, and `/api/reports` doesn't even include
`CashTransaction` totals today — the "cash flow" and "financial report" surfaces are disconnected.
**Impact:** This is a Complex-scope refactor (5+ models/services, ~15 controller/policy/request
files, 4 routes, 14 Vue files, 4 migrations, 10 test files, plus events/listeners/mailables — see
the dependency map embedded in the spec's Problem Statement research). Needs a Design phase before
Tasks. Supersedes the old v0.5.3 backlog entry in ROADMAP.md.

### AD-003: Cartão subscribe smoke test found and fixed a real snake_case/camelCase field bug (2026-07-20)

**Decision:** Ran the pending manual smoke test for the Cartão flow directly against the real Asaas
sandbox (`AsaasBillingProvider::subscribe(method: Cartao)`, via `php artisan tinker`, DB wrapped in
a rolled-back transaction, sandbox subscription cancelled after — no residue). Found that
`SubscribeRequest`/`BillingController` validate and forward `credit_card`/`credit_card_holder_info`
in **snake_case** (`holder_name`, `expiry_month`, `expiry_year`, `cpf_cnpj`, `postal_code`,
`address_number`), but `AsaasClient::createSubscription` passed those arrays straight into the
Asaas request body untranslated — Asaas's actual API requires **camelCase**
(`holderName`, `expiryMonth`, `expiryYear`, `cpfCnpj`, `postalCode`, `addressNumber`). Confirmed via
real sandbox call: request failed with `invalid_creditCard` errors ("Informe o nome do portador",
"...mês de vencimento...", "...ano de vencimento...") — every real Cartão subscribe attempt in
production would have failed with a 422.
**Fix**: added `AsaasClient::mapCreditCardKeys()`/`mapCreditCardHolderInfoKeys()` translating
snake_case → camelCase at the Asaas API boundary (`app/Services/Asaas/AsaasClient.php`). Re-ran the
same sandbox smoke test after the fix — subscription created successfully (`status: ACTIVE`),
cancelled cleanly. Strengthened `AsaasClientTest::test_create_subscription_credit_card_body_shaped`
to use the real snake_case input shape and assert the translated camelCase keys, so this can't
regress silently again (the bug was invisible to all prior tests because they either passed
already-camelCase fixtures or only asserted `isset($body['creditCard'])` without checking key
names). Also fixed a stale docblock on `AsaasBillingProvider::subscribeCartao()` that still
described the fictional Asaas JS SDK tokenization (superseded by B-001).
**Reason:** This is exactly the class of bug mocked HTTP tests structurally cannot catch — the
"manual smoke test / no JS runner" todo (see Todos) was raised for this exact risk.
**Impact:** `subscribe(method: Cartao)` now works correctly end-to-end against the real Asaas API.
The pending manual-smoke-test Todo below is now closed.

### AD-002: Roadmap/spec docs synced with actual code state (2026-07-20)

**Decision:** Corrected `.specs/project/ROADMAP.md` and two spec.md files that were stale relative
to code: v0.4.0 Multi-Session Appointments was marked 🟡 in-progress but is fully shipped (T01–T19
complete, 1459 tests green, zero `ServicePackage*` residue outside historical migrations); v0.5.1
Asaas Payment Methods (Cartão+Boleto) was marked 🔵 not-implemented but is fully shipped and tested
(`SubscribeCardFlowTest`, `SubscribeBoletoFlowTest`, `AsaasBillingProviderSubscribe{Card,Boleto}Test`).
Also corrected `asaas-payment-methods/spec.md` PAY-002, which still described the fictional
"Asaas JS SDK" tokenization flow superseded by B-001.
**Reason:** Discovered during a full project-status analysis (`composer run test`,
`npm run check:imports`, `npm run build` all green) — docs hadn't been updated after these features
actually shipped.
**Impact:** ROADMAP.md now shows only two real open items: v0.5.1's manual Cartão sandbox smoke
test (see Todos) and the PCI/SAQ-D review (see Deferred Ideas). No code changes were needed —
this was a docs-only correction.

### AD-001: Asaas webhook auth mechanism confirmed as-is (2026-07-20)

**Decision:** Keep the current webhook auth mechanism — static token in the `asaas-access-token`
header, compared via `hash_equals` in `AsaasWebhookAuth` middleware. No change to HMAC-signed
payloads.
**Reason:** Confirmed against official Asaas docs (docs.asaas.com/docs/autenticação,
docs.asaas.com/docs/sobre-os-webhooks): Asaas's own recommended mechanism IS a static
authentication token sent in the `asaas-access-token` header, validated server-side. There is no
HMAC-payload-signing option in their webhook model.
**Trade-off:** None — this was already the correct implementation, just unconfirmed until now.
**Impact:** ASAAS-HARD-08 closed with no code change required.

---

## Active Blockers

*(none open)*

## Resolved Blockers

### B-001: Asaas has no client-side card tokenization SDK — `useAsaasSdk.ts` is built on a false premise

**Discovered:** 2026-07-20, during ASAAS-HARD-02/03 investigation (T1). Confirmed via official Asaas
docs (docs.asaas.com/docs/pci-dss-1): "Asaas does not provide the 'Client-Side Tokenization' option
via front-end... recommended that your application be certified in SAQ-D." `useAsaasSdk.ts` loaded
a script (`https://cdn.asaas.com/asaas.js`) and called `window.Asaas.card.tokenize(...)` — neither
existed, so the Cartão checkout path was very likely broken end-to-end in production.
**Resolved:** 2026-07-20. User chose the backend pass-through option — the only pattern Asaas
actually supports, and the backend (`SubscribeRequest`/`AsaasClient::createSubscription`) already
accepted raw card fields, so this was the smallest correct fix. `useAsaasSdk.ts` deleted;
`SubscribeModal.vue::submitCartao()` now submits raw card fields directly to
`POST /api/billing/subscribe`. UI copy on the Cartão form corrected to describe the real data path
(HTTPS to our backend, not persisted, never sent to a third party from the browser). Removed the
now-dead `https://*.asaas.com` CSP allowance from `SecurityHeaders` (`script-src`/`connect-src`).
**PCI note:** raw card data now visibly transits the Laravel backend on every Cartão subscribe (not
persisted, but present in the request). This was already effectively true — the fictional SDK never
protected it — but a SAQ-D compliance review is a business follow-up; see Deferred Ideas below.

---

## Lessons Learned

### L-002: "grep the codebase for consumers" must explicitly include the super-admin console tree

**Context:** During Design for AD-008 (remove-subdomain-tenancy), a dedicated research pass grepped
`app/`, `resources/js/`, `config/`, `routes/`, `tests/` for `organization.slug` consumers and
concluded none existed outside subdomain routing. It missed `app/Http/Controllers/Admin/`,
`app/Services/Admin/`, and `resources/js/Pages/Admin/` — the super-admin console is a fully separate
route/page tree (per CLAUDE.md's own Super-admin console section) and was never explicitly
included in the grep scope or prompt.
**Problem:** The spec's Out-of-Scope table asserted "no other consumer exists" for `organization.slug`
based on that incomplete scan; a destructive migration was planned and nearly executed against a
column that's actively rendered/searched in 3+ admin Vue pages.
**Solution:** Caught before the migration ran — mid-Execute, while re-verifying call sites for T6,
a broader grep (`tests/`, `database/seeders/`, `app/`, `resources/js/`) surfaced the admin console
hits. Reverted in-progress edits, corrected the spec/design/tasks docs (see AD-008).
**Prevents:** Any future "is X dead code / safe to remove" research must explicitly enumerate ALL
route/page trees this project has (tenant app under `web.php`/`Pages/`, super-admin console under
`admin.php`/`api-admin.php`/`Pages/Admin/`, webhooks) rather than grepping only the most obviously
relevant directories. A "no other consumer" claim in a spec's Out-of-Scope table should name which
directories were actually searched, not just assert the conclusion.

### L-001: `.specs/features/asaas-payment-methods/spec.md` assumed a client-side Asaas SDK that doesn't exist

**Context:** The original v0.5.1 spec (PAY-002) required "Front carrega Asaas JS SDK; dados do
cartão NÃO saem do client como PAN" — this was based on an unverified assumption, not confirmed
against Asaas's actual API capabilities before implementation.
**Problem:** The Knowledge Verification Chain (codebase → project docs → official docs) wasn't
followed before writing the original card-payment spec; the implementation shipped code that calls
a non-existent SDK.
**Solution:** Confirmed the real Asaas model via official docs before touching this again (see
B-001).
**Prevents:** Future specs for any external payment/SDK integration should verify the vendor's
actual client-side capabilities against official docs BEFORE writing acceptance criteria that
assume a specific integration pattern (e.g., "tokenized via JS SDK").

---

## Deferred Ideas

- [ ] Full PCI/SAQ-D compliance review of the card payment path (raw card data transits the
      Laravel backend on Cartão subscribe) — captured during: asaas-integration-hardening (B-001).
- [x] ~~Add `professionals.user_id` linkage so an attendant's login can be tied to their own
      Professional record~~ — done 2026-07-21, see AD-006.
- [ ] Extend the now-existing `professionals.user_id` link beyond the Performance Dashboard — e.g.
      a combined "invite attendant + create professional" flow, or restricting agenda/lançamentos
      to the attendant's own records — explicitly deferred during professional-user-linking (AD-006)
      to keep that feature's scope minimal.

---

## Todos

- [x] ~~Manual smoke test of the Cartão checkout flow in sandbox~~ — done 2026-07-20 at the
      backend/Asaas-API layer (no browser tool available to drive `SubscribeModal.vue` visually;
      confirmed `AsaasBillingProvider::subscribe(method: Cartao)` end-to-end against the real
      sandbox instead). Found and fixed a real bug — see AD-003. The Vue component itself
      (`SubscribeModal.vue::submitCartao()`) still hasn't been visually exercised in a browser.
- [ ] Exercise the new "Desempenho" tab (`Reports.vue`) visually in a browser — no browser tool
      available in this session (same pattern as B-001/Cartão, the Transações tab, and the
      Exportar PDF button). Feature-tested at the API layer instead
      (`ReportsProfessionalsPerformanceTest`, 8 tests green).
- [ ] Exercise the "Usuário vinculado" dropdown (`Professionals.vue`) visually in a browser — same
      no-browser-tool limitation. Feature-tested at the API layer instead
      (`OrganizationUserApiTest` + `ProfessionalApiTest` linking tests, all green).
- [ ] Exercise the new "Histórico" section (`Customer.vue`) visually in a browser — same
      no-browser-tool limitation. Feature-tested at the API layer instead (`CustomerApiTest` stats
      tests + `AppointmentApiTest`/`DailyEntryApiTest` customer_id filter tests, all green).
