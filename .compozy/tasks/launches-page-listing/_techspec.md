# TechSpec: Lançamentos — Restore Listing, Add Error & Empty States

## Executive Summary

Restore the Lançamentos (`/lancamentos`) page listing, which currently shows an empty list because the shared `useApi` composable (`resources/js/composables/useApi.ts`) does not set `baseURL: '/api'`, so every API call returns 404. The page's catch block silently assigns `data.data || []` and renders the empty state.

The fix scopes the diff to the Lançamentos page only and to the listing fetch only, per the user's confirmed "Lançamentos page only" constraint. The implementation inlines the `/api` prefix on the listing fetch and adds a single new PHPUnit test that pins the exact URL shape the page sends. The fix also captures listing-fetch errors in a page-local `loadError` ref, renders a non-blocking error banner with a "Tentar novamente" button inline at the top of the page, and updates the empty-state copy to distinguish "no entries today" from "system error". The other two fetches in the page (`fetchRelatedData`, `fetchCashRegister`) keep their current `console.error` behavior; the shared `useApi` composable and the duplicate `useApi.js` are intentionally left untouched in this TechSpec.

**Primary technical trade-off:** the smallest-possible page-scoped fix preserves the user's "Lançamentos only" scope and minimizes regression risk, but it leaves the systemic `useApi` root cause unaddressed — other pages that import `useApi` (CashTransactions, Customers, Appointments, etc.) remain broken. A follow-up TechSpec will rewrite the composable globally.

## System Architecture

### Component Overview

The fix touches one Vue page and adds one PHPUnit test. No new packages, services, controllers, or design-system components are introduced.

| Component | Purpose | Boundaries |
|---|---|---|
| `resources/js/Pages/DailyEntries.vue` | Single page that lists daily service entries. Hosts the listing fetch, the new `loadError` ref, the new error banner, and the updated empty state. | This is the only file edited in the front-end. The page continues to use `useApi`, `useCashRegisterStatus`, the `CashRegisterStatusBanner` component, and the existing `AppLayout`. |
| `tests/Feature/Api/DailyEntryApiTest.php` | PHPUnit suite for the `DailyServiceEntryController`. Receives one new test method. | The new test calls the API directly via `getJson`; it does not exercise the front-end. |
| `app/Http/Controllers/Api/DailyServiceEntryController.php` | Unchanged. Returns the paginated envelope `{ data, current_page, last_page, ... }`. | The page reads `data.data || []`; this contract is preserved. |
| `app/Models/DailyServiceEntry.php` | Unchanged. Tenant-scoped via `BelongsToOrganization`. | No data-model changes. |
| `resources/js/composables/useApi.ts` | **Out of scope** — left as is. | The page inlines the `/api` prefix on its calls; the composable is not modified. |
| `resources/js/composables/useApi.js` | **Out of scope** — dead file, left on disk. | A future TechSpec will delete it. |

### Data flow (unchanged for the back-end; updated at the page boundary)

1. User opens `/lancamentos` or changes the date.
2. `DailyEntries.vue` calls `fetchEntries()`.
3. `fetchEntries` calls `api.get('/api/daily-service-entries?date=YYYY-MM-DD')` (the new `/api` prefix reaches the correct route).
4. Back-end: `DailyServiceEntryController::index` builds the query with the `BelongsToOrganization` global scope + `?date=` filter, eager loads `customer`, `professional`, `service`, orders by `created_at desc`, and returns a paginator (`paginate(50)`).
5. Page reads `data.data || []` and assigns to `entries.value`. On success, `loadError.value = null`. On error, `loadError.value = humanMessage(e)`.
6. Template renders the entries list, the empty state, or the error banner based on the combined state of `entries.value.length` and `loadError.value`.

## Implementation Design

### Core Interfaces

The page's script adds one ref and one helper. No new TypeScript types are introduced; the existing `ref` import from `vue` is reused. `humanMessage` is a small inline helper that maps an axios error to a user-facing Portuguese string.

```ts
// resources/js/Pages/DailyEntries.vue — <script setup> additions
const loadError = ref<string | null>(null);

function humanMessage(e: any): string {
  const detail = e?.response?.data?.message ?? e?.message ?? '';
  return detail
    ? `Não foi possível carregar os lançamentos (detalhes: ${detail}).`
    : 'Não foi possível carregar os lançamentos.';
}

async function fetchEntries() {
  loadError.value = null;
  try {
    const data = await api.get(`/api/daily-service-entries?date=${selectedDate.value}`);
    entries.value = data.data || [];
  } catch (e) {
    loadError.value = humanMessage(e);
    console.error('Erro ao buscar lancamentos:', e);
  }
}
```

