# Remove Subdomain-Based Tenancy Tasks

**Design**: `.specs/features/remove-subdomain-tenancy/design.md`
**Status**: Draft

**Test Coverage Matrix** (no `.specs/codebase/TESTING.md` exists yet — derived directly from
`CLAUDE.md` + existing test suite conventions, all PHPUnit/Feature-Unit split, no JS test runner
in this repo):

| Code layer | Required test type | Quick gate | Full gate |
| --- | --- | --- | --- |
| Middleware / Http Responses (PHP) | feature | `php artisan test --filter=<Class>` | `composer run test` |
| Multitenancy services (PHP) | unit | `php artisan test --filter=<Class>` | `composer run test` |
| Model / migration (PHP) | feature (via existing Feature tests touching the model) | `php artisan test --filter=<Class>` | `composer run test` |
| Vue component (no JS test runner) | build-only | `npm run check:imports` | `npm run check:imports && npm run build` |
| Config-only / docs-only | none | — | `composer run test` (regression safety net) |

**Parallelism assessment:** PHPUnit feature tests in this repo run against SQLite in-memory per
test (no shared external DB), so feature tests touching *disjoint files* are parallel-safe. Tasks
in the same phase below only overlap when one's `Depends on` requires the other's output — those
are marked sequential.

---

## Execution Plan

### Phase 1: Collapse tenant resolution (Parallel OK)

```
T1 [P] ─┐
T2 [P] ─┼──→ (Phase 2)
T3 [P] ─┘
```

### Phase 2: Frontend + dead-code deletion (Sequential)

```
T1,T2,T3 → T4 → T5
```

### Phase 3: Schema cleanup (Sequential)

```
T5 → T6
```

### Phase 4: Cross-cutting config + wrap-up (Sequential)

```
T6 → T7 → T8 → T9
```

---

## Task Breakdown

### T1: Collapse `TenantMiddleware` to `UserCurrentOrganizationFinder` only [P]

**What**: Remove the `SubdomainTenantFinder` branch and the `belongsToOrganization` re-check from
`TenantMiddleware::handle()`; resolve the tenant solely via `UserCurrentOrganizationFinder`. Rewrite
`tests/Feature/TenantMiddlewareTest.php`: delete `test_subdomain_sets_tenant_when_user_belongs_to_resolved_org`,
`test_subdomain_falls_back_to_user_org_when_user_does_not_belong`, and
`test_tais_scenario_accessing_neezor_subdomain_resolves_to_her_org` (all three assert
host-dependent behavior that no longer exists); keep `test_no_subdomain_falls_back_to_user_organization_finder`,
`test_aborts_403_when_no_tenant_can_be_resolved`, `test_aborts_403_when_user_is_unauthenticated_and_no_subdomain`
(rename to drop "no_subdomain"/"_and_no_subdomain" phrasing since it's no longer a meaningful
qualifier — e.g. `test_falls_back_to_user_organization_finder`, `test_aborts_403_when_unauthenticated`).
Add one new case: a user with `current_organization_id` set to an org they belong to resolves to
that org regardless of request host (replaces the coverage lost from the deleted subdomain tests).

**Where**: `app/Http/Middleware/TenantMiddleware.php`, `tests/Feature/TenantMiddlewareTest.php`
**Depends on**: None
**Reuses**: `UserCurrentOrganizationFinder` (unchanged), `TenantManager` (unchanged)
**Requirement**: SUBDOM-03, SUBDOM-04

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] `TenantMiddleware::handle()` no longer references `SubdomainTenantFinder`
- [ ] `TenantMiddleware::handle()` no longer contains a `belongsToOrganization` re-check
- [ ] `tests/Feature/TenantMiddlewareTest.php` has exactly 4 test methods, none referencing a
      subdomain host in its scenario name or setup
- [ ] Gate check passes: `php artisan test --filter=TenantMiddlewareTest`
- [ ] Test count: 4 tests pass (down from 6 — 3 removed, 1 added; no silent deletion beyond the
      documented subdomain-scenario removals)

**Tests**: feature
**Gate**: quick

**Commit**: `refactor(tenancy): resolve tenant via current_organization_id only in TenantMiddleware`

---

### T2: Collapse `HandleInertiaRequests` tenant resolution + drop subdomain props [P]

