# TechSpec-001: Standardize CRUD Form Submissions

## Executive Summary

This TechSpec details the migration of 11 business CRUD Vue pages from Inertia's `useForm` to inline `reactive()` form state plus the existing `useApi` composable for HTTP calls. The migration fixes a runtime error in 5 pages (Customers, Services, Packages, MyData, ConsentRequired) and standardizes the remaining 6 pages on a single, consistent pattern.

**Implementation strategy:** Per-page mechanical refactor with zero new abstractions. Each page declares its own `reactive({...})` form state, `ref({})` for errors, and `ref(false)` for loading. No new composable, no new component, no new dependency. Patterns are duplicated across pages by design (see ADR-002).

**Primary technical trade-off:** Rejecting abstraction in favor of local explicitness. The reset-with-defaults, error mapping, and inline error block patterns are duplicated across all 11 pages. This is deliberate: the duplication cost (~15 lines per page) is lower than the abstraction cost (new mental model, new file, reduced per-page readability).

## System Architecture

### Component Overview

The migration is a **purely client-side refactor** of 11 Vue SFC files under `resources/js/Pages/`. No backend, no API, no database changes. No new files are added; no existing files outside the 11 target pages are modified.

```
resources/js/Pages/
├── Customers.vue          ← Wave 1 (buggy)
├── Services.vue           ← Wave 1 (buggy)
├── Packages.vue           ← Wave 1 (buggy, 2 forms)
├── MyData.vue             ← Wave 1 (buggy, uses form.processing)
├── ConsentRequired.vue    ← Wave 1 (uses router.post, not form.post)
├── Professionals.vue      ← Wave 2 (hybrid — useForm for state, useApi for HTTP)
├── Appointments.vue       ← Wave 2 (hybrid)
├── CashTransactions.vue   ← Wave 2 (hybrid)
├── CashRegister.vue       ← Wave 2 (hybrid, per-field errors)
├── DailyEntries.vue       ← Wave 2 (hybrid)
└── Reports.vue            ← Wave 2 (hybrid, expenseForm only)
```

**Components reused without modification:**
- `resources/js/composables/useApi.ts` — the existing Axios-based composable; the single HTTP layer
- `resources/js/Layouts/AppLayout.vue` — wrapping layout; unchanged
- `resources/js/composables/useMask.ts` — phone masking helper; unchanged
- Backend controllers and routes (`routes/api.php`) — unchanged

## Implementation Design

### Core Interfaces

The existing `useApi` composable is the only HTTP interface used. Its contract is preserved:

```ts
// resources/js/composables/useApi.ts (unchanged)
export function useApi(): {
  loading: Ref<boolean>;
  error: Ref<any>;
  get: <T = any>(url: string) => Promise<T>;
  post: <T = any>(url: string, data?: any) => Promise<T>;
  put: <T = any>(url: string, data?: any) => Promise<T>;
  patch: <T = any>(url: string, data?: any) => Promise<T>;
  delete: <T = any>(url: string) => Promise<T>;
};
```

URLs passed to `useApi` methods **must not include the `/api` prefix** — Axios requests hit the relative path and Laravel routes them through the `Route::middleware(...)->group(...)` block in `routes/api.php:25` which is mounted at `/api`.

**Per-page interface (declarative, no runtime contract):**

```ts
// Each of the 11 pages declares the following shape internally
const initialState = {
  // ... page-specific fields
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);
```

The pattern shown above is repeated verbatim across all 11 pages. There is no shared interface or type definition for `FormState`, `FormErrors`, or `FormLoading` — each page is self-contained.

### Data Models

**No data model changes.** All 11 pages operate on existing Eloquent models and API DTOs. The migration does not alter request or response shapes.

The relevant Laravel `ValidationException` response shape is the only data contract that the frontend consumes:

```ts
// HTTP 422 response body
{
  message: string;
  errors: Record<string, string[]>;   // field name → array of error messages
}
```

