# Remove Subdomain-Based Tenancy Specification

## Problem Statement

Neezor currently resolves the active tenant primarily from the request's subdomain
(`salao-x.neezor.com.br` → `Organization` with `slug = 'salao-x'`), with a same-user fallback to
`current_organization_id` that already exists (`UserCurrentOrganizationFinder`). This creates two
problems: (1) **infra cost** — every tenant needs a working wildcard DNS entry and TLS cert, and
cross-subdomain cookies (`SESSION_DOMAIN`) and CORS wildcard patterns exist only to support this;
(2) **UX cost** — a user who doesn't remember/know their salon's exact subdomain can get stuck
before ever reaching a login form for the right tenant. Since every user belongs to exactly one
organization today (no code path attaches a user to 2+ orgs — see `.specs/project/STATE.md`
Deferred Ideas), the subdomain lookup is solving a disambiguation problem that doesn't actually
exist for any current user: `UserCurrentOrganizationFinder` alone is sufficient and already battle
tested as the existing fallback path.

**Decision:** collapse to a single application domain. Tenant resolution becomes purely
session/user-based: `TenantMiddleware` resolves the organization from the authenticated user's
`current_organization_id` (falling back to their first active/trial org, exactly as
`UserCurrentOrganizationFinder` already does) — no subdomain lookup at all.

## Goals

- [ ] All tenant resolution happens via `current_organization_id`/`UserCurrentOrganizationFinder`;
      `SubdomainTenantFinder` and `SubdomainUrlBuilder` are deleted, not just unused.
- [ ] Login/registration keep the user on the single app domain — no cross-host redirect.
- [ ] `organizations.slug` column and `OrganizationSlugService` are **kept** — corrected mid-Execute
      (see `.specs/project/STATE.md` AD-008): `slug` is a real consumer beyond subdomain routing,
      used as a human-readable tenant identifier in the super-admin console
      (`TenantController::index()` search, `PlatformMetricsService` tenant payloads, and 4 Vue
      pages under `Admin/`). Only its subdomain-routing role is removed; the column, mutator, and
      service stay exactly as-is.
- [ ] Cookie (`SESSION_DOMAIN`) and CORS (`allowed_origins_patterns` wildcard) configs simplify to
      single-domain, dropping their `APP_PARENT_DOMAIN`-derived logic.
- [ ] `composer run test`, `npm run check:imports`, `npm run build` stay green throughout.

## Out of Scope

| Feature | Reason |
| --- | --- |
| Multi-org-per-user / org switcher / invite flow | Explicitly deferred (STATE.md Deferred Ideas) — this refactor removes subdomain routing, it does not add multi-org support. If that ships later, tenant selection would be a separate feature on top of the now-simplified `UserCurrentOrganizationFinder`-only resolution. |
| Super-admin console / impersonation changes | Confirmed via codebase scan: impersonation (`ImpersonationController`, `EnsureSuperAdmin`) has zero subdomain/parent-domain dependency. Untouched. Tenant Management's use of `organization.slug` as a display/search identifier is also untouched — it was never subdomain-routing related, just missed in the initial blast-radius scan (see AD-008). |
| Removing `organizations.slug` / `OrganizationSlugService` | **Reversed mid-Execute** — originally planned (see superseded Goals bullet in earlier drafts), but `slug` turned out to be a real consumer in the super-admin console, not dead weight. Kept as-is; only decoupled from subdomain routing. |
| Rewriting past CHANGELOG.md entries describing the old subdomain architecture | Historical record, left as-is. |
| Production DNS/TLS decommissioning (removing the wildcard cert, updating deployment config outside this repo) | Infra operations outside the codebase; flagged as a deploy-time follow-up, not a code task. |

---

## User Stories

### P1: Login and registration work on a single domain, no subdomain required ⭐ MVP

**User Story**: As any user (admin or attendant), I want to log in and register at one fixed
application URL, so that I never need to know or guess my organization's subdomain.

**Why P1**: This is the core value of the refactor — removes the exact failure mode reported
(user unsure which subdomain is theirs).

**Acceptance Criteria**:

1. WHEN a user submits valid credentials on `/login` THEN the system SHALL authenticate them and
   redirect to the intended path or dashboard on the **same host**, resolving their organization
   via `current_organization_id` (falling back to their first active/trial org) — no
   `X-Inertia-Location` cross-host redirect.
2. WHEN a new user completes registration THEN the system SHALL create their organization exactly
   as today (still generates a `name`; no longer generates/validates a `slug`) and land them on the
   dashboard on the same host.
3. WHEN an authenticated request reaches any tenant-scoped route THEN `TenantMiddleware` SHALL
   resolve the organization solely via `UserCurrentOrganizationFinder` (or equivalent inlined
   logic) — `SubdomainTenantFinder` is not invoked because it no longer exists.
4. WHEN a request has no authenticated user and no resolvable organization (e.g. guest hitting a
   tenant-scoped route directly) THEN the system SHALL continue to return 403, matching current
   behavior for unauthenticated tenant access.

**Independent Test**: Fresh local env with `APP_PARENT_DOMAIN` unset/irrelevant, single host
(`localhost` or configured `APP_URL`). Register a new org, log out, log back in — never redirected
to a different host, dashboard shows correct org data both times.

---

### P2: Schema and dead code cleanup — remove slug and its plumbing

**User Story**: As a maintainer, I want `organizations.slug`, `OrganizationSlugService`,
`SubdomainTenantFinder`, and `SubdomainUrlBuilder` fully removed, so that there's no dead
subdomain-routing code left to confuse future contributors.