**What**: Replace the inline duplicate tenant-resolution block (checking `TenantManager::getCurrentTenant()`
then re-querying `Organization` with `status = 'active'` only) with a call to
`app(UserCurrentOrganizationFinder::class)->find($request)` as the fallback when
`TenantManager::getCurrentTenant()` is null. This also fixes the `'active'`-only drift (now
includes `'trial'`, matching every other resolution path — see design.md Tech Decisions). Remove
the `SubdomainUrlBuilder` import/usage and the `$subdomainUrl` variable. Shrink the shared
`auth.organization` prop to `{ id, name }` (drop `slug`, `subdomain_url`).

**Where**: `app/Http/Middleware/HandleInertiaRequests.php`
**Depends on**: None
**Reuses**: `UserCurrentOrganizationFinder`
**Requirement**: SUBDOM-06, SUBDOM-08

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] `HandleInertiaRequests::share()` no longer imports or calls `SubdomainUrlBuilder`
- [ ] Fallback resolution path uses `UserCurrentOrganizationFinder` (includes `'trial'` orgs)
- [ ] `auth.organization` prop array contains only `id` and `name` keys
- [ ] Gate check passes: `php artisan test --filter=HandleInertiaRequestsReconsentTest`
- [ ] Test count: existing count for that file passes unchanged (this file doesn't assert on
      `slug`/`subdomain_url`, confirmed via grep — no test updates needed here)

**Tests**: feature
**Gate**: quick

**Commit**: `refactor(tenancy): resolve fallback org via UserCurrentOrganizationFinder in HandleInertiaRequests`

---

### T3: Simplify `LoginResponse`/`RegisterResponse`, drop cross-host redirect dance [P]

**What**: In `LoginResponse`, delete `resolveTenant()` and the `SubdomainUrlBuilder` constructor
dependency; keep the super-admin `/admin` branch; for everyone else, redirect straight to
`intendedPath()` using a plain `RedirectResponse` (drop the `409`/`X-Inertia-Location` special
case — it existed only to force a full-page reload across a subdomain switch that no longer
happens). In `RegisterResponse`, delete the `SubdomainUrlBuilder` dependency and redirect straight
to `config('fortify.home', '/dashboard')`, same drop of the 409 dance. Rewrite
`tests/Feature/SubdomainRedirectTest.php` → rename to `tests/Feature/AuthRedirectTest.php`,
asserting a same-host, normal redirect (not `X-Inertia-Location`) after login and after
registration, plus the existing super-admin-redirects-to-/admin case.

**Where**: `app/Http/Responses/LoginResponse.php`, `app/Http/Responses/RegisterResponse.php`,
`tests/Feature/SubdomainRedirectTest.php` (renamed to `tests/Feature/AuthRedirectTest.php`)
**Depends on**: None
**Reuses**: existing `intendedPath()` private method in `LoginResponse` (unchanged)
**Requirement**: SUBDOM-01, SUBDOM-02

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] `LoginResponse`/`RegisterResponse` no longer import `SubdomainUrlBuilder`
- [ ] Neither class returns a `409`/`X-Inertia-Location` response anymore
- [ ] `tests/Feature/SubdomainRedirectTest.php` no longer exists;
      `tests/Feature/AuthRedirectTest.php` exists and covers: login redirects same-host,
      register redirects same-host, super-admin redirects to `/admin`
- [ ] Gate check passes: `php artisan test --filter=AuthRedirectTest`
- [ ] Test count: at least 3 tests pass (1 per bullet above; no silent deletion of the
      super-admin-redirect coverage that already existed)

**Tests**: feature
**Gate**: quick

**Commit**: `refactor(auth): drop subdomain-switch redirect logic from Login/RegisterResponse`

---

### T4: Remove subdomain footer + stale typing from `AppLayout.vue`

**What**: Delete the "Seu endereço" copy-to-clipboard footer block that renders
`organization.subdomain_url`, and update the local TypeScript prop/type definitions for
`organization` to drop `slug`/`subdomain_url` (now matches the `{ id, name }` shape shared by
`HandleInertiaRequests` after T2).

**Where**: `resources/js/Layouts/AppLayout.vue`
**Depends on**: T2
**Reuses**: n/a
**Requirement**: SUBDOM-08

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] No reference to `subdomain_url`/`subdomainUrl`/`organization.slug` remains in
      `AppLayout.vue`