This is consumed by setting `errors.value = e.response.data.errors` in the `catch` block.

### API Endpoints

No new API endpoints. The 11 pages call the following existing endpoints (defined in `routes/api.php`):

| Page | Endpoints used (CRUD operations only) |
|------|----------------------------------------|
| Customers | `GET /api/customers`, `POST /api/customers`, `PUT /api/customers/{id}`, `DELETE /api/customers/{id}` |
| Services | `GET /api/services`, `GET /api/services/categories`, `POST /api/services`, `PUT /api/services/{id}`, `DELETE /api/services/{id}` |
| Packages | `GET /api/service-package-templates`, `POST /api/service-package-templates`, `PUT /api/service-package-templates/{id}`, `DELETE /api/service-package-templates/{id}`, `GET /api/service-package-purchases`, `POST /api/service-package-purchases` |
| MyData | `GET /api/my-data`, `PUT /api/my-data` |
| ConsentRequired | `POST /api/consent/reconsent` |
| Professionals | `GET /api/professionals`, `POST /api/professionals`, `PUT /api/professionals/{id}`, `DELETE /api/professionals/{id}` |
| Appointments | `GET /api/appointments`, `GET /api/customers`, `GET /api/professionals`, `GET /api/services`, `POST /api/appointments`, `PUT /api/appointments/{id}`, `PATCH /api/appointments/{id}`, `DELETE /api/appointments/{id}`, `POST /api/customers/{id}/use-package` |
| CashTransactions | `GET /api/cash-registers/open`, `GET /api/cash-transactions`, `POST /api/cash-transactions`, `PUT /api/cash-transactions/{id}`, `DELETE /api/cash-transactions/{id}` |
| CashRegister | `GET /api/cash-registers/open`, `GET /api/cash-registers/{id}`, `GET /api/cash-transactions`, `POST /api/cash-registers`, `PUT /api/cash-registers/{id}` |
| DailyEntries | `GET /api/daily-service-entries`, `GET /api/customers`, `GET /api/professionals`, `GET /api/services`, `GET /api/cash-registers/open`, `POST /api/daily-service-entries`, `PUT /api/daily-service-entries/{id}`, `DELETE /api/daily-service-entries/{id}`, `POST /api/customers/{id}/use-package` |
| Reports | `GET /api/reports`, `GET /api/monthly-expenses`, `POST /api/monthly-expenses`, `PUT /api/monthly-expenses/{id}`, `DELETE /api/monthly-expenses/{id}` |

The bug in 5 pages (Wave 1) is that the request was sent with `X-Inertia: true` header, causing the server to return the Inertia error instead of the JSON response. After migration, all calls go through `useApi` (plain Axios), which does not send that header.

## Integration Points

**No new integrations.** The migration affects only the 11 target Vue pages. The existing integrations remain unchanged:

