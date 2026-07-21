# Remove Subdomain-Based Tenancy Design

**Spec**: `.specs/features/remove-subdomain-tenancy/spec.md`
**Status**: Draft

---

## Architecture Overview

Today there are **three independent implementations** of "resolve the tenant for the current
user" (`TenantMiddleware`, `HandleInertiaRequests::share()`, `LoginResponse::resolveTenant()`),
plus a fourth path in `RegisterResponse` that only builds a subdomain URL. They've already drifted
apart — `HandleInertiaRequests` filters `status = 'active'` only, while
`UserCurrentOrganizationFinder` and `LoginResponse::resolveTenant()` both filter
`whereIn('status', ['active', 'trial'])`. This refactor collapses all of them onto the single
existing `UserCurrentOrganizationFinder` implementation, deletes the subdomain-only classes, and
removes the cross-host redirect dance that existed solely to survive a subdomain switch.

```mermaid
graph TD
    subgraph Before
        A1[Login] -->|resolveTenant duplicate logic| B1[SubdomainUrlBuilder]
        A2[TenantMiddleware] -->|1st| C1[SubdomainTenantFinder]
        A2 -->|fallback| D1[UserCurrentOrganizationFinder]
        A3[HandleInertiaRequests] -->|3rd duplicate, active-only bug| D1
    end
```