- [ ] Component still renders the org name in the user-menu block (unaffected, untouched code)
- [ ] Gate check passes: `npm run check:imports && npm run build`

**Tests**: build-only
**Gate**: build

**Commit**: `refactor(ui): remove subdomain footer from AppLayout`

---

### T5: Delete `SubdomainTenantFinder`, `SubdomainUrlBuilder`, `config/multitenancy.php` + their tests

**What**: Delete `app/Multitenancy/SubdomainTenantFinder.php`, `app/Multitenancy/SubdomainUrlBuilder.php`,
`config/multitenancy.php`, `tests/Unit/Multitenancy/SubdomainTenantFinderTest.php`,
`tests/Unit/Multitenancy/SubdomainUrlBuilderTest.php`. Confirm via grep that no remaining file
references these three classes or `config('multitenancy.*')`.

**Where**: deletions listed above
**Depends on**: T1, T2, T3 (all consumers must already be updated so nothing 500s on a missing
class)
**Reuses**: n/a
**Requirement**: SUBDOM-05 (partial — finder/builder half), SUBDOM-06, SUBDOM-07

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] All 5 files listed above no longer exist
- [ ] `grep -rn "SubdomainTenantFinder\|SubdomainUrlBuilder\|config('multitenancy" app/ resources/js/ config/ routes/` returns nothing
- [ ] Gate check passes: `composer run test`
- [ ] Test count: full suite passes, count equal to (previous total − 6 [`SubdomainTenantFinderTest`]
      − 6 [`SubdomainUrlBuilderTest`]) — no other suite regressions

**Tests**: feature
**Gate**: full

**Commit**: `refactor(tenancy): delete SubdomainTenantFinder, SubdomainUrlBuilder, config/multitenancy.php`

---

### T6: Drop `organizations.slug` column + `OrganizationSlugService` + registration cleanup

**What**: New destructive migration dropping `organizations.slug`. Remove `'slug'` from
`Organization::$fillable`, remove `setSlugAttribute()` mutator and the `OrganizationSlugService`
import from `app/Models/Organization.php`. Delete `app/Multitenancy/OrganizationSlugService.php`
and `tests/Unit/Multitenancy/OrganizationSlugServiceTest.php`. In
`app/Actions/Fortify/CreateNewUser.php`, remove the `OrganizationSlugService $slugService`
constructor dependency and the `'slug' => $this->slugService->generateUnique(...)` line from the
`Organization::create()` call. Remove the fake `slug` line from
`database/factories/OrganizationFactory.php`. In `tests/Feature/RegistrationTest.php`, delete
`test_registration_generates_unique_slug_when_name_collides` and remove the
`$this->assertEquals('salao-da-esquina', $org->slug);` assertion line from whichever test contains
it (keep the rest of that test method — it very likely asserts other organization fields too).

**Where**: new migration file in `database/migrations/`, `app/Models/Organization.php`,
`app/Actions/Fortify/CreateNewUser.php`, `database/factories/OrganizationFactory.php`,
`tests/Feature/RegistrationTest.php`
**Depends on**: T5 (config/multitenancy.php, the only other referencer of
`OrganizationSlugService::RESERVED_SLUGS`, must already be gone)
**Reuses**: n/a — this is the destructive-migration precedent from the Packages/Cash Register
refactors (new migration file, never edit history)
**Requirement**: SUBDOM-05, SUBDOM-06

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] New migration exists, `up()` drops `slug` from `organizations`, runs cleanly via
      `php artisan migrate:fresh`
- [ ] `Organization` model has no `slug` in `$fillable` and no `setSlugAttribute()` method
- [ ] `app/Multitenancy/OrganizationSlugService.php` and its test no longer exist
- [ ] `CreateNewUser::create()` no longer references `slug` or `OrganizationSlugService`
- [ ] `database/factories/OrganizationFactory.php` has no `slug` line
- [ ] `tests/Feature/RegistrationTest.php` has 15 test methods (down from 16 —
      `test_registration_generates_unique_slug_when_name_collides` removed) and no method
      references `->slug`
- [ ] Gate check passes: `composer run test`
- [ ] Test count: full suite passes; `RegistrationTest` contributes 15 (down from 16, exactly the
      one documented removal)

**Tests**: feature
**Gate**: full