- Laravel Sanctum (cookie-based auth) — handled by `window.axios` with `withCredentials: true` and CSRF token from `<meta name="csrf-token">` (configured in `resources/js/bootstrap.js`)
- TenantMiddleware — unchanged; runs server-side on every API request
- MyData.vue additionally fetches `/api/my-data/export?...` via raw `fetch` — this code path is NOT modified by the migration (only the `useForm`-based update path)

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|-----------|-------------|---------------------|-----------------|
| `Customers.vue` | modified | Replace `useForm` with `reactive` + `useApi`. Medium risk: working code with HTTP calls. | Refactor; smoke test CRUD |
| `Services.vue` | modified | Replace `useForm` with `reactive` + `useApi`. Medium risk. | Refactor; smoke test CRUD |
| `Packages.vue` | modified | Two forms (`templateForm`, `sellForm`). High risk due to 2 forms and `package_suggestion` modal interplay. | Refactor both forms; smoke test full flow |
| `MyData.vue` | modified | Replace `useForm` with `reactive` + `useApi`; replace `form.processing` with `loading`. Replace raw `fetch` calls: NO (out of scope). Medium risk. | Refactor; smoke test update; ensure `loading` is bound to submit button |
| `ConsentRequired.vue` | modified | Replace `router.post` with `api.post`; keep local `isSubmitting`/`showSuccess`/`showError` refs. Low risk: page is mostly already correct. | Refactor; smoke test re-consent flow |
| `Professionals.vue` | modified | Drop `useForm`, use `reactive`. Low risk: HTTP already correct. | Refactor; smoke test CRUD |
| `Appointments.vue` | modified | Drop `useForm`, use `reactive`. Preserve `package_suggestion` handling on save. Low risk: HTTP already correct. | Refactor; smoke test CRUD + package suggestion |
| `CashTransactions.vue` | modified | Drop `useForm`, use `reactive`. Low risk. | Refactor; smoke test CRUD for all 4 transaction types |
| `CashRegister.vue` | modified | Drop `useForm`, use `reactive`. Preserve per-field error rendering. Low risk. | Refactor; smoke test open/close flows |
| `DailyEntries.vue` | modified | Drop `useForm`, use `reactive`. Preserve `package_suggestion` handling on save. Low risk. | Refactor; smoke test CRUD + package suggestion |
| `Reports.vue` | modified | Drop `useForm` for `expenseForm`, use `reactive`. Low risk: HTTP already correct. | Refactor; smoke test expense CRUD |
| `resources/js/composables/useApi.ts` | unchanged | Provides HTTP layer. No modifications. | None |
| `resources/js/composables/useApi.js` | unchanged | Dead code (TypeScript version is the one imported). Not deleted per ADR. | None |
| `routes/api.php` | unchanged | API routes. No modifications. | None |
| Backend controllers | unchanged | All controllers. No modifications. | None |
| `resources/js/bootstrap.js` | unchanged | Axios configuration. No modifications. | None |

## Testing Approach

### Unit Tests

**Strategy:** No new unit tests. The existing 97 PHPUnit tests cover the backend API contract; the frontend is not unit-tested in this project. The refactor is purely client-side and preserves the API request/response shape.

**Mock requirements:** None — the frontend does not have unit tests.

**Critical scenarios and edge cases** (verified manually):

For each refactored page:
1. **Happy path create** — fill the form with valid data, submit, verify modal closes and list refreshes
2. **Happy path update** — open edit modal, change a field, submit, verify list shows updated value
3. **Validation error (422)** — submit with invalid data (e.g. empty required field), verify the inline error block appears with the field-specific message
4. **Network error / 5xx** — simulate by stopping the server, submit, verify `console.error` is called and the modal does not close
5. **Delete confirmation** — click delete, confirm `confirm()` dialog, verify the item is removed from the list
6. **Cancel** — open modal, click Cancel, verify modal closes and form is reset to defaults
7. **Multi-form pages** (Packages, DailyEntries, Appointments) — verify both forms work independently and the package suggestion flow still triggers correctly

### Integration Tests

**Components to test together:** The existing 97 PHPUnit Feature tests in `tests/Feature/Api/` cover all backend API endpoints. Running these tests against the refactored frontend verifies the API contract is unchanged. The test command is:

```bash
composer run test
```

or equivalently:

```bash
php artisan test
```

**Test data requirements:** SQLite in-memory database; the existing `TestCase::setUp()` creates a default organization and a default user.

**Environment dependencies:** None new. The dev environment uses SQLite; tests are run with `RefreshDatabase`.

## Development Sequencing

### Build Order

The migration is delivered in two waves, each with its own test cycle:

1. **Wave 1 — Bug fix wave (5 pages)** — no dependencies on prior steps, but must complete before Wave 2 to fix the user-blocking bug early.
   1.1. `Customers.vue` — no dependencies
   1.2. `Services.vue` — no dependencies
   1.3. `Packages.vue` — no dependencies (largest file in this wave, two forms)
   1.4. `MyData.vue` — no dependencies (also uses `form.processing`)
   1.5. `ConsentRequired.vue` — no dependencies (different pattern: `router.post`)
   1.6. **Verify Wave 1:** `composer run test` → 97/97 passing; manual smoke test of all 5 pages

2. **Wave 2 — Standardization wave (6 pages)** — depends on Wave 1 (the pattern is established and proven).
   2.1. `Professionals.vue` — no dependencies (reference for the pattern)
   2.2. `Appointments.vue` — depends on step 2.1 (follows the same template)
   2.3. `CashTransactions.vue` — depends on step 2.1
   2.4. `CashRegister.vue` — depends on step 2.1 (preserves per-field errors)
   2.5. `DailyEntries.vue` — depends on step 2.2 (similar `package_suggestion` flow)
   2.6. `Reports.vue` — depends on step 2.1
   2.7. **Verify Wave 2:** `composer run test` → 97/97 passing; manual smoke test of all 6 pages

3. **Final verification** — depends on both waves.
   3.1. `grep -r "useForm" resources/js/Pages/` should return no matches in the 11 target pages
   3.2. `grep -r "from '@inertiajs/vue3'" resources/js/Pages/` should return no matches for the 5 pages that only used `useForm` (Customers, Services, Packages, MyData, Professionals, Appointments, CashTransactions, CashRegister, DailyEntries, Reports); `Customers.vue` and `ConsentRequired.vue` may still import `router` and `usePage`
   3.3. Manual end-to-end smoke test of all 11 pages

### Technical Dependencies

**Blocking dependencies that must be resolved before implementation:**

- **Node.js / Vite build environment** — required to verify the refactored pages compile. Mitigation: run `npm run build` after each page is refactored.
- **Laravel test environment** — required to run the existing 97 tests. Mitigation: `composer run test` is already part of the workflow.
- **Reference page** — `Professionals.vue` is the de facto reference for the post-Wave 1 pattern. It must be the first page refactored in Wave 2 to set the pattern for the rest.

## Monitoring and Observability

**Operational visibility:**

- **Browser console** — watch for `console.error` messages from `useApi` calls. The migration does not introduce new error patterns; existing log lines remain. If a refactored page fails silently in production, the `console.error` is the first signal.
- **Sentry (if configured)** — no new error types are introduced. The original bug ("All Inertia requests must receive a valid Inertia response") would have appeared in Sentry as a `TypeError` or similar. Post-migration, this error class disappears.
- **Manual QA checklist** — for each refactored page, run through the 7 manual smoke test scenarios listed in the Testing Approach section.

**Log events:** No new structured logs. The `console.error` calls follow the existing pattern in the codebase.

**Alerting thresholds:** None new. The migration does not introduce new failure modes that warrant alerting.

## Technical Considerations

### Key Decisions

**Decision 1: Zero new abstractions.**
- **Rationale:** The refactor is mechanical and bounded (11 pages, no new functionality). Introducing a composable adds maintenance cost without immediate benefit.
- **Trade-offs:** Duplicated patterns across 11 pages. Reduced ability to change the reset/error pattern globally.
- **Alternatives rejected:** `useReactiveForm` composable; `FormErrors.vue` shared component; `useApi.submit()` wrapper method.
- **Documented in:** [ADR-002](adrs/adr-002.md)

**Decision 2: Inline error feedback, no global notification system.**
- **Rationale:** Matches the existing dominant pattern (6 of 11 pages already render `form.errors` inline). The PRD explicitly excludes a notification system.
- **Trade-offs:** Network errors remain silent. Users see no success notification. UX is unchanged from the existing pre-refactor state for the 6 correct pages.
- **Alternatives rejected:** `sweetalert2` toast library; hand-rolled `useNotify` composable; `window.alert` for non-validation errors.
- **Documented in:** [ADR-003](adrs/adr-003.md)