```mermaid
graph TD
    subgraph After
        A1[Login/Register] -->|redirect same host| E[dashboard]
        A2[TenantMiddleware] --> D1[UserCurrentOrganizationFinder]
        A3[HandleInertiaRequests] --> D1
    end
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `UserCurrentOrganizationFinder` | `app/Multitenancy/UserCurrentOrganizationFinder.php` | Becomes the **sole** tenant-resolution implementation. No changes needed to its logic — it already does exactly what `TenantMiddleware`'s fallback and `LoginResponse::resolveTenant()` duplicate. |
| `TenantFinder` interface | `app/Multitenancy/TenantFinder.php` | Kept as-is; still implemented by `UserCurrentOrganizationFinder`. |
| `TenantManager` | `app/Services/TenantManager.php` | Unchanged — `setCurrentTenant`/`getCurrentTenant`/`clearCurrentTenant` API stays identical. |

### Integration Points

| System | Integration Method |
| --- | --- |
| `TenantMiddleware` | Drop the `SubdomainTenantFinder` branch; call `UserCurrentOrganizationFinder` directly (single call, no "try A then B"). |
| `HandleInertiaRequests::share()` | Replace the inline duplicate resolution (lines 41-57) with a call to `app(UserCurrentOrganizationFinder::class)->find($request)` — fixes the `'active'`-only drift as a side effect (now includes `'trial'`, matching every other resolution path). |
| `LoginResponse` | Delete `resolveTenant()` and the `SubdomainUrlBuilder` dependency; redirect straight to `intendedPath()` (already implemented) on the same host. Keep the super-admin `/admin` branch unchanged. |
| `RegisterResponse` | Delete `SubdomainUrlBuilder` dependency; redirect straight to `config('fortify.home')`/intended path on the same host. |
| `HandleInertiaRequests` `organization` prop | Drop `slug`/`subdomain_url` keys; keep `{ id, name }` only (nothing else consumes them post-refactor). |

---

## Components

### `TenantMiddleware` (modified)

- **Purpose**: Resolve the current tenant for every tenant-scoped request; 403 if none.
- **Location**: `app/Http/Middleware/TenantMiddleware.php`
- **Interfaces**: `handle(Request $request, Closure $next)` — unchanged signature.
- **Change**: remove the `SubdomainTenantFinder` instantiation and the
  `belongsToOrganization` re-check that existed only to invalidate a subdomain-resolved tenant the
  user doesn't belong to (moot once subdomain resolution is gone — `UserCurrentOrganizationFinder`
  only ever returns orgs the user actually belongs to, by construction of the `belongsToMany`
  query). Resulting method is a straight 3-liner: resolve via `UserCurrentOrganizationFinder`, 403
  if null, else `TenantManager::setCurrentTenant()`.
- **Reuses**: `UserCurrentOrganizationFinder`, `TenantManager` (both unchanged).

### `HandleInertiaRequests` (modified)

- **Purpose**: Share `auth.organization` (and other props) with every Inertia page.
- **Location**: `app/Http/Middleware/HandleInertiaRequests.php`
- **Change**: replace lines 39-60 (`TenantManager::getCurrentTenant()` + inline re-resolution +
  `SubdomainUrlBuilder::buildFor`) with: keep `TenantManager::getCurrentTenant()` as the first
  check (already set by `TenantMiddleware` for tenant-scoped routes), then fall back to
  `app(UserCurrentOrganizationFinder::class)->find($request)` for routes outside the tenant
  middleware group that are still authenticated (e.g. any web route rendering the Inertia shell
  pre-tenant-resolution). Drop the `$subdomainUrl` variable and the `SubdomainUrlBuilder` import.
  `organization` prop shrinks to `{ id, name }`.
- **Dependencies**: `UserCurrentOrganizationFinder` (new), no longer `SubdomainUrlBuilder`.
- **Reuses**: `UserCurrentOrganizationFinder`.

### `LoginResponse` (simplified)

- **Purpose**: Build the post-login redirect.
- **Location**: `app/Http/Responses/LoginResponse.php`
- **Change**: drop `SubdomainUrlBuilder` constructor dependency and `resolveTenant()` entirely.
  Body becomes: if super-admin → `/admin` (unchanged); else → `intendedPath()` (unchanged method).
  Drop the `409`/`X-Inertia-Location` special-casing — that existed specifically to force a
  full-page navigation across hosts (subdomain switch); with everything on one host, a normal
  Inertia-aware redirect (plain `RedirectResponse`, letting Inertia's XHR-follow behavior work
  as designed) is correct and matches how the rest of the app already redirects after Inertia
  form submissions.
- **Dependencies**: none beyond the request/user (constructor becomes empty or is removed).
- **Reuses**: existing `intendedPath()` private method, unchanged.

### `RegisterResponse` (simplified)

- **Purpose**: Build the post-registration redirect.
- **Location**: `app/Http/Responses/RegisterResponse.php`
- **Change**: drop `SubdomainUrlBuilder` dependency; redirect straight to
  `config('fortify.home', '/dashboard')`. Drop the 409 dance for the same reason as `LoginResponse`.
- **Reuses**: nothing new; trivial.

### Deleted files

| File | Why safe to delete |
| --- | --- |
| `app/Multitenancy/SubdomainTenantFinder.php` | Superseded by `UserCurrentOrganizationFinder` as the sole finder. |
| `app/Multitenancy/SubdomainUrlBuilder.php` | No cross-host redirect needed once there's one host. |
| `app/Multitenancy/OrganizationSlugService.php` | `slug` column is being dropped (P2, user confirmed); this service's only purpose was generating/validating that column. |
| `config/multitenancy.php` | Confirmed dead at runtime — `tenant_finder`/`fallback_finder` keys are never read (`TenantMiddleware` hardcodes classes directly); `reserved_subdomains` key has no reader either once `SubdomainTenantFinder` is gone. |
| `tests/Unit/Multitenancy/SubdomainTenantFinderTest.php` | Tests deleted code. |
| `tests/Unit/Multitenancy/SubdomainUrlBuilderTest.php` | Tests deleted code. |
| `tests/Unit/Multitenancy/OrganizationSlugServiceTest.php` | Tests deleted code. |
| `tests/Feature/SubdomainRedirectTest.php` | Tests deleted redirect behavior. |

### Modified tests

| File | Change |
| --- | --- |
| `tests/Feature/TenantMiddlewareTest.php` | Remove subdomain-resolution test cases; keep/extend the `UserCurrentOrganizationFinder`-path and 403-when-unresolved cases. |
| Any Fortify login/register feature test asserting `X-Inertia-Location`/subdomain host | Update to assert a same-host redirect instead. |

---

## Data Models

### `Organization` (column removed)

```
organizations
  id
  name
  status
  plan
  provider_customer_id
  billing_document
  timestamps
  deleted_at