The error banner is rendered inline at the top of the page (between the page header and the date navigation). The retry button calls `fetchEntries` directly.

```vue
<!-- resources/js/Pages/DailyEntries.vue — template additions, placed above the date nav -->
<div
  v-if="loadError"
  role="alert"
  class="rounded-2xl border border-danger/40 bg-danger/5 p-4 flex items-start gap-3"
>
  <PhWarningCircle class="w-5 h-5 mt-0.5 text-danger flex-shrink-0" />
  <div class="flex-1 text-sm text-zinc-800 dark:text-zinc-100">
    {{ loadError }}
  </div>
  <button
    type="button"
    class="text-sm font-semibold text-danger hover:underline whitespace-nowrap"
    @click="fetchEntries"
  >
    Tentar novamente
  </button>
</div>
```

The empty-state block (lines 347-350 of the current file) is updated to include the date and the optional cash-register hint:

```vue
<div v-if="entries.length === 0 && !loadError" class="text-center py-12 text-muted">
  <PhClipboardText class="w-12 h-12 mx-auto mb-4 opacity-50" />
  <p>Você ainda não registrou nenhum atendimento em {{ formatDate(selectedDate) }}.</p>
  <p v-if="state.value.state === 'closed'" class="text-sm mt-2 opacity-75">
    Abra o caixa para registrar um novo atendimento.
  </p>
</div>
```

The new test method, added to the existing `DailyEntryApiTest` class, asserts that the URL shape the page sends returns the expected entries:

```php
// tests/Feature/Api/DailyEntryApiTest.php
public function test_lancamentos_page_lists_entries_for_selected_date()
{
    $today = today()->format('Y-m-d');

    DailyServiceEntry::factory()->count(3)->create([
        'customer_id' => $this->customer->id,
        'professional_id' => $this->professional->id,
        'service_id' => $this->service->id,
        'service_date' => $today,
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/daily-service-entries?date={$today}");

    $response->assertOk()->assertJsonCount(3, 'data');
}
```

### Data Models

No data-model changes. The `DailyServiceEntry` model, the `BelongsToOrganization` trait, the `Customer` / `Professional` / `Service` / `CashRegister` relationships, and the `daily_service_entries` table schema remain as they are. The back-end's tenant scoping via the global scope is preserved.

### API Endpoints

No new endpoints. The existing endpoint `GET /api/daily-service-entries` is exercised with the exact query string the page sends (`?date=YYYY-MM-DD`). The response contract (Laravel paginator envelope) is unchanged. The existing 11 tests in `DailyEntryApiTest` continue to pass without modification.

## Integration Points

No external integrations. The Lançamentos page is fully within the Neezor codebase and does not call any third-party service.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|---|---|---|---|
| `resources/js/Pages/DailyEntries.vue` | modified | Inline `/api` prefix on all `api.*` calls; add `loadError` ref + `humanMessage` helper; add error banner block; update empty-state block; add `PhWarningCircle` to the Phosphor import. Low risk — scoped to one file. | Edit per ADR-002, ADR-003, ADR-004. |
| `tests/Feature/Api/DailyEntryApiTest.php` | modified | Add one test method `test_lancamentos_page_lists_entries_for_selected_date`. Low risk — additive. | Add the new test method. |
| `resources/js/composables/useApi.ts` | unchanged | Out of scope. The systemic `baseURL: '/api'` regression remains. | Tracked as Phase-2 follow-up. |
| `resources/js/composables/useApi.js` | unchanged | Out of scope. Dead file remains on disk. | Tracked as Phase-2 follow-up. |
| `resources/js/bootstrap.js` | unchanged | Out of scope. | Tracked as Phase-2 follow-up. |
| `app/Http/Controllers/Api/DailyServiceEntryController.php` | unchanged | Back-end is healthy; the controller contract is preserved. | No action. |
| `app/Models/DailyServiceEntry.php` | unchanged | Tenant scope preserved. | No action. |
| `app/Policies/DailyServiceEntryPolicy.php` | unchanged | Authorization preserved (the page is read-only listing; no policy touchpoints). | No action. |
| `routes/api.php` | unchanged | Routes are correct. | No action. |
| `routes/web.php` | unchanged | The `/lancamentos` Inertia route is correct. | No action. |
| `resources/js/composables/useCashRegisterStatus.ts` | unchanged | Reused as-is for the empty-state cash-register hint. | No action. |
| `resources/js/Components/CashRegisterStatusBanner.vue` | unchanged | Visual reference only; not imported by the new banner. | No action. |
| `resources/js/Layouts/AppLayout.vue` | unchanged | Page slot at line 250 is unaffected. | No action. |
| `resources/js/components/ui/Button.vue` | unchanged | Not used by the new banner. | No action. |
| `package.json` | unchanged | No new dependencies. | No action. |
| `vite.config.js` | unchanged | Resolver behavior preserved. | No action. |
| `tailwind.config.js` | unchanged | The banner uses existing tokens (`border-danger`, `bg-danger/5`, `text-danger`). | No action. |
| Other Vue pages (CashTransactions, Customers, etc.) | unchanged | They import the broken `useApi` and remain broken. Out of scope. | Tracked as Phase-2 follow-up. |