**Decision 3: Two-wave delivery, single PR cycle.**
- **Rationale:** Wave 1 fixes the user-blocking bug early. Wave 2 standardizes the working pages. Both waves ship in the same delivery cycle but are reviewed and tested independently.
- **Trade-offs:** Larger PR is harder to review. But the changes are mechanical and the pattern is established in Wave 1.
- **Alternatives rejected:** Page-by-page (slower); single-commit for all 11 (risky, hard to review).

**Decision 4: Local `loading` ref per page, not `useApi.loading`.**
- **Rationale:** `useApi.loading` is a single boolean per `useApi()` instance, but a page may run multiple operations concurrently (e.g. fetch list + save). A per-operation local `loading` ref is correct and explicit.
- **Trade-offs:** More `loading.value = true/false` boilerplate per page.
- **Alternatives rejected:** Reusing `useApi.loading` (race conditions); `withLoading(fn)` helper (new abstraction).

### Known Risks

- **Risk 1: Regression in 6 working pages.**
  - **Likelihood:** Medium.
  - **Mitigation:** Existing 97-test suite covers the API contract. Manual smoke test of all 11 pages before close. Code review against the `Professionals.vue` reference page.
  - **Areas requiring further research:** None — the pattern is well-established.

- **Risk 2: Multi-form pages (`Packages.vue`) and special flows (package suggestion) are easy to break.**
  - **Likelihood:** Medium.
  - **Mitigation:** Manual smoke test of the full package-suggestion flow (create appointment/daily entry → package suggestion modal → confirm/decline → list refresh). The `response.package_suggestion` handling must be preserved verbatim.

- **Risk 3: Inertia `form.processing` replacement in `MyData.vue` could regress button state.**
  - **Likelihood:** Low.
  - **Mitigation:** The submit button binding changes from `:disabled="form.processing"` to `:disabled="loading"`. Manual test of disabled state during submission.

- **Risk 4: `form.setError` replacement must map correctly to `errors.value`.**
  - **Likelihood:** Low.
  - **Mitigation:** `form.setError(e.response.data.errors)` is replaced by `errors.value = e.response?.data?.errors || {}`. The shape is identical. Manual test of 422 errors with each form.

- **Risk 5: `form.data()` replacement must pass a plain object to `useApi`.**
  - **Likelihood:** Low.
  - **Mitigation:** `form.data()` returns a plain object snapshot; `reactive` proxies can be spread (`{...form}`) to produce a plain object. The `useApi.post/put` calls accept a plain object via Axios, which serializes to JSON.

- **Risk 6: TypeScript narrowing of `e: any` in catch blocks may surface errors.**
  - **Likelihood:** Low.
  - **Mitigation:** The existing `useApi` is in TypeScript but the pages use `e: any` (matches the existing pattern in `Professionals.vue`, `Appointments.vue`, etc.). No change in typing approach.

- **Risk 7: `useApi.js` (dead code) may be accidentally picked up by Vite.**
  - **Likelihood:** Low.
  - **Mitigation:** Vite resolves `useApi` (no extension) to `useApi.ts` (alphabetical / TS-priority). The `.js` file is not imported anywhere. Smoke test of `npm run build` confirms no import errors.

## Architecture Decision Records

- [ADR-001: Form Submission Pattern Standardization](adrs/adr-001.md) — Adopt `reactive()` + `useApi` as the single form submission pattern across all 11 business CRUD pages
- [ADR-002: Form State Pattern — Inline `reactive()` Without Abstraction](adrs/adr-002.md) — Reject new composables/components; use inline `reactive` + `errors` + `loading` per page
- [ADR-003: Error Feedback — Inline `errors` Ref Without Notification System](adrs/adr-003.md) — Keep error feedback inline in the form modal; no global toast/notification system