- slug   -- REMOVED (destructive migration)
```

**Migration**: new file `database/migrations/YYYY_MM_DD_HHMMSS_remove_slug_from_organizations_table.php`
with `Schema::table('organizations', fn ($t) => $t->dropColumn('slug'))` in `up()`. No `down()`
data restoration needed (matches the destructive-migration precedent from the Packages/Cash
Register refactors — irreversible by design, not a concern since `slug` has no other consumer).

**Model change**: `app/Models/Organization.php` — remove `'slug'` from `$fillable`, remove
`setSlugAttribute()` mutator, remove the `OrganizationSlugService` import/dependency.

**Factory**: `database/factories/OrganizationFactory.php` — remove the fake `slug` line.

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
| --- | --- | --- |
| Authenticated user with no active/trial org at all (e.g. all orgs suspended) | `TenantMiddleware` finds nothing via `UserCurrentOrganizationFinder`, aborts 403 | Same as today — unchanged behavior, just one less code path to get there. |
| Guest hits a tenant-scoped route | `UserCurrentOrganizationFinder::find()` returns null immediately (`$request->user()` null check) → 403 | Unchanged. |
| Existing rows with non-null `slug` at migration time | Column simply dropped, no read-back needed | No user-facing impact — nothing reads `slug` post-refactor. |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
| --- | --- | --- |
| Fix the `'active'`-only bug in `HandleInertiaRequests` while touching this code | Yes, align it to `whereIn(['active','trial'])` via reusing `UserCurrentOrganizationFinder` | It's the same line being touched anyway (replacing the duplicate logic); leaving the drift would just relocate the same inconsistency instead of removing it — same judgment call as AD-007 (fix a live bug found while touching the exact section). |
| Drop the 409/`X-Inertia-Location` full-page-navigation trick in `LoginResponse`/`RegisterResponse` | Remove it | It existed purely to defeat Inertia's XHR-follow behavior when the redirect target was a *different host* (subdomain) whose session cookie wasn't valid yet from the XHR's perspective. With a single host, the session cookie is already valid for the redirect target — the trick has no remaining purpose and would just be dead complexity. |
| `TenantMiddleware`'s `belongsToOrganization` re-check | Remove it | It only guarded against `SubdomainTenantFinder` resolving an org the authenticated user isn't a member of (e.g. visiting someone else's subdomain while logged in as a different tenant's user). `UserCurrentOrganizationFinder` can't produce that situation — it only ever queries `$user->organizations()`. |
| `config/multitenancy.php` | Delete entirely, don't edit to remove dead keys | Confirmed nothing reads `tenant_finder`/`fallback_finder` at runtime already (dead since the classes are hardcoded in `TenantMiddleware`); leaving a config file whose keys are read by nothing is worse than not having the file. |
| Migration order | New migration file, never edit history | Same precedent as every prior destructive schema change in this project (Packages removal, Cash Register removal). |

---

## Tips reminder (for Tasks phase)

- Order matters: schema/model change (drop `slug`) should land **after** all code stops reading
  `organization.slug`, so `php artisan migrate:fresh --seed` never breaks a still-live code path
  mid-refactor. Suggested task order: (1) collapse tenant resolution to
  `UserCurrentOrganizationFinder` everywhere + simplify Login/RegisterResponse → (2) remove
  Inertia prop keys + `AppLayout.vue` footer block → (3) delete
  `SubdomainTenantFinder`/`SubdomainUrlBuilder`/`config/multitenancy.php` + their tests → (4) drop
  `slug` column + `OrganizationSlugService` + factory/model references + `CreateNewUser.php` → (5)
  simplify `SESSION_DOMAIN`/CORS/`APP_PARENT_DOMAIN` config → (6) full test suite green.