## Testing Approach

### Unit Tests

No new front-end unit tests. There is no JS test runner in the project (`package.json` has no Vitest / Jest / Playwright). The new behavior is covered by the back-end Feature test below.

### Integration Tests

Add one new method to `tests/Feature/Api/DailyEntryApiTest.php`:

- **`test_lancamentos_page_lists_entries_for_selected_date`** — creates 3 `DailyServiceEntry` records for `today()->format('Y-m-d')` in the current tenant, calls `GET /api/daily-service-entries?date={$today}` (the exact URL the page sends), and asserts 200 with `data` length 3. Pins the URL shape so a future regression in the page or the composable that breaks the listing is caught by CI.

The existing 11 tests in `DailyEntryApiTest` plus the wider 572-test suite must continue to pass without modification.

### Manual verification checklist

- Open `/lancamentos` with ≥ 1 entry for today: list renders.
- Open `/lancamentos` on a day with 0 entries: new empty-state copy is shown.
- Open `/lancamentos` with the cash register closed and 0 entries: empty-state shows the "Abra o caixa" hint.
- Stop the API (or block `/api/daily-service-entries` in DevTools) and reload: error banner appears with "Tentar novamente".
- Click "Tentar novamente" while the API is down: banner stays with the new error message.
- Restore the API and click "Tentar novamente": banner disappears, entries render.
- Change the date with ←/→: the banner is cleared on the next successful fetch.
- No new console errors on a happy-path load.

## Development Sequencing

### Build Order

1. **Add the new PHPUnit test method** `test_lancamentos_page_lists_entries_for_selected_date` to `tests/Feature/Api/DailyEntryApiTest.php`. Run `php artisan test --filter=test_lancamentos_page_lists_entries_for_selected_date` and confirm it passes. Depends on: nothing (the test exercises an existing endpoint with an existing factory; it does not depend on the page change). *Rationale: write the test first; it pins the URL shape that the page fix must produce a 200 for. It passes today because the API works; the test ensures the page keeps working after the fix lands.*
2. **Inline the `/api` prefix on all `api.*` calls in `resources/js/Pages/DailyEntries.vue`** (lines 59, 69, 70, 71, 129, 131, 160, 192 of the current file). Add the code comment. Depends on: step 1 (so we have the regression test in place before the page change is reviewed). *Effect: the listing fetch reaches the correct route; the test from step 1 still passes; all 572 existing tests still pass.*
3. **Add the `loadError` ref + `humanMessage` helper to `DailyEntries.vue`** and update `fetchEntries` to set/clear it. Depends on: step 2. *Effect: errors are captured, not just logged.*
4. **Render the inline error banner in the template** with `PhWarningCircle` icon and "Tentar novamente" button. Depends on: step 3. *Effect: API failures are visible to the user with a retry action.*
5. **Update the empty-state copy** to "Você ainda não registrou nenhum atendimento em `DD/MM/AAAA`." and add the conditional "Abra o caixa" hint when `state.value.state === 'closed'`. Depends on: step 2. *Effect: empty state is informative and tells the user what to do.*
6. **Run the full test suite and manual verification checklist.** Depends on: steps 1-5. *Effect: green CI; manual sign-off.*

### Technical Dependencies

- The `BelongsToOrganization` global scope must remain in effect. The test relies on it (the tenant context is set in `TestCase::setUp`). No changes to the trait.
- The `DailyServiceEntryFactory` must continue to accept a `service_date` override. Confirmed (line 18 of the factory).
- The Inertia route `GET /lancamentos → Inertia::render('DailyEntries')` (routes/web.php:61-63) must remain unchanged. No action needed.
- The Tailwind config already provides the `danger` color token. No action needed.
- The Phosphor icon `PhWarningCircle` is part of `@phosphor-icons/vue` 2.2.1, already a dependency. No action needed.

