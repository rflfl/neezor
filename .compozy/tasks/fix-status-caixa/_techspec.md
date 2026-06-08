# TechSpec: Cash Register Status Consistency Fix

## Executive Summary

The fix introduces a single, deterministic definition of "the current cash register" that the backend enforces and the front-end mirrors. The primary technical decision is to centralize the open/closed/stale discriminator in a new `app/Services/CashRegisterStatus.php` service class and have every controller that previously ran an ad-hoc `where('status', 'open')->first()` delegate to it. The discriminator's return shape — a discriminated union of `open | stale | closed` — is exposed via the `GET /api/cash-registers/open` endpoint (additive change), via a new `cash_register_state` field on every 422 response from a write that requires an open register, and via a new `useCashRegisterStatus` composable that broadcasts the state across every open page in the same tab.

The primary trade-off: the implementation trades a small amount of new code (one service, one composable, one banner component, one Inertia shared-prop extension) for a much stronger guarantee that the UI status indicator and the backend's write-time validation can never disagree without the user being told. The alternative (a database-level invariant or a real-time channel) is either overkill for the current product stage or explicitly out of scope per the PRD.

The implementation respects the existing multi-tenant architecture (the `BelongsToOrganization` global scope continues to scope every query), the existing audit baseline (the `closing_note` field is reused for the force-close reason; no new column), and the existing front-end conventions (no new npm dependency, no Pinia, no real-time channel).

## System Architecture

### Component Overview

**Backend (Laravel 13)**

- **`App\Services\CashRegisterStatus`** (new) — the single source of truth for the current open register. Returns a discriminated union (`open | stale | closed`). Consumed by every controller in the cash register domain.
- **`App\Http\Controllers\Api\CashRegisterController`** (modified) — `open()` delegates to `CashRegisterStatus::current()`. Adds a new `close-stale` route handler. `update()` and `store()` gain consistency checks.
- **`App\Http\Controllers\Api\DailyServiceEntryController`** (modified) — `store()` and `update()` replace their ad-hoc `where('status', 'open')->first()` with `CashRegisterStatus::current()`. The 422 response gains the `cash_register_state` field.
- **`App\Http\Controllers\Api\CashTransactionController`** (modified) — same change as above.
- **`App\Http\Controllers\Api\ServicePackagePurchaseController`** (modified) — same change as above.
- **`App\Http\Controllers\Api\DashboardController`** (modified) — uses `CashRegisterStatus::current()` to drive the dashboard widget.
- **`App\Policies\CashRegisterPolicy`** (modified) — adds a `closeStale(User $user, CashRegister $cashRegister)` method that gates the new admin action to `admin` role.
- **`App\Http\Middleware\HandleInertiaRequests`** (modified) — extends the shared `auth.user` payload with `role` and `organization_id`.
- **`App\Models\CashRegister`** (modified) — adds `STATE_OPEN` and `STATE_CLOSED` constants. No new column.

**Frontend (Vue 3 + Inertia)**

- **`resources/js/composables/useCashRegisterStatus.ts`** (new) — a module-level `ref` + composable. Exposes the state, a `refresh()` call, an `applyOpenChange()` broadcaster, and a `recordFailure()` for 422 responses.
- **`resources/js/types/cash-register.ts`** (new) — shared TypeScript types for `CashRegister`, `CashRegisterState`, and the discriminated union.
- **`resources/js/Components/CashRegisterStatusBanner.vue`** (new) — the non-stale banner. Reads from `useCashRegisterStatus()`. Three visible states (`open | closed | stale`). Includes the admin "close stale" action and the error-reason variant.
- **`resources/js/Pages/CashRegister.vue`**, **`resources/js/Pages/DailyEntries.vue`**, **`resources/js/Pages/CashTransactions.vue`** (modified) — replace their local `cashRegister` ref with the composable, call `applyOpenChange()` after successful open/close, call `recordFailure()` after 422, and mount the new banner. Disable the "create" action button when state is not `open`.
- **`resources/js/Pages/DailyServiceEntryPackageSuggestionTest.php`** (no change) — tests continue to use the existing patterns; the helpers are backward compatible.