**Commit**: `refactor(organizations): drop slug column and OrganizationSlugService`

---

### T7: Simplify `SESSION_DOMAIN`, CORS wildcard, and remove `APP_PARENT_DOMAIN`

**What**: In `config/session.php`, change `'domain'` to just `env('SESSION_DOMAIN')` (drop the
`.{APP_PARENT_DOMAIN}` fallback branch). In `config/cors.php`, remove the `$parentDomain`/
`$allowedOriginsPatterns` block entirely and pass `'allowed_origins_patterns' => []` (or drop the
key if Laravel defaults it) — update the file's top comment block to stop describing
subdomain-wildcard CORS. In `config/app.php`, remove the `'parent_domain' => env('APP_PARENT_DOMAIN')`
key. In `.env.example`, remove the `APP_PARENT_DOMAIN=` line.

**Where**: `config/session.php`, `config/cors.php`, `config/app.php`, `.env.example`
**Depends on**: T6
**Reuses**: n/a
**Requirement**: SUBDOM-09, SUBDOM-10, SUBDOM-11

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] `grep -rn "APP_PARENT_DOMAIN" config/ .env.example` returns nothing
- [ ] `config/cors.php` no longer builds a `https://*.` wildcard pattern
- [ ] `config/session.php`'s `domain` key has no subdomain-derivation logic
- [ ] Gate check passes: `composer run test`
- [ ] Test count: full suite passes with no regressions (no test asserted on these config values
      after T5 removed `SubdomainUrlBuilderTest`/`SubdomainRedirectTest`, confirmed via grep in
      Phase 1 research)

**Tests**: none
**Gate**: full

**Commit**: `chore(config): remove APP_PARENT_DOMAIN and subdomain-derived cookie/CORS config`

---

### T8: Update docs (`CLAUDE.md`, `AGENTS.md`) to drop subdomain-tenancy description

**What**: In `CLAUDE.md`'s Multi-tenancy section, update the "Resolution chain" bullet to describe
tenant resolution as purely `current_organization_id`-based via `UserCurrentOrganizationFinder`
(remove `SubdomainTenantFinder`/`SubdomainUrlBuilder` mentions). Update `AGENTS.md`'s equivalent
description. Add a new entry to `docs/technical/CHANGELOG.md` describing this refactor (version
bump per existing changelog convention — check the latest entry's version number pattern before
choosing the new one).

**Where**: `CLAUDE.md`, `AGENTS.md`, `docs/technical/CHANGELOG.md`
**Depends on**: T7
**Reuses**: n/a
**Requirement**: n/a (documentation, not user-facing behavior)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] `CLAUDE.md` and `AGENTS.md` no longer mention `SubdomainTenantFinder`/`SubdomainUrlBuilder`
      as part of the current resolution chain
- [ ] `docs/technical/CHANGELOG.md` has a new entry describing the removal
- [ ] `docs/technical/CHANGELOG.md`'s pre-existing entries describing the old subdomain
      architecture are left untouched (historical record, per spec's Out of Scope)

**Tests**: none
**Gate**: none (docs-only; no code changed)

**Commit**: `docs: update multi-tenancy resolution chain description`

---

### T9: Full-suite verification + roadmap/state update

**What**: Run the complete verification gate one final time end-to-end. Update
`.specs/project/ROADMAP.md` to add this feature as shipped, and `.specs/project/STATE.md` with a
new `AD-00X` decision entry summarizing the refactor (same pattern as prior `AD-004`/`AD-006`/`AD-007`
entries), including the `HandleInertiaRequests` `'active'`-only bug fix found along the way.

**Where**: `.specs/project/ROADMAP.md`, `.specs/project/STATE.md`
**Depends on**: T8
**Reuses**: n/a
**Requirement**: all SUBDOM-* (final verification)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] `composer run test` passes 100%
- [ ] `npm run check:imports` passes
- [ ] `npm run build` passes
- [ ] `grep -rn "slug\b" app/Models/Organization.php` returns nothing
- [ ] `grep -rln "Subdomain" app/ resources/js/ config/ | grep -v CHANGELOG` returns nothing
- [ ] `.specs/project/ROADMAP.md` has a new shipped entry
- [ ] `.specs/project/STATE.md` has a new `AD-00X` entry

**Tests**: feature (full regression)
**Gate**: full