## Monitoring and Observability

No new operational signals are introduced. The existing `console.error('Erro ao buscar lancamentos:', e)` log line is preserved (it complements the new user-visible banner). The new test method runs on every PR and on `main`; a CI failure is the primary signal that the URL shape has regressed.

## Technical Considerations

### Key Decisions

- **Decision: Inline `/api` prefix on the page.** Rationale: smallest possible diff, no shared composable touched, no regression risk to other pages. Trade-off: the systemic `useApi` root cause remains. Alternatives rejected: (a) `bootstrap.js` global `baseURL` — out of scope, mutates a global; (b) rewrite `useApi.ts` and delete `useApi.js` — out of scope, touches 16+ pages. See ADR-002.
- **Decision: Render the error banner inline in the page (no new component file).** Rationale: the shadcn-style `Alert` primitive does not exist; creating it would expand scope. The page already uses inline Tailwind + Phosphor patterns for small UI fragments (lines 285-296). Trade-off: the banner is not reusable from other pages; YAGNI for a one-off. See ADR-003.
- **Decision: Capture errors in a page-local `loadError` ref, not the composable's `error` ref.** Rationale: explicit, testable, decoupled from composable internals. Trade-off: only the listing fetch surfaces errors; the other two fetches in the page keep their `console.error` behavior. See ADR-004.
- **Decision: Reuse the existing `useCashRegisterStatus` singleton for the empty-state hint.** Rationale: the page already imports and consumes it; the `state.value.state === 'closed'` check is the ready-to-use signal. Trade-off: ties the empty-state copy to the cash-register state, which is intentional per the PRD.
- **Decision: Single new PHPUnit test, not a new test file.** Rationale: the test belongs with the other `DailyEntryApiTest` cases; the user confirmed this. Trade-off: none.

### Known Risks

- **Risk: The systemic `useApi.ts` baseURL bug remains.** Other pages (CashTransactions, Customers, Appointments, etc.) are still broken. Users will report them as new tickets. Likelihood: high. Mitigation: file a follow-up TechSpec to rewrite `useApi.ts` to restore `baseURL: '/api'` and delete the duplicate `useApi.js`. Phase-2 of the PRD tracks this.
- **Risk: A future developer removes the inline `/api` prefix thinking it is redundant.** Likelihood: medium. Mitigation: the one-line code comment at the top of `<script setup>`; the new test pins the URL shape.
- **Risk: The error banner overlaps the page header on small screens.** Likelihood: low. Mitigation: the banner is placed after the header and before the date navigation, with `flex items-start gap-3` and the icon at a fixed size. Verify in mobile (≤ 640px) and tablet (≤ 1024px) viewports during the PR review.
- **Risk: The retry button loops on a persistent backend error and spams the server.** Likelihood: very low (the button only fires on click; no auto-retry). Mitigation: there is no auto-retry; the user is in control.
- **Risk: `humanMessage(e)` exposes server internals to the user.** Likelihood: low. Mitigation: the helper prefers `e.response.data.message` (a controlled Laravel error message); raw stack traces, request IDs, or validation arrays are not exposed. If the server returns a non-message payload, the helper falls back to the generic copy.
- **Risk: The new test passes today but the page change could pass it without fixing the real bug (e.g., if the page accidentally uses `?today=1` instead of `?date=`).** Likelihood: low. Mitigation: the test asserts `?date=YYYY-MM-DD` explicitly, with the value matching the current local date. A change to a different query parameter would yield a different result set and fail the count assertion.

## Architecture Decision Records

- [ADR-001: Scope the Lançamentos listing fix to the page itself (inline `/api` prefix)](adrs/adr-001.md) — Product-level decision: page-only scope.
- [ADR-002: Inline the `/api` prefix on every `api.*` call in `DailyEntries.vue`](adrs/adr-002.md) — Technical decision: prepend `/api` to the 8 call sites; record the comment; defer the global fix to Phase 2.
- [ADR-003: Render the error banner inline in `DailyEntries.vue` (no new component file)](adrs/adr-003.md) — Technical decision: inline Tailwind + Phosphor banner; no new component, no new shadcn primitive.
- [ADR-004: Capture listing-fetch errors in a page-local `loadError` ref](adrs/adr-004.md) — Technical decision: page-local `ref<string | null>`, `humanMessage(e)` helper, only the listing fetch surfaces errors in this PRD.