**Why P2**: Correctness of P1 doesn't strictly require deleting the column same-day, but leaving it
contradicts the project's own precedent (Packages/Cash Register refactors both did destructive
cleanup in the same pass) and the user explicitly chose full removal over keeping-but-unused.

**Acceptance Criteria** (revised mid-Execute — see AD-008 — `organizations.slug` and
`OrganizationSlugService` are kept, not dropped; only `SubdomainTenantFinder`/`SubdomainUrlBuilder`
and the dead config are removed):

1. WHEN grepping the codebase for `SubdomainTenantFinder`, `SubdomainUrlBuilder`, `subdomain_url`,
   or `APP_PARENT_DOMAIN` THEN zero non-historical hits SHALL remain (excluding `CHANGELOG.md` and
   this spec's own references). `OrganizationSlugService` and `->slug` on `Organization` are
   explicitly EXCLUDED from this check — they remain in active use by the super-admin console.
2. WHEN `config/multitenancy.php`'s `tenant_finder`/`fallback_finder` keys are confirmed dead
   (nothing reads them at runtime — `TenantMiddleware` hardcodes the finder classes) THEN the
   config file SHALL be removed entirely rather than edited to look consistent with dead keys.
3. WHEN `HandleInertiaRequests` shares the `organization` prop THEN it SHALL no longer include
   `slug`/`subdomain_url` keys — only `{ id, name }` (this prop feeds `AppLayout.vue`'s user-menu
   display only; the super-admin console's separate `organization`/`tenant` payloads built by
   `TenantController`/`PlatformMetricsService` keep their own `slug` key untouched).

**Independent Test**: `grep -rn "SubdomainTenantFinder\|SubdomainUrlBuilder\|subdomain_url\|APP_PARENT_DOMAIN" app/ resources/js/ config/ routes/` returns nothing outside historical docs; `composer run test` stays green with no changes to `Organization`'s schema.

---

### P3: Simplify cross-cutting config that only existed for subdomains

**User Story**: As a maintainer, I want `SESSION_DOMAIN` and the CORS wildcard pattern simplified,
so that config doesn't carry logic for a topology that no longer exists.

**Why P3**: Lower risk/urgency than P1/P2 — functionally these configs are harmless if left as-is
(an unset `APP_PARENT_DOMAIN` already makes them no-ops), but leaving them is exactly the kind of
stale config the rest of this refactor is trying to eliminate.

**Acceptance Criteria**:

1. WHEN `config/session.php` is reviewed THEN the `.{APP_PARENT_DOMAIN}`-derived `SESSION_DOMAIN`
   fallback SHALL be removed in favor of the framework default (session cookie scoped to the
   single app host).
2. WHEN `config/cors.php` is reviewed THEN the `https://*.{parent}` wildcard origin pattern SHALL
   be removed.
3. WHEN `config/app.php`'s `parent_domain` key and `.env.example`'s `APP_PARENT_DOMAIN` are
   reviewed THEN both SHALL be removed.

**Independent Test**: `grep -rn APP_PARENT_DOMAIN config/ .env.example` returns nothing.

---

## Edge Cases

- WHEN a user's `current_organization_id` points to a `suspended` org and they have no other
  active/trial org THEN `TenantMiddleware` SHALL continue to 403 exactly as
  `UserCurrentOrganizationFinder` already handles today (no behavior change here — this path is
  unchanged, only the subdomain-first branch is removed).
- WHEN a new organization is created (registration, seeders, admin tooling) THEN `slug` SHALL
  continue to be generated via `OrganizationSlugService` exactly as before — this refactor does not
  change slug generation, only its (now removed) use for subdomain-based auth routing.
- WHEN a super-admin accesses `/admin/*` THEN behavior is unchanged (`EnsureSuperAdmin` already
  clears tenant context independent of subdomain — confirmed no dependency).
- WHEN existing tests assert subdomain redirect behavior (`SubdomainRedirectTest`,
  `SubdomainTenantFinderTest`, `SubdomainUrlBuilderTest`, parts of `TenantMiddlewareTest`) THEN
  those tests SHALL be deleted or rewritten to match single-domain behavior, not left red.

---

## Requirement Traceability

| Requirement ID | Story | Phase | Status |
| --- | --- | --- | --- |
| SUBDOM-01 | P1: Single-domain login/registration | Design | Pending |
| SUBDOM-02 | P1: Single-domain login/registration | Design | Pending |
| SUBDOM-03 | P1: TenantMiddleware single-finder resolution | Design | Pending |
| SUBDOM-04 | P1: Unresolvable tenant still 403s | Design | Pending |
| SUBDOM-05 | P2: (Cancelled — slug column/service kept, see AD-008) | Design | Cancelled |
| SUBDOM-06 | P2: Zero dead references remain | Design | Pending |
| SUBDOM-07 | P2: Remove dead config/multitenancy.php | Design | Pending |
| SUBDOM-08 | P2: Inertia prop drops slug/subdomain_url | Design | Pending |
| SUBDOM-09 | P3: Simplify SESSION_DOMAIN | Design | Pending |
| SUBDOM-10 | P3: Simplify CORS wildcard | Design | Pending |
| SUBDOM-11 | P3: Remove APP_PARENT_DOMAIN | Design | Pending |

**Coverage:** 11 total, 11 to be mapped in Design → Tasks.

---

## Success Criteria

- [ ] A user can register, log out, and log back in, always on the same host, and always lands on
      their own organization's data.
- [ ] `grep` for subdomain-tenancy symbols (see P2 Independent Test) returns nothing outside
      historical docs.
- [ ] `composer run test`, `npm run check:imports`, `npm run build` all green.
- [ ] Super-admin Tenant Management console (search, list, detail pages) works unchanged —
      `organizations.slug` was never touched.