### Data Flow

The data flow for a successful open:

1. User clicks "Abrir Caixa" in `CashRegister.vue` → `api.post('/cash-registers', { opening_amount })`.
2. `CashRegisterController::store()` validates, creates the row, and returns 201 with the new `CashRegister`.
3. `CashRegister.vue` calls `useCashRegisterStatus().applyOpenChange({ state: 'open', register: response.data })`.
4. Other pages that have the banner mounted re-render the next reactive tick. No network call.

The data flow for a blocked write (the canonical bug scenario):

1. User submits a paid service entry from `DailyEntries.vue` with `payment_status: 'paid'`.
2. `DailyServiceEntryController::store()` calls `CashRegisterStatus::current()`. Returns `{ state: 'closed' }`.
3. Controller returns 422 with `{ message, errors: { cash_register: [...] }, cash_register_state: { state: 'closed' } }`.
4. `DailyEntries.vue`'s `try/catch` block reads `e.response.data.cash_register_state` and calls `useCashRegisterStatus().recordFailure({ state: 'closed' })`.
5. The banner re-renders with the "closed" state. The "Novo Lançamento" button becomes disabled. The form stays open with the values the user already entered.

The data flow for a stale open recovery:

1. User opens a session with no open register today. `useCashRegisterStatus().refresh()` calls `GET /api/cash-registers/open`, which returns `{ state: 'stale', register: {...} }` (the previous day's open register).
2. The banner renders the "stale" state. The "close stale" button is visible only to admins (read from `usePage().props.auth.user.role`).
3. Admin clicks "Fechar Caixa", enters a reason, confirms. `api.put('/cash-registers/{id}/close-stale', { reason })`.
4. `CashRegisterController::closeStale()` validates the admin role via the policy, writes the reason to `closing_note`, sets `closed_by`, `status = 'closed'`, and returns 200.
5. Page calls `applyOpenChange({ state: 'closed' })`. The banner updates.

## Implementation Design

### Core Interfaces

The new service class is the central contract. The TypeScript discriminated union mirrors it.

```php
// app/Services/CashRegisterStatus.php
namespace App\Services;

use App\Models\CashRegister;
use App\Services\TenantManager;
use Carbon\Carbon;

class CashRegisterStatus
{
    public const STATE_OPEN = 'open';
    public const STATE_CLOSED = 'closed';
    public const STATE_STALE = 'stale';

    public const BUSINESS_DAY_BOUNDARY_HOUR = 3;

    public static function current(): array
    {
        $tenant = TenantManager::getCurrentTenant();
        if (!$tenant) {
            return ['state' => self::STATE_CLOSED];
        }

        $today = self::currentBusinessDay();

        $current = CashRegister::where('status', self::STATE_OPEN)
            ->whereDate('open_date', $today)
            ->orderByDesc('open_date')
            ->orderByDesc('id')
            ->first();

        if ($current) {
            return ['state' => self::STATE_OPEN, 'register' => $current];
        }

        $stale = CashRegister::where('status', self::STATE_OPEN)
            ->whereDate('open_date', '<', $today)
            ->orderByDesc('open_date')
            ->orderByDesc('id')
            ->first();

        if ($stale) {
            return ['state' => self::STATE_STALE, 'register' => $stale];
        }

        return ['state' => self::STATE_CLOSED];
    }

    public static function currentBusinessDay(): string
    {
        $now = Carbon::now();
        $boundary = $now->copy()->setTime(self::BUSINESS_DAY_BOUNDARY_HOUR, 0);
        return $now->lt($boundary) ? $boundary->subDay()->toDateString() : $boundary->toDateString();
    }
}
```

The 422 response from a write is augmented with a `cash_register_state` field whose value is the same shape as `current()` returns.

The front-end composable:

```ts
// resources/js/composables/useCashRegisterStatus.ts
import { ref, readonly, type Ref } from 'vue';
import { useApi } from './useApi';
import type { CashRegisterState } from '@/types/cash-register';

const state: Ref<CashRegisterState> = ref({ state: 'closed' });
let initialized = false;

export function useCashRegisterStatus() {
  return { state: readonly(state) };
}

export async function refresh(): Promise<void> {
  const api = useApi();
  state.value = await api.get<CashRegisterState>('/cash-registers/open');
  initialized = true;
}

export function applyOpenChange(newState: CashRegisterState): void {
  state.value = newState;
  initialized = true;
}

export function recordFailure(failedState: CashRegisterState): void {
  state.value = failedState;
  initialized = true;
}

export function isInitialized(): boolean {
  return initialized;
}
```

### Data Models

The data model does not change. The `cash_registers` table keeps the same columns. The new `force_close_reason` audit field is **rejected** (per the user's technical-clarification answer); the existing `closing_note` TEXT column is reused for both normal close notes and admin force-close reasons. The new `App\Services\CashRegisterStatus` reads from the same table.

The discriminated union on the API surface:

```
type CashRegister = { id: number; open_date: string; open_time: string; ... }

type CashRegisterState =
  | { state: 'open';   register: CashRegister }
  | { state: 'stale';  register: CashRegister }
  | { state: 'closed' }
```

The `auth.user` shape on Inertia is extended from:
```
{ id, name, email, needs_reconsent, reconsent_deadline }
```
to:
```
{ id, name, email, role: 'admin' | 'attendant', organization_id: number,
  needs_reconsent, reconsent_deadline }
```

The 422 response shape is extended from:
```
{ message, errors: { ... } }
```
to (only on the four affected controllers, and only on the cash-register-related failure path):
```
{ message, errors: { cash_register: string[] }, cash_register_state: CashRegisterState }
```

### API Endpoints

**Modified endpoints (additive shape change):**

- `GET /api/cash-registers/open` — response becomes `CashRegisterState` (discriminated union). The legacy `register` field is preserved inside the `open`/`stale` variants. Old consumers that read `response.id` directly still work for the `open` case.

- `POST /api/cash-registers` — request and response unchanged. The Vue page's success path additionally calls `applyOpenChange({ state: 'open', register: response })`.

- `PUT /api/cash-registers/{cashRegister}` — same as above for close.

- `POST /api/daily-service-entries` — 422 responses gain `cash_register_state`. Other status codes unchanged.
- `PUT /api/daily-service-entries/{dailyServiceEntry}` — same.
- `POST /api/cash-transactions` — same.
- `PUT /api/cash-transactions/{cashTransaction}` — same.
- `POST /api/service-package-purchases` — same.

**New endpoint:**

- `PUT /api/cash-registers/{cashRegister}/close-stale` — admin-only. Request: `{ reason: string (min 5 chars) }`. Response: 200 with the closed `CashRegister`, or 403 if the actor is not an admin, or 422 if the register is not stale. Writes the reason to `closing_note`, sets `status = 'closed'`, sets `closed_by = $user->id`, sets `counted_amount = expected_amount`, sets `difference_amount = 0`, and fires the `CashRegisterClosed` event.

**Routes file (`routes/api.php`):**

- The new `close-stale` route is added inside the existing `Route::apiResource('cash-registers', CashRegisterController::class);` block as a `Route::put` placed **before** the apiResource to avoid the `{cashRegister}` param swallowing it.

## Integration Points

This change does not introduce any new external integrations. The only boundary that changes is the front-end ↔ back-end JSON contract (additive only) and the Inertia shared `auth.user` payload (additive only).

- **Email notifications**: the existing `CashRegisterClosed` event continues to fire on the new `close-stale` endpoint. The `SendCashRegisterClosedSummary` listener continues to send the existing summary email to all admins in the organization. No new event listeners.
- **Multi-tenant scoping**: every query through `CashRegisterStatus::current()` flows through the `BelongsToOrganization` global scope, so cross-tenant leakage is structurally impossible. The new endpoint inherits the `auth + TenantMiddleware` group from `routes/api.php:25`.
- **Reverb / real-time**: not introduced. The PRD explicitly defers this.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|-----------|-------------|---------------------|-----------------|
| `app/Services/CashRegisterStatus.php` | new | Single source of truth. Low risk: pure function of DB state. | Unit tests for the three branches and the business-day boundary. |
| `app/Http/Controllers/Api/CashRegisterController.php` | modified | `open()` and `update()` delegate to the new service. `close-stale` route added. Low risk: existing tests cover the open/close paths. | Update `CashRegisterApiTest`. Add `test_close_stale_endpoint_*` cases. |
| `app/Http/Controllers/Api/DailyServiceEntryController.php` | modified | 422 response gains `cash_register_state`. Low risk: additive field. | Add `test_paid_entry_blocked_returns_cash_register_state` case. |
| `app/Http/Controllers/Api/CashTransactionController.php` | modified | Same as above. | Add corresponding test. |
| `app/Http/Controllers/Api/ServicePackagePurchaseController.php` | modified | Same as above. | Add corresponding test. |
| `app/Http/Controllers/Api/DashboardController.php` | modified | Uses the new service. Low risk. | Update existing dashboard test if it asserts on the widget payload. |
| `app/Policies/CashRegisterPolicy.php` | modified | New `closeStale` method. Low risk. | Add unit test. |
| `app/Http/Middleware/HandleInertiaRequests.php` | modified | Shared `auth.user` gains `role` and `organization_id`. Low risk: additive. | None. |
| `app/Models/CashRegister.php` | modified | New `STATE_*` constants. Low risk. | Replace `'open'`/`'closed'` string literals across the codebase with the constants. |
| `resources/js/composables/useCashRegisterStatus.ts` | new | In-memory cross-page status store. Low risk. | Add Vitest unit test (or document why not — see Testing Approach). |
| `resources/js/Components/CashRegisterStatusBanner.vue` | new | Three-state banner with admin action. Medium risk: UX must match the PRD exactly. | Manual QA + Playwright/Dusk test. |
| `resources/js/types/cash-register.ts` | new | TypeScript types. Low risk. | None. |
| `resources/js/Pages/CashRegister.vue` | modified | Replace local `cashRegister` with composable. Mount banner. Disable "Fechar" button. Low risk. | Manual QA. |
| `resources/js/Pages/DailyEntries.vue` | modified | Same. Disable "Novo Lançamento" when not open. | Manual QA. |
| `resources/js/Pages/CashTransactions.vue` | modified | Same. | Manual QA. |
| `resources/js/Pages/CashTransactions.vue`, `CashRegister.vue` admin action wiring | modified | New `closeStale()` call. Low risk. | Manual QA. |
| `database/seeders/DatabaseSeeder.php` | modified | The seeder currently creates 30%-of-the-time 'open' registers on previous days. After the fix, this is a real data state, not a bug. The seeder is updated so the seed data has exactly one open register for today. | Verify in dev. |
| `tests/Feature/Api/CashRegisterApiTest.php` | modified | Several existing tests assume the legacy `open()` response shape (a `CashRegister` or `null`). They are updated to assert on the discriminated union. | Update assertions. |
| `tests/Feature/Api/CashTransactionTest.php`, `DailyServiceEntryPackageSuggestionTest.php` | modified | 422 assertions gain `cash_register_state`. | Update assertions. |
| Existing data with multiple open registers | data | If production has multiple stale opens, the data-cleanup banner surfaces them. No automatic action. | Document the rollout in CHANGELOG; ops runs the banner before opening normal flow. |

## Testing Approach

### Unit Tests

- **`tests/Unit/Services/CashRegisterStatusTest.php`** (new) — covers the three branches (`open`, `stale`, `closed`), the business-day boundary (before 03:00, after 03:00, exactly at 03:00), and the multi-tenant scope (tenant A's stale does not show as tenant B's current).
- **`tests/Unit/Policies/CashRegisterPolicyTest.php`** (new, or extend existing) — `closeStale` returns true for `admin`, false for `attendant`, false for users in a different organization.
- **Front-end**: a Vitest suite is out of scope for this fix; the existing manual QA + integration test coverage is sufficient. The composable is a thin wrapper over `useApi` and the Inertia props. A future enhancement can add Vitest.

### Integration Tests

- **`tests/Feature/Api/CashRegisterApiTest.php`** — update existing tests to assert on the new discriminated union. Add:
  - `test_open_endpoint_returns_state_closed_when_no_open_register`
  - `test_open_endpoint_returns_state_stale_when_previous_day_register_open`
  - `test_open_endpoint_returns_state_open_for_today`
  - `test_close_stale_endpoint_succeeds_for_admin`
  - `test_close_stale_endpoint_returns_403_for_attendant`
  - `test_close_stale_endpoint_writes_reason_to_closing_note`
  - `test_update_endpoint_422_includes_cash_register_state_when_register_is_closed`
- **`tests/Feature/Api/DailyServiceEntryPackageSuggestionTest.php`** — add:
  - `test_paid_entry_422_includes_cash_register_state_closed`
  - `test_paid_entry_422_includes_cash_register_state_stale_with_register_data`
- **`tests/Feature/Api/CashTransactionTest.php`** — add corresponding 422-with-state tests for the three failure paths (store, update, destroy).
- **`tests/Feature/Api/ServicePackagePurchaseTest.php`** (new or extend) — add the 422-with-state test for the package purchase endpoint.

The test suite must continue to pass 100% after the changes (currently 353 passing, 1006 assertions). The "no regressions" baseline is enforced in CI.

### Test Data

- The `CashRegisterFactory` gains two named states: `openToday()` and `openYesterday()` to make tests more readable. The default `definition()` continues to randomize so that all existing tests still pass.
- The `DatabaseSeeder` is updated so that the seed data has exactly one open register (today's) and all historical registers are closed. The seeder's `i === 0 ? 'open' : (rand(0, 10) > 2 ? 'closed' : 'open')` line is replaced with a deterministic state assignment. This both fixes a latent data quality issue and makes the demo experience align with the new product behavior.

## Development Sequencing

### Build Order

1. **Step 1 — `App\Services\CashRegisterStatus` (no dependencies)**
   - Create the service class with the three-branch logic and the business-day helper.
   - Add `App\Models\CashRegister::STATE_OPEN` and `STATE_CLOSED` constants.

2. **Step 2 — Unit test for `CashRegisterStatus` (depends on Step 1)**
   - Add `tests/Unit/Services/CashRegisterStatusTest.php` with the three-branch and boundary cases.

3. **Step 3 — `CashRegisterController::open()` + `update()` delegate to the service (depends on Step 1)**
   - Replace the ad-hoc `where('status', 'open')->first()` calls.
   - Update the response shape to the discriminated union.

4. **Step 4 — Update `CashRegisterApiTest` assertions for the new shape (depends on Step 3)**
   - Update existing tests. Confirm all 173 lines still pass.

5. **Step 5 — Update `DailyServiceEntryController`, `CashTransactionController`, `ServicePackagePurchaseController` to use the service + add `cash_register_state` to 422 (depends on Step 1)**
   - All three controllers change in lockstep. Run their test suites after each.

6. **Step 6 — Add `CashRegisterPolicy::closeStale` (depends on Step 1)**
   - New policy method. Add unit test for the role check.

7. **Step 7 — Add `PUT /api/cash-registers/{id}/close-stale` endpoint (depends on Step 6)**
   - New route, controller method. Add integration tests for the admin/attendant/422 cases.

8. **Step 8 — Extend `HandleInertiaRequests` shared `auth.user` (no dependencies on backend; can be done in parallel)**
   - Add `role` and `organization_id`. Update the TypeScript `usePage` type declaration.

9. **Step 9 — `resources/js/types/cash-register.ts` (no dependencies)**
   - Add the discriminated union types and the `CashRegister` type.

10. **Step 10 — `resources/js/composables/useCashRegisterStatus.ts` (depends on Step 8 and Step 9)**
    - Implement the composable, `refresh`, `applyOpenChange`, `recordFailure`.

11. **Step 11 — `resources/js/Components/CashRegisterStatusBanner.vue` (depends on Step 10)**
    - The three-state banner with the admin action and the error-reason variant.

12. **Step 12 — Wire the banner into the three Vue pages and disable "create" actions (depends on Step 11)**
    - `CashRegister.vue`, `DailyEntries.vue`, `CashTransactions.vue` consume the composable, mount the banner, and disable buttons on non-`open` states.

13. **Step 13 — Add the data-cleanup banner for existing stale opens (depends on Step 11)**
    - A one-time banner driven by a new `GET /api/cash-registers/stale` endpoint. The endpoint is admin-only and returns the list of stale opens. The banner appears on the first admin login of the day and is dismissed when no stale opens remain.

14. **Step 14 — Update `DatabaseSeeder` for deterministic seed data (depends on Step 3)**
    - Replace the random `'open'` with `STATE_OPEN` for `i === 0` only. All other historical registers are `STATE_CLOSED`.

### Technical Dependencies

- **PHPUnit**: already installed. No new dependency.
- **Frontend tooling**: no new dependency. The composable uses `vue` (already in `package.json`) and the existing `useApi`.
- **Database**: no migration. The existing `cash_registers` schema is sufficient. The seeder change is not a migration; it affects new seeds only.
- **Reverb**: not required. The PRD explicitly defers real-time.
- **Pinia**: not required. The composable is sufficient.
- **Inertia version**: must be `^2.0` (already in `package.json` per AGENTS.md). No upgrade needed.
- **PHP version**: must be `^8.2` (already required by Laravel 13). No upgrade needed.

## Monitoring and Observability

- **Structured log line on every `close-stale` call**: `Log::info('cash_register.force_close', ['register_id' => $id, 'actor_id' => $user->id, 'reason' => $reason, 'open_date' => $register->open_date, 'expected_amount' => $register->expected_amount])`. The line is in the `security` log channel (already used by the security-hardening baseline).
- **Structured log line on every 422 caused by a cash register mismatch**: the controllers log the discriminator (`open | closed | stale`) and the offending register id, if any. The line is `cash_register.write_blocked`.
- **Metric on the rate of "stale" detection per organization per day**: a new `stale_registers` gauge is updated by a daily scheduled command (`App\Console\Commands\DetectStaleRegisters`). The command is added in Phase 3; the MVP only logs the event.
- **Alert when the rate of `cash_register.write_blocked` events per organization exceeds 10 per hour**: an OpsGenie/PagerDuty alert. Out of scope for the MVP; the log line is sufficient.
- **Manual smoke test in staging**: an admin manually opens and closes a register, then deliberately leaves it open, then opens the next-day version. The banner appears. The admin clicks "close stale", enters a reason, and confirms. The register is closed.

## Technical Considerations

### Key Decisions

- **Decision**: New `App\Services\CashRegisterStatus` is the single source of truth for the current open register.
  - **Rationale**: The PRD's central invariant ("every UI surface and every write operation must respect it") is easier to enforce with one named function than with a convention. The six independent queries are replaced with one call site per consumer.
  - **Trade-offs**: New file. New code-review convention. Static method (not DI), which is harder to mock.
  - **Alternatives rejected**: Query scopes on the model (weaker choke point). Method on the `BelongsToOrganization` trait (couples domain logic into a generic trait).

- **Decision**: Reuse the existing `closing_note` TEXT column for the admin force-close reason.
  - **Rationale**: The PRD's audit requirement is "every status transition records who, when, why". The existing columns (`closed_by`, `closed_at` via `updated_at`, and `closing_note`) already carry the first two. Adding `closing_note` to the same row is the lowest-cost way to add the third.
  - **Trade-offs**: The `closing_note` field's semantics broaden. Future reports that filter on `closing_note IS NOT NULL` cannot distinguish a normal close with notes from an admin force close. Mitigation: the audit log line and the `closed_by` field are sufficient for ops to reconstruct the event.
  - **Alternatives rejected**: New `force_close_reason` column (more columns for the same data). Separate audit table (new model, new policy, new endpoint, more boilerplate).

- **Decision**: 422 response gains a `cash_register_state` top-level field.
  - **Rationale**: The PRD requires the UI to show the offending register on write failure. The header cannot carry structured data. 409 would break existing client tests. The 422 envelope is the right place.
  - **Trade-offs**: Diverges from a "standard" 422 envelope. Future generic error-handler middleware would need to know about the field, or strip it.
  - **Alternatives rejected**: 409 with `reason` code (breaks existing client tests). Custom header (no structured data).

- **Decision**: In-memory composable for cross-page status refresh, no Pinia.
  - **Rationale**: The MVP needs one in-tab shared value. The composable pattern matches the existing `useApi` style. Zero new dependencies.
  - **Trade-offs**: New convention. Per-tab scope. Future multi-org-in-one-tab would break.
  - **Alternatives rejected**: Pinia (new dep, new mental model, overkill). Inertia event bus (fragile, "every consumer must remember to subscribe" pattern). Window events (no type safety, no state storage).

- **Decision**: Extend the Inertia shared `auth.user` with `role` and `organization_id`.
  - **Rationale**: The banner needs to know the actor's role to decide whether to render the "close stale" button. The Inertia shared payload is the standard channel for "data every page needs".
  - **Trade-offs**: Adds two fields to the shared payload. Sensitive data (role, org id) is now in every page response. Mitigation: these are not secret; they are already inferred from the session.
  - **Alternatives rejected**: Dedicated `/api/me/permissions` endpoint (extra round-trip per page load). Re-derive on the cash register endpoint (awkward).

### Known Risks

- **A future controller author bypasses the helper**: the status invariant breaks silently. Mitigation: a regression test in `CashRegisterApiTest` calls every public endpoint of the cash register domain and asserts the response shape matches the helper's output. The test fails on a new divergent query.
- **The 03:00 business-day boundary is wrong for some salons**: a register opened at 22:00 is "stale" at 02:00. Mitigation: the boundary is hard-coded in Phase 1 with a comment pointing to Phase 3. Phase 3 makes the boundary configurable per organization.
- **A page author forgets to call `applyOpenChange()` after a successful open/close**: the status indicator on other pages goes stale. Mitigation: a regression test asserts that after a POST to `/api/cash-registers`, the composable's ref reflects the new state.
- **Production data has multiple stale opens**: the data-cleanup banner surfaces them, but the admin must act. Mitigation: the banner persists on every cash-related page until all stale opens are reconciled; the migration runbook in the CHANGELOG documents the manual cleanup steps for ops.
- **A 422 response in a non-cash-register path accidentally gains a `cash_register_state` field**: the UI may try to parse it. Mitigation: the `cash_register_state` field is added only in the four cash-register-related failure paths. A test asserts its presence only on those paths.

## Architecture Decision Records

- [ADR-001: Single Source of Truth for Cash Register Status](adrs/adr-001.md) — Adopt a product-level definition of "the current open cash register" (status = open, current business day, current organization) and surface stale opens to admins; show the backend's actual state on every write failure.
- [ADR-002: CashRegisterStatus Service as the Single Source of Truth](adrs/adr-002.md) — Replace six independent ad-hoc queries with a single `App\Services\CashRegisterStatus::current()` service that returns a discriminated union; the only legitimate way to ask "what is the current open register?".
- [ADR-003: 422 with cash_register_state Envelope for Write-Failure Responses](adrs/adr-003.md) — Augment the existing 422 response from the four affected write paths with a top-level `cash_register_state` field whose value is the same discriminated union that `GET /api/cash-registers/open` returns, so the UI can render a non-modal banner with the offending register's data.
- [ADR-004: In-Memory Composable for Cross-Page Cash Register Status Refresh](adrs/adr-004.md) — Add a new `resources/js/composables/useCashRegisterStatus.ts` that exposes a module-level `ref` + `refresh`, `applyOpenChange`, and `recordFailure`; zero new npm dependencies, no Pinia, no real-time channel.