**Commit**: `docs(roadmap): mark remove-subdomain-tenancy as shipped` (docs-only commit; all code
already committed in T1–T8)

---

## Parallel Execution Map

```
Phase 1 (Parallel):
  ├── T1 [P] — TenantMiddleware
  ├── T2 [P] — HandleInertiaRequests
  └── T3 [P] — Login/RegisterResponse

Phase 2 (Sequential):
  T1,T2,T3 complete, then:
    T4 — AppLayout.vue cleanup (needs T2's prop shape)
    T4 done, then:
    T5 — delete Subdomain* classes + config (needs T1,T2,T3 to have stopped using them)

Phase 3 (Sequential):
  T5 complete, then:
    T6 — drop slug column + OrganizationSlugService

Phase 4 (Sequential):
  T6 complete, then:
    T7 — simplify session/cors/app config
    T7 done, then:
    T8 — docs
    T8 done, then:
    T9 — final verification + state update
```

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T1: TenantMiddleware collapse | 1 file + 1 test file | ✅ Granular |
| T2: HandleInertiaRequests collapse | 1 file | ✅ Granular |
| T3: Login/RegisterResponse simplify | 2 closely-related files (same trivial change) + 1 test file | ✅ Granular (cohesive pair, same change shape) |
| T4: AppLayout.vue cleanup | 1 file | ✅ Granular |
| T5: Delete Subdomain* + config | 5 file deletions, same concern | ✅ Granular (cohesive deletion set) |
| T6: Drop slug column | 1 migration + 4 files, same concern (slug removal) | ✅ Granular (cohesive schema-removal set) |
| T7: Simplify session/cors/app config | 4 config files, same concern | ✅ Granular (cohesive config cleanup) |
| T8: Docs update | 3 doc files | ✅ Granular (docs-only, no code) |
| T9: Final verification | 2 doc files + gate run | ✅ Granular (wrap-up, no code) |

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| --- | --- | --- | --- |
| T1 | None | None (Phase 1 parallel) | ✅ Match |
| T2 | None | None (Phase 1 parallel) | ✅ Match |
| T3 | None | None (Phase 1 parallel) | ✅ Match |
| T4 | T2 | T1,T2,T3 → T4 | ✅ Match (T4 only truly needs T2, but T1/T3 land in the same phase boundary — no conflict since T4 doesn't touch their files) |
| T5 | T1, T2, T3 | T4 → T5 | ✅ Match |
| T6 | T5 | T5 → T6 | ✅ Match |
| T7 | T6 | T6 → T7 | ✅ Match |
| T8 | T7 | T7 → T8 | ✅ Match |
| T9 | T8 | T8 → T9 | ✅ Match |

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires | Task Says | Status |
| --- | --- | --- | --- | --- |
| T1: TenantMiddleware | Middleware (PHP) | feature | feature | ✅ OK |
| T2: HandleInertiaRequests | Middleware (PHP) | feature | feature | ✅ OK |
| T3: Login/RegisterResponse | Http Responses (PHP) | feature | feature | ✅ OK |
| T4: AppLayout.vue | Vue component | build-only | build-only | ✅ OK |
| T5: Delete Subdomain* + config | Multitenancy services (PHP), deletion | unit → covered by full-suite regression since files are deleted, not modified | feature (full gate) | ✅ OK (deletion tasks verified by absence-of-breakage across the whole suite, not a unit test of a deleted class) |
| T6: Drop slug column | Model + migration (PHP) | feature | feature | ✅ OK |
| T7: Config simplification | Config-only | none | none | ✅ OK |
| T8: Docs | Docs-only | none | none | ✅ OK |
| T9: Final verification | Docs + full regression | feature (full gate) | feature | ✅ OK |

All checks pass — no restructuring needed before presenting.

---

## Tools Question

Before execution, confirm which tools to use per task:

- **Available MCPs**: none configured in this project beyond the built-in Bash/Read/Edit/Write toolset.
- **Available Skills**: `tlc-spec-driven` (this workflow) is the only relevant one; no
  framework-specific skill (e.g. a Laravel/Vue-specific skill) is installed.

Default plan: implement T1–T3 via parallel sub-agents (Task tool), T4–T9 sequentially via
sub-agents, each restricted to its task's files, gate command, and this tasks.md entry — no other
MCPs or skills needed. Confirm before I start Execute.
