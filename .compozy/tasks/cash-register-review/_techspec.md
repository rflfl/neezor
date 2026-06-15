# TechSpec: Cash Register Lifecycle Review

## Executive Summary

The cash register subsystem in Neezor evolves from a per-page status collage into a globally consistent single source of truth, and the stale-register close flow is opened to every active tenant member. The work is bounded by the existing `CashRegisterStatus` state machine (`app/Services/CashRegisterStatus.php:9-91`) and reuses every infrastructure already in place — the `BelongsToOrganization` global scope, the `security` audit channel, the `useCashRegisterStatus` composable, and the `DialogModal` component. No new database tables or columns are required.

The change touches four files in the backend (`CashRegisterController`, `DashboardController`, `ReportsController`, `CashRegisterPolicy`), three in shared infrastructure (one new `CloseCashRegisterRequest`, two new Vue components `CloseCashRegisterModal.vue` and `CashRegisterStaleResolutionCard.vue`), and four pages that drop their local status indicators (`Dashboard.vue`, `DailyEntries.vue`, `CashTransactions.vue`, `CashRegister.vue`). The `AppLayout.vue` mounts the existing `CashRegisterStatusBanner` globally and retains the existing admin-only `CashRegisterStaleCleanupBanner`.

**Primary technical trade-off**: a single audit log line is emitted on every close, carrying a `force_close` boolean and the full set of close fields, replacing the previous "audit line only on stale close" pattern. This makes the audit pipeline simpler (one event name, one schema) and unlocks Phase 2 review surfaces, but it requires the existing test `test_close_stale_logs_audit_line` to be rewritten and a new test for current-day close audit emissions. The alternative — keeping two event names — was rejected because it re-opens the bifurcation the unification set out to remove.

## System Architecture

### Component Overview

| Component | File | Status | Responsibility |
|---|---|---|---|
| `CloseCashRegisterRequest` | `app/Http/Requests/CloseCashRegisterRequest.php` (new) | new | Validates `closing_amount` (required, numeric, min:0) and `closing_note` (string, max:500, required when register is stale). Replaces inline validation in `CashRegisterController::update()`. |
| `CashRegisterController::update()` | `app/Http/Controllers/Api/CashRegisterController.php:66-113` | modified | Reads `closing_amount` and `closing_note` from the request; runs the existing closing transaction (`lockForUpdate` + status check); emits the unified `cash_register.closed` audit line (ADR-004). Conditional `closing_note` requirement enforced by the form request. |
| `CashRegisterController::closeStale()` | `app/Http/Controllers/Api/CashRegisterController.php:129-188` | deleted | Route `PUT /cash-registers/{id}/close-stale` removed from `routes/api.php`. |
| `CashRegisterController::stale()` | `app/Http/Controllers/Api/CashRegisterController.php:189-195` | unchanged | Admin-only list of open registers from a previous business day. Still used by the bulk banner. |
| `CashRegisterPolicy` | `app/Policies/CashRegisterPolicy.php` | modified | `closeStale` and `viewStale` removed. `update` remains the close policy and now allows any tenant member. |
| `DashboardController` | `app/Http/Controllers/Api/DashboardController.php:22-23, 101-105` | modified | `open_cash_register` field adopts `{ state, register }` shape from `CashRegisterStatus::current()`. |
| `ReportsController` | `app/Http/Controllers/Api/ReportsController.php:142-144` | modified | Same field shape change; latent `opened_at` bug fixed (use `open_date` or `CashRegisterStatus::current()`). |
| `useCashRegisterStatus` | `resources/js/composables/useCashRegisterStatus.ts` | unchanged | Single source of truth for the SPA. Pages stop maintaining their own `cashRegister` ref for status. |
| `CashRegisterStatusBanner` | `resources/js/Components/CashRegisterStatusBanner.vue` | modified | Moved to `AppLayout.vue`. Modal is replaced by the new `CloseCashRegisterModal` shared component. Stale "Fechar Caixa" CTA is now available to all users. The "Peça ao administrador para fechá-lo" copy is replaced. |
| `CashRegisterStaleCleanupBanner` | `resources/js/Components/CashRegisterStaleCleanupBanner.vue` | modified | Admin-only global banner. `confirmCloseAll()` loops the unified `PUT /cash-registers/{id}` endpoint per ADR-005. Otherwise unchanged. |
| `CloseCashRegisterModal` | `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` (new) | new | Shared modal: takes a `register` prop, reads `state` to decide mandatory `closing_note` label and warning text, calls `PUT /cash-registers/{id}`, emits success/failure to the parent. Used by the global banner and the `/caixa` stale card. |
| `CashRegisterStaleResolutionCard` | `resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue` (new) | new | Focused card rendered on `/caixa` when state is stale: open date/time, opener, opening amount, expected amount, and a "Fechar Caixa" button that opens the `CloseCashRegisterModal`. |
| `AppLayout` | `resources/js/Layouts/AppLayout.vue:140` | modified | Mounts `CashRegisterStatusBanner` for all roles. Keeps `CashRegisterStaleCleanupBanner` admin-only. |
| `CashRegister.vue` | `resources/js/Pages/CashRegister.vue` | modified | Renders `CloseCashRegisterModal` (replacing the inline close modal) and `CashRegisterStaleResolutionCard` (when state is stale). Inline green/gray status boxes removed. The "Fechar Caixa" button in the page header is enabled only when `state === 'open'`. |
| `Dashboard.vue` | `resources/js/Pages/Dashboard.vue:161-172` | modified | Local green/yellow status alert removed. The page renders the global banner (mounted in the layout) and stops reading `dashboard.open_cash_register` for status. The day/month cards continue to use the `opening_amount` and `expected_amount` numbers. |
| `DailyEntries.vue` | `resources/js/Pages/DailyEntries.vue:314-325, 388-399` | modified | Inline green/yellow status alert removed. Local `cashRegister` ref dropped (uses the composable only). |
| `CashTransactions.vue` | `resources/js/Pages/CashTransactions.vue:189-200` | modified | Inline green/yellow status alert removed. Local `cashRegister` ref dropped. |
| `Appointments.vue` | `resources/js/Pages/Appointments.vue` | unchanged | Already uses the composable; no further change. |
| `Checkout/FinalizeAndChargeModal.vue` | `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` | unchanged | Already uses the composable. |
| `routes/api.php` | `routes/api.php:32-34, 50` | modified | `PUT /cash-registers/{id}/close-stale` removed. All other routes unchanged. |
| `CashRegister` model | `app/Models/CashRegister.php` | unchanged | `STATE_STALE` constant added on the model (mirrors the service). `STATE_OPEN` and `STATE_CLOSED` unchanged. |
| `CashRegister` factory | `database/factories/CashRegisterFactory.php` | unchanged | `openToday` and `openYesterday` states already exist and are used by the new tests. |
| `tests/Feature/Api/CashRegisterApiTest.php` | 514 lines | modified | New tests for attendant close, unified close validation, audit log shape, dashboard consistency, stale card. `close-stale` tests deleted. |

### Data Flow

**Stale close by an attendant (the new capability):**

1. Attendant opens Neezor in the morning. `AppLayout.vue` mounts `CashRegisterStatusBanner.vue` for every role.
2. The banner's `onMounted` hook calls `refresh()` from `useCashRegisterStatus.ts:12-16`, which fetches `GET /api/cash-registers/open`.
3. `CashRegisterController::open()` (unchanged) returns `CashRegisterStatus::current()` — `{ state: 'stale', register: {...} }` for an open register from a previous business day.
4. The banner renders the amber "stale" state with a "Fechar Caixa" CTA visible to all roles.
5. Attendant clicks "Fechar Caixa". The banner's local `showModal` ref becomes `true`. The `CloseCashRegisterModal` opens, receives the `state.value.register` as a prop, detects `isStale = register.open_date < CashRegisterStatus.currentBusinessDay()` and shows a warning.
6. Attendant enters the counted amount and a justification (mandatory) and submits. The modal calls `api.put('/cash-registers/{id}', { closing_amount, closing_note })`.
7. `CashRegisterController::update()` runs `CloseCashRegisterRequest` validation. The form request's `closing_note` rule reads the route-bound register and applies `required` when the register is stale.
8. The closing transaction runs (`lockForUpdate` + status check). On success, the row is updated to `status = 'closed'`, `counted_amount`, `difference_amount`, `closing_note`, `closed_by`.
9. The audit log line is emitted on the `security` channel as `cash_register.closed` with `force_close=true` and the full field set (ADR-004).
10. The modal emits `close` to the banner. The banner calls `applyOpenChange({ state: 'closed' })`. The banner re-renders the gray "closed" state.
11. The user can now navigate to `/caixa` and open a new register.

**Current-day close (unchanged behavior):**

1. User on `/caixa` clicks "Fechar Caixa" (the page header button, enabled only when `state === 'open'`).
2. The page's local `showCloseModal` ref becomes `true`. The `CloseCashRegisterModal` opens with the current register as a prop. `isStale` is `false` — no warning, `closing_note` is optional.
3. User enters the counted amount and (optionally) a note, submits. Same flow as above, but `force_close=false` in the audit log.

**Stale resolution on `/caixa`:**

1. User on `/caixa` while state is stale. The page renders `CashRegisterStaleResolutionCard.vue` instead of the full "caixa aberto" view.
2. The card displays `register.open_date`, `register.open_time`, the opener name, `register.opening_amount`, and `register.expected_amount`. The opener name is fetched once via `usePage().props.auth.user` if the opener is the current user, or via `register.opened_by` (loaded by the server — see Open Questions in PRD).
3. The card's "Fechar Caixa" button sets the page-local `showCloseModal = true`. The `CloseCashRegisterModal` opens with the stale register as a prop.
4. On successful close, the composable's `state` becomes `'closed'`. The card unmounts; the page transitions to the standard "Nenhum caixa aberto" empty state.

**Admin bulk close (preserved workflow):**

1. Admin's `AppLayout` mounts `CashRegisterStaleCleanupBanner.vue` (admin-only).
2. Banner fetches `GET /api/cash-registers/stale` and renders the red multi-register banner.
3. Admin enters a shared reason and clicks "Confirmar Fechamento". The banner's `confirmCloseAll()` iterates the unified `PUT /api/cash-registers/{id}` endpoint per register with `closing_amount = expected_amount` and `closing_note = reason`. Per-register audit log line is emitted with `force_close=true` and `difference_amount=0` (ADR-005).

## Implementation Design

### Core Interfaces

The new `CloseCashRegisterRequest` is the only authoritative validation surface for the close payload. The Vue `CloseCashRegisterModal` is the only authoritative UI surface. The TypeScript `CashRegisterState` type is the only authoritative shape for the composable state.

```php
// app/Http/Requests/CloseCashRegisterRequest.php
namespace App\Http\Requests;

use App\Services\CashRegisterStatus;
use Illuminate\Foundation\Http\FormRequest;

class CloseCashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $register = $this->route('cashRegister');
        $isStale = $register
            && $register->open_date->lt(CashRegisterStatus::currentBusinessDay());

        return [
            'closing_amount' => ['required', 'numeric', 'min:0'],
            'closing_note'   => [
                'string',
                'max:500',
                $isStale ? 'required|min:5' : 'nullable',
            ],
        ];
    }
}
```

```ts
// resources/js/Components/CashRegister/CloseCashRegisterModal.vue
<script setup lang="ts">
import { ref, computed } from 'vue';
import { useApi } from '@/composables/useApi';
import { applyOpenChange, recordFailure } from '@/composables/useCashRegisterStatus';
import type { CashRegister } from '@/types/cash-register';
import DialogModal from '@/Components/DialogModal.vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps<{ register: CashRegister; isStale: boolean }>();
const emit = defineEmits<{ (e: 'close'): void }>();

const api = useApi();

const closingAmount = ref<number | null>(null);
const closingNote = ref('');
const noteError = ref('');
const apiError = ref('');
const isSubmitting = ref(false);
const controller = ref<AbortController | null>(null);

const noteLabel = computed(() =>
  props.isStale ? 'Justificativa (obrigatória)' : 'Observações (opcional)',
);

async function submit() {
  if (props.isStale && closingNote.value.trim().length < 5) {
    noteError.value = 'A justificativa deve ter pelo menos 5 caracteres.';
    return;
  }
  isSubmitting.value = true;
  apiError.value = '';
  controller.value = new AbortController();
  try {
    const fresh = await api.put<{ state: 'closed' | 'open' | 'stale'; register?: CashRegister }>(
      `/cash-registers/${props.register.id}`,
      { closing_amount: closingAmount.value, closing_note: closingNote.value.trim() || null },
      { signal: controller.value.signal },
    );
    applyOpenChange(fresh);
    emit('close');
  } catch (e: any) {
    if (e?.response?.status === 422) {
      const data = e.response.data;
      if (data?.cash_register_state) recordFailure(data.cash_register_state);
      if (data?.errors?.closing_note) noteError.value = data.errors.closing_note[0];
      else if (data?.message) apiError.value = data.message;
    } else if (e?.response?.status === 403) {
      apiError.value = 'Você não tem permissão para fechar este caixa.';
    } else {
      apiError.value = 'Ocorreu um erro ao fechar o caixa. Tente novamente.';
    }
  } finally {
    controller.value = null;
    isSubmitting.value = false;
  }
}

function cancel() {
  controller.value?.abort();
  emit('close');
}
</script>

<template>
  <DialogModal :show="true" max-width="md" :closeable="!isSubmitting" @close="cancel">
    <template #title>Fechar Caixa</template>
    <template #content>
      <p v-if="isStale" class="mb-3 rounded-md bg-amber-50 p-2 text-sm text-amber-800">
        Caixa de {{ formatDate(register.open_date) }} — justificativa obrigatória.
      </p>
      <p class="mb-3 text-sm text-gray-600">
        Saldo esperado: <strong>{{ formatCurrency(register.expected_amount) }}</strong>
      </p>
      <label class="block text-sm font-medium mb-1">Valor Contado (R$)</label>
      <input v-model.number="closingAmount" type="number" step="0.01" min="0" required class="w-full px-3 py-2 border rounded-lg" />
      <label class="mt-3 block text-sm font-medium mb-1">{{ noteLabel }}</label>
      <textarea v-model="closingNote" rows="3" :maxlength="500" :placeholder="isStale ? 'Descreva o motivo do fechamento...' : 'Observações (opcional)'" class="w-full px-3 py-2 border rounded-lg" />
      <InputError v-if="noteError" :message="noteError" class="mt-1" />
      <p v-if="apiError" class="mt-1 text-sm text-red-600">{{ apiError }}</p>
    </template>
    <template #footer>
      <button class="px-4 py-2 rounded-lg bg-gray-200" :disabled="isSubmitting" @click="cancel">Cancelar</button>
      <button class="ml-3 px-4 py-2 rounded-lg bg-red-600 text-white" :disabled="isSubmitting" @click="submit">
        {{ isSubmitting ? 'Fechando…' : 'Confirmar Fechamento' }}
      </button>
    </template>
  </DialogModal>
</template>
```

The TypeScript `CashRegisterState` type already encodes the three states with discriminated unions (`resources/js/types/cash-register.ts:20-23`). No change.

### Data Models

No schema changes. The `cash_registers` table already carries `closing_note` (nullable, string). The migration that created the column is preserved.

The `CashRegister` model gains one constant for symmetry with the service:

```php
public const STATE_STALE = 'stale';
```

`STATE_OPEN` and `STATE_CLOSED` are already on the model. The service's `STATE_STALE` constant remains; the model's constant is added so callers can use the model for all three states without importing the service.

### API Endpoints

| Method | Path | Status | Description |
|---|---|---|---|
| `GET` | `/api/cash-registers/open` | unchanged | Returns `{ state: 'open' \| 'stale', register }` or `{ state: 'closed' }`. Source: `CashRegisterStatus::current()`. |
| `GET` | `/api/cash-registers/stale` | unchanged | Admin-only. Returns array of stale `CashRegister` rows. |
| `GET` | `/api/cash-registers` | unchanged | Paginated list, ordered by `open_date desc, open_time desc`. |
| `POST` | `/api/cash-registers` | unchanged | Open a new register. Blocked when state is `open` or `stale`. |
| `GET` | `/api/cash-registers/{id}` | unchanged | Show one register with `dailyServiceEntries` and `cashTransactions` loaded. |
| `PUT` | `/api/cash-registers/{id}` | **modified** | Unified close. Body: `closing_amount` (required, numeric, min:0), `closing_note` (string, max:500, required when stale). Returns the updated register with `status = 'closed'`. On 422, response includes `cash_register_state` envelope. |
| `DELETE` | `/api/cash-registers/{id}` | unchanged | Soft delete. |
| `PUT` | `/api/cash-registers/{id}/close-stale` | **removed** | Returns 404. The bulk banner iterates the unified close instead. |
| `GET` | `/api/dashboard` | **modified** | `open_cash_register` field shape becomes `{ state, register? }` (matches `/cash-registers/open`). |
| `GET` | `/api/reports` | **modified** | `open_cash_register` field shape becomes `{ state, register? }`. `latest('opened_at')` bug fixed to use `open_date`. |

**Close endpoint response shapes:**

`PUT /api/cash-registers/{id}` success (200):
```json
{
  "id": 12,
  "organization_id": 1,
  "open_date": "2026-06-12",
  "open_time": "08:00:00",
  "opening_amount": "100.00",
  "expected_amount": "500.00",
  "counted_amount": "495.00",
  "difference_amount": "-5.00",
  "status": "closed",
  "closing_note": "Diferença de troco",
  "opened_by": 3,
  "closed_by": 3,
  "created_at": "2026-06-12T08:00:00Z",
  "updated_at": "2026-06-12T18:00:00Z"
}
```

`PUT /api/cash-registers/{id}` validation failure (422) — when stale and `closing_note` is missing:
```json
{
  "message": "The given data was invalid.",
  "errors": {
    "closing_note": ["Para fechar um caixa antigo, a justificativa é obrigatória."]
  },
  "cash_register_state": { "state": "stale", "register": { "id": 12, "open_date": "2026-06-12", "...": "..." } }
}
```

`PUT /api/cash-registers/{id}` state-mismatch failure (422) — when the register is already closed by another user:
```json
{
  "message": "Caixa já está fechado",
  "errors": { "status": ["Caixa já está fechado"] },
  "cash_register_state": { "state": "closed" }
}
```

`PUT /api/cash-registers/{id}/close-stale` (404) — route removed:
```json
{ "message": "The route ... could not be found." }
```

## Integration Points

No external system integrations. The implementation is contained to the existing Neezor stack:

- **Laravel 13** controllers, Eloquent models, FormRequests, routes.
- **SQLite** for dev/test (`phpunit.xml:27`); **MySQL** for production.
- **Vue 3 + Inertia 2.3.21** + **Tailwind CSS** + **Phosphor Icons** (already in use across the SPA).
- **`security` audit channel** (`config/logging.php:130-136`): existing `daily` driver writing to `storage/logs/security.log` with 30-day rotation.
- **No new npm or Composer dependencies.**

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|---|---|---|---|
| `app/Http/Requests/CloseCashRegisterRequest.php` | new | New `FormRequest` with conditional `closing_note` rule. Low risk. | Add the file. |
| `app/Http/Controllers/Api/CashRegisterController.php` | modified | `update()` uses the new FormRequest and emits the audit log; `closeStale()` deleted. Low-to-medium risk — the close transaction stays; only the validation and the log line change. | Refactor. Update test `test_close_fires_cash_register_closed_event` to assert the new behavior is intact. |
| `app/Policies/CashRegisterPolicy.php` | modified | `closeStale` and `viewStale` methods removed. `update` is the only close policy. Low risk — the route no longer exists, so the policy methods become dead code without removal. | Delete the two methods. |
| `app/Http/Controllers/Api/DashboardController.php` | modified | `open_cash_register` field shape changes from `{ id, opening_amount, expected_amount } \| null` to `{ state, register? }`. **Medium risk** — the response shape changes. Mitigation: the field is consumed only by `Dashboard.vue` in-app, which is being updated in the same release. | Update the controller; update the Vue page to use the new shape. |
| `app/Http/Controllers/Api/ReportsController.php` | modified | Same shape change + the latent `latest('opened_at')` bug is fixed (the column does not exist, so the endpoint currently throws). **Medium risk** — fixing the bug changes the order from undefined to `open_date desc`. The in-app consumer (Reports.vue) does not read the field for status; only the shape change matters. | Update the controller; update Reports.vue if it reads the field. |
| `routes/api.php` | modified | `PUT /cash-registers/{id}/close-stale` removed. Low risk — the only known caller is the in-app banner. | Delete the route line. |
| `app/Models/CashRegister.php` | modified | Add `STATE_STALE` constant. Zero functional risk. | Add the constant. |
| `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` | new | Shared close modal. Low risk — extracted from existing inline modals, with a single tested submit path. | Add the file. |
| `resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue` | new | Stale-resolution card. Low risk — presentational, no fetch logic (the parent owns the modal). | Add the file. |
| `resources/js/Components/CashRegisterStatusBanner.vue` | modified | Moved to layout. Modal replaced by shared component. Stale CTA visible to all roles. Copy updated. Low risk — the composable is the single source of truth. | Refactor to use the shared modal. |
| `resources/js/Components/CashRegisterStaleCleanupBanner.vue` | modified | `confirmCloseAll()` loops the unified close. Bulk-only flag is gone. Low risk — same UX, same per-call error handling, same abort. | Refactor `confirmCloseAll()`. |
| `resources/js/Layouts/AppLayout.vue` | modified | Add `CashRegisterStatusBanner` mount for all roles. Low risk — pure layout addition. | Add the import and the mount. |
| `resources/js/Pages/CashRegister.vue` | modified | Inline close modal replaced by `CloseCashRegisterModal`. Stale card rendered when `state === 'stale'`. Inline green/gray status boxes removed. The page header "Fechar Caixa" button enables only on `state === 'open'`. Low risk. | Refactor. |
| `resources/js/Pages/Dashboard.vue` | modified | Local green/yellow status alert removed. The page reads status from the global banner (composable) only. The day/month cards continue to use `opening_amount` and `expected_amount` from the new payload shape. Low risk. | Remove the alert block. |
| `resources/js/Pages/DailyEntries.vue` | modified | Local green/yellow status alert removed. Local `cashRegister` ref dropped (uses the composable). Low risk. | Remove the alert block; drop the local ref. |
| `resources/js/Pages/CashTransactions.vue` | modified | Local green/yellow status alert removed. Local `cashRegister` ref dropped. Low risk. | Remove the alert block; drop the local ref. |
| `resources/js/Pages/Appointments.vue` | unchanged | Already uses the composable. | None. |
| `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` | unchanged | Already uses the composable. | None. |
| `tests/Feature/Api/CashRegisterApiTest.php` | modified | 514 lines → ~580 lines: delete close-stale tests, add attendant close, unified close validation, audit log shape, dashboard consistency, stale card tests. Low-to-medium risk — the test surface grows but each new test is a single behavior. | Refactor. |
| `app/Models/CashRegister.php` (no schema change) | unchanged at the DB level | Schema preserved. The model constant addition is non-breaking. | None. |
| `tests/Feature/Api/ReportsTest.php` (if it exists) | modified | If the test reads `open_cash_register`, update the assertions to the new shape. Low risk. | Update assertions. |
| `database/factories/CashRegisterFactory.php` | unchanged | `openToday` and `openYesterday` states are already in use. | None. |

## Testing Approach

### Unit Tests

PHPUnit (the project's only test framework; `package.json` has no Vue test runner).

- **`tests/Feature/Api/CashRegisterApiTest.php`** — comprehensive rewrite. The new test methods (added or modified):
  - `test_attendant_closes_stale_register_succeeds` — attendant (non-admin) closes a stale register via `PUT /cash-registers/{id}` with `closing_amount` and `closing_note`. Asserts 200, `status = 'closed'`, `closing_note` persisted, `closed_by = attendant.id`.
  - `test_attendant_closes_stale_register_without_note_returns_422` — attendant closes a stale register without `closing_note`. Asserts 422 with `errors.closing_note` and `cash_register_state.envelope`.
  - `test_admin_closes_stale_register_with_note_succeeds` — admin closes a stale register. Asserts 200 and persistence.
  - `test_current_day_close_with_optional_note_succeeds` — close of a current-day register with a note. Asserts 200 and `closing_note` persisted.
  - `test_current_day_close_without_note_succeeds` — close of a current-day register without a note. Asserts 200 and `closing_note` is null.
  - `test_unified_close_fires_cash_register_closed_event` — kept (was `test_close_fires_cash_register_closed_event`); behavior unchanged.
  - `test_unified_close_audit_log_shape_on_stale_close` — replaces `test_close_stale_logs_audit_line`. Mocks `Log::channel('security')` and asserts: event name `cash_register.closed`, all fields present, `force_close = true`, `counted_amount`, `difference_amount`, `closing_note`, `open_date`, `organization_id`.
  - `test_unified_close_audit_log_shape_on_current_day_close` — same, with `force_close = false`, `closing_note` may be null.
  - `test_unified_close_audit_log_not_emitted_on_validation_failure` — sends an invalid body, asserts no audit line.
  - `test_unified_close_audit_log_not_emitted_on_double_close` — closes a register once, then tries again; asserts only the first call emits a log line.
  - `test_bulk_close_iterates_unified_endpoint` (new file or added here) — admin iterates `PUT /api/cash-registers/{id}` for 3 stale registers; asserts 3 successful calls, 3 audit log lines, banner state ends as `closed`.
  - `test_dashboard_returns_state_stale_when_previous_day_register_open` — added; asserts `GET /api/dashboard` returns `open_cash_register.state = 'stale'` and a `register` object.
  - `test_dashboard_returns_state_open_for_today` — added; asserts the `state` shape for a current-day register.
  - `test_dashboard_returns_state_closed_for_no_open_register` — added.
  - `test_reports_endpoint_open_cash_register_uses_business_day_filter` — added; asserts the `latest('opened_at')` bug is gone and the field uses `open_date`.
  - `test_close_stale_endpoint_returns_404` — added; asserts the removed route returns 404.
  - `test_close_stale_tests_removed` — N/A; the old `closeStale` tests are deleted, not modified.
  - The existing `test_calculates_positive_difference_on_close`, `test_prevents_closing_already_closed_cash_register`, `test_prevents_race_condition_double_close`, `test_returns_open_cash_register`, `test_returns_null_when_no_open_cash_register`, `test_open_endpoint_returns_state_open_for_today`, `test_open_endpoint_returns_state_stale_when_previous_day_register_open`, `test_deletes_a_cash_register` are kept unchanged.

- **`tests/Feature/Api/DashboardApiTest.php`** (if it exists) — add `test_dashboard_open_cash_register_field_shape` to assert the new `{ state, register? }` shape and the removal of the legacy `id/opening_amount/expected_amount` keys.

- **`tests/Feature/Api/ReportsTest.php`** (if it exists) — update `open_cash_register` assertions to the new shape. Add a regression test that the endpoint no longer references `opened_at`.

### Integration Tests

The full HTTP stack exercises the controller, the policy, the global scope, the tenant middleware, the form request, the audit channel, and the event. No new test framework is introduced.

- **Manual smoke test (documented in the PR description):**
  1. Open the dev environment as an admin user. Open a register for "yesterday" (via tinker or a fixture). Log out, log in as an attendant on a new browser. Confirm the global banner shows the stale state with a "Fechar Caixa" CTA.
  2. Click "Fechar Caixa". Confirm the warning copy is visible. Enter a counted amount and a 5+ char justification, submit. Confirm the banner switches to "Caixa fechado".
  3. Navigate to `/caixa`. Confirm the page shows "Nenhum caixa aberto" with the "Abrir Caixa" button. Open a new register. Close it without a note. Confirm the close succeeds (no validation error on `closing_note`).
  4. Open the dashboard. Confirm no local status alert is rendered. Confirm the global banner is at the top.
  5. Navigate to `/caixa/transacoes/entrada` and `/entradas-diarias`. Confirm no local status alert is rendered.
  6. As an admin, create two stale registers. Confirm the red `CashRegisterStaleCleanupBanner` is rendered at the top. Enter a shared reason and confirm both are closed.
  7. Read `storage/logs/security.log` and confirm the audit lines use the event name `cash_register.closed` with the documented field set.

- **No front-end tests** — the project has no Vue test runner (`package.json:6-11` has no `test` script, no `vitest.config.*`). The Vue changes are verified manually in dev. The composable and the modal are tested indirectly through the API tests (the modal's submit calls the same endpoint the tests cover).

**PRD criterion reconciliation**: The PRD's Phase 1 success criterion requires "a regression test exists for each of the five Core Features and passes on every release." In the absence of a Vue test runner, manual smoke tests (documented in `task_06.md` §Tests and `task_10.md` §Tests) serve as F4's regression coverage for Phase 1. This is a known MVP constraint — when a Vue test runner is introduced in a future release, the F4 smoke tests should be promoted to automated runner tests and the PRD criterion will be fully satisfied for the front-end layer.

## Development Sequencing

### Build Order

1. **Add `CloseCashRegisterRequest`** (`app/Http/Requests/CloseCashRegisterRequest.php`) — no dependencies. Establishes the new validation contract.
2. **Refactor `CashRegisterController::update()`** to use the FormRequest and emit the unified audit log line (`cash_register.closed` with `force_close` boolean and the full field set) — depends on step 1. The closing transaction logic is unchanged.
3. **Delete `CashRegisterController::closeStale()` and the `PUT /cash-registers/{id}/close-stale` route** — depends on step 2 (the unified close works without it). The `closeStale` and `viewStale` policy methods are removed in the same change.
4. **Update `CashRegister` model** with `STATE_STALE` constant — depends on step 2 (used in the conditional validation).
5. **Add `STATE_STALE` to `CashRegister` model assertions** in existing factory methods — no dependencies.
6. **Update `CashRegisterPolicy`** to remove `closeStale` and `viewStale` — depends on step 3.
7. **Update `DashboardController`** to use `CashRegisterStatus::current()` for `open_cash_register` — depends on step 4.
8. **Update `ReportsController`** to use `CashRegisterStatus::current()` and fix the `latest('opened_at')` bug — depends on step 4.
9. **Update `CashRegisterApiTest.php`**: remove `close-stale` tests, add attendant close tests, add unified close validation tests, add audit log shape tests — depends on steps 2, 3, 6, 7, 8.
10. **Add `CloseCashRegisterModal.vue`** at `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` — depends on step 1 (the request shape).
11. **Add `CashRegisterStaleResolutionCard.vue`** at `resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue` — depends on step 10 (the card triggers the modal).
12. **Refactor `CashRegisterStatusBanner.vue`**: drop the inline modal, render the new `CloseCashRegisterModal`; show the "Fechar Caixa" CTA for all roles; update the stale copy from "Peça ao administrador" to "Feche-o para iniciar um novo dia" — depends on steps 10 and the existing composable.
13. **Refactor `CashRegisterStaleCleanupBanner.vue`**: change `confirmCloseAll()` to loop the unified close endpoint; add `recordFailure` for 422 envelopes — depends on step 2 (the endpoint exists in its new shape).
14. **Mount `CashRegisterStatusBanner` globally in `AppLayout.vue`** for all roles — depends on step 12 (the banner is refactored to be layout-mountable).
15. **Refactor `CashRegister.vue`**: render the `CloseCashRegisterModal` (replacing the inline modal); render the `CashRegisterStaleResolutionCard` when `state === 'stale'`; remove inline green/gray status boxes; gate the page header "Fechar Caixa" button on `state === 'open'` — depends on steps 10, 11.
16. **Refactor `Dashboard.vue`**: drop the local green/yellow status alert — depends on step 14 (the global banner is mounted).
17. **Refactor `DailyEntries.vue`**: drop the local green/yellow status alert and the local `cashRegister` ref — depends on step 14.
18. **Refactor `CashTransactions.vue`**: drop the local green/yellow status alert and the local `cashRegister` ref — depends on step 14.
19. **Add tests for the new global banner behavior and the dashboard consistency** — depends on steps 7, 14, 16, 17, 18.
20. **Manual smoke test on the dev environment** — depends on all of the above.

### Technical Dependencies

- **PHP 8.1+** for `FormRequest` conditional `required` rule. The project is on PHP 8.4 (Laravel 13 baseline), so this is satisfied.
- **MySQL 8.0+** is not required for new migrations (no schema changes). Existing migrations are unchanged.
- **Vue 3 + Inertia 2.3.21** is already in use; no new npm dependency.
- **No new Composer dependency** — the FormRequest class uses only Laravel's built-in `FormRequest` and `CashRegisterStatus::currentBusinessDay()`.
- **No new dev dependency** — the test surface is PHPUnit only.
- **Test isolation**: the existing `tests/TestCase.php` tenant setup creates a default `Organization` and sets `TenantManager::setCurrentTenant()`. The new tests rely on this; no change to the base test class.

## Monitoring and Observability

- **Security audit log** (`storage/logs/security.log`, 30-day rotation, `config/logging.php:130-136`):
  - Event name: `cash_register.closed` (replaces `cash_register.force_close`).
  - Fields: `register_id`, `actor_id`, `force_close` (bool), `counted_amount`, `expected_amount`, `difference_amount`, `closing_note`, `open_date`, `organization_id`.
  - Emitted on every successful close, after the transaction commits, on the `security` channel at the `info` level.
  - The line is NOT emitted on validation failure, double-close race, or any 4xx response.

- **Laravel log** (`storage/logs/laravel.log`):
  - No new `Log::info` lines are added to the default channel. The audit log is the only signal.

- **Sentry / error tracking**:
  - No new error classes are introduced. The FormRequest 422 responses are standard Laravel validation envelopes.
  - The `latest('opened_at')` bug fix in `ReportsController` removes a `SQLSTATE[42S22]` exception that was silently breaking the reports endpoint. The fix is observable as: `/api/reports` starts returning a 200 response where it previously returned a 500. The deploy log shows the new aggregation query.

- **Manual metrics** (per the PRD's success criteria):
  - **Adoption**: a daily script reads `storage/logs/security.log-YYYY-MM-DD`, filters by `event=cash_register.closed` and `force_close=true`, and groups by `actor_id`. The share of non-admin actor ids over the total is the attendant-adoption metric.
  - **Audit completeness**: the same script asserts `closing_note IS NOT NULL` for every `force_close=true` line. 100% is the success criterion.
  - **Status consistency**: a one-time smoke test across the dashboard, entradas, transações, and `/caixa` pages confirms the global banner is the only status indicator.

- **Performance**:
  - The new `DashboardController` query is `CashRegisterStatus::current()`, which adds one `WHERE open_date = $today` filter. No measurable cost.
  - The new `ReportsController` query is the same `CashRegisterStatus::current()` shape plus a fix to the `order by` clause (was an invalid column). No measurable cost.
  - The unified close transaction is unchanged (`lockForUpdate` + status check).

## Technical Considerations

### Out of Scope

- **`store()` method's `open_date` uses `Carbon::today()` rather than `CashRegisterStatus::currentBusinessDay()`.** The controller at `app/Http/Controllers/Api/CashRegisterController.php:50` stamps `open_date = Carbon::today()`, but `CashRegisterStatus::currentBusinessDay()` treats 03:00 as the business-day boundary. A register opened at 02:55 gets `open_date = today` while `currentBusinessDay()` returns yesterday, causing `CashRegisterStatus::current()` to immediately classify the register as stale. This is a latent inconsistency that predates this PRD. Fixing it requires changing the `store()` initialization and is not in scope for this work item. Deferred to a follow-up.

### Key Decisions

- **Decision**: Unify the close flow into a single `PUT /cash-registers/{id}` endpoint with a conditional `closing_note` requirement. **Rationale**: two endpoints with the same user intent ("close the drawer") doubled the code surface for no user benefit. **Trade-offs**: the endpoint's behavior becomes context-dependent (stale = note required); the form request must read the route-bound register to decide. **Alternatives rejected**: keep two endpoints (duplicates UI, policy, and audit code; ADR-002); two-step approval for non-admin closes (latency, new model — ADR-001 supersedes). See ADR-002.

- **Decision**: Open the stale-close capability to any active tenant member, with a mandatory `closing_note` (5–500 chars) for stale closes. **Rationale**: the salon is blocked on a person, not a process; the audit trail (actor, counted amount, expected amount, difference, justification) is sufficient to investigate any dispute. **Trade-offs**: the salon owner trusts attendants to perform an accurate count. The admin loses exclusive control over reconciliation. **Alternatives rejected**: attendant files a request, admin approves (latency, depends on admin being online); auto-close on schedule (loses the physical count, anti-pattern in market research). See ADR-001.

- **Decision**: Promote `CashRegisterStatusBanner` to a global single source of truth, mounted in `AppLayout.vue` for every role. **Rationale**: the user-reported "page says one thing, buttons say another" pain is structurally a multi-source problem; the global banner with a single composable fixes the source, not the symptoms. **Trade-offs**: vertical space on short pages; the dashboard, entradas, and transações pages stop telling the user "Caixa aberto" while the action buttons are disabled. **Alternatives rejected**: standardize inline indicators visually (does not fix the source divergence); compact pill in the top nav (less room for the close CTA, Phase 3 candidate). See ADR-003.

- **Decision**: Emit a single audit log line on every close, with the event name `cash_register.closed` and a `force_close` boolean derived from `open_date` at request time. **Rationale**: one event name = one downstream consumer rule; the boolean on a single channel conveys the same information as two channels. **Trade-offs**: the event-name change is a breaking change for any external tool that filters by event name (none today). **Alternatives rejected**: keep the event name `cash_register.force_close` with `force_close=false` (the name is misleading for the common case); two event names (re-opens the bifurcation). See ADR-004.

- **Decision**: The admin-only bulk-close banner iterates the unified `PUT /cash-registers/{id}` endpoint per stale register, with `closing_amount = expected_amount` and `closing_note = shared_reason`. **Rationale**: no new endpoint, no new policy method, no new code path. The unified close already enforces the validation, the policy, and the audit log. **Trade-offs**: N HTTP calls for a bulk action (matches the current cost); sequential latency. **Alternatives rejected**: a dedicated `bulk-close` endpoint (YAGNI for a rare admin workflow); an optional `bulk: true` flag on the unified close (the bulk case is just `closing_amount = expected_amount`, no new wire concept). See ADR-005.

- **Decision**: Extract a new `CloseCashRegisterModal.vue` shared by the global banner and the `/caixa` page stale card. **Rationale**: the PRD requires a single close modal; the existing inline modals in `CashRegisterStatusBanner.vue` and `CashRegister.vue` duplicate the form, the submit, the error handling, and the focus trap. **Trade-offs**: a new component, one new file in `resources/js/Components/CashRegister/`. **Alternatives rejected**: keep modals inline and route the page card to the banner's modal via a shared composable (two copies of the form template, more drift).

- **Decision**: Adopt the `{ state, register? }` shape for the dashboard's `open_cash_register` field (matching `/cash-registers/open`). **Rationale**: the dashboard and the composable share a state model; the field stays present for any external consumer; consumers that only check truthiness continue to work. **Trade-offs**: a breaking change for any external client that reads the legacy shape. The in-app `Dashboard.vue` is updated in the same release. **Alternatives rejected**: remove the field entirely (breaking change for unknown external consumers); add a `state` attribute alongside the legacy fields (two shapes for the same concept side-by-side).

### Known Risks

- **Risk**: A non-admin closes a stale register with a fabricated count to hide shrinkage. **Likelihood**: low to medium, depends on salon culture. **Mitigation**: the audit log records actor, counted amount, expected amount, difference, and justification. The `force_close=true` lines are queryable for a future admin review screen. The closure is irreversible, so the audit trail is the only recourse. (PRD: Accountability risk; ADR-001.)

- **Risk**: The `force_close` boolean is computed from `open_date` at request time. If the business day rolls over (03:00 boundary) while a close request is in flight, the resulting audit record may differ from what the user was shown in the modal. **Likelihood**: low — the window is the 15-second `AbortController` budget per call, and the boundary is at 03:00 (low-traffic). **Mitigation**: the audit log captures the truth at close time, which is the correct semantic. ADR-002 already notes this. (ADR-002.)

- **Risk**: The bulk-close banner's per-call error handling stops the loop on the first 422, leaving the remaining registers unclosed. **Likelihood**: low. **Mitigation**: the existing `AbortController` and per-call error handling are preserved. The admin can re-run the loop; the already-closed registers return 422 and are skipped silently. (ADR-005.)

- **Risk**: The `latest('opened_at')` bug in `ReportsController` is fixed in the same change, but the order of reports may change slightly (was undefined; now `open_date desc`). **Likelihood**: low — the field is not the primary sort key in the response; the date-range sort dominates. **Mitigation**: the change is observable in the API response; if any consumer depended on the undefined order, the visual change is minor (the field is `open_cash_register`, used for status, not for the time-series chart).

- **Risk**: The `CloseCashRegisterModal` extracts the form logic from the existing inline modals, but the bulk banner's modal is intentionally separate (it has a different progress UX — `Fechando X de N…`). **Likelihood**: N/A — the decision is to keep the bulk banner's modal as-is. **Mitigation**: the bulk modal is the only modal not extracted; it carries a different concern (loop progress, abort handling) and is admin-only.

- **Risk**: The `open_cash_register` field shape change in `/api/dashboard` and `/api/reports` is a breaking change for any external consumer. The PRD notes this in the "Open Questions" section. **Likelihood**: low — the field has only in-app consumers today (the dashboard's own template, which is being updated). **Mitigation**: the field is kept present and the new shape includes the legacy keys in the `register` sub-object, so any consumer that reads `dashboard.open_cash_register.opening_amount` continues to work (it becomes `dashboard.open_cash_register.register.opening_amount` or `null`). A one-line code change in the consumer.

- **Risk**: The `Dashboard.vue` page reads `dashboard.open_cash_register.opening_amount` and `dashboard.open_cash_register.expected_amount` for the day stats. The new shape wraps these under `register.opening_amount` and `register.expected_amount`. **Likelihood**: medium — direct code change. **Mitigation**: the page is updated in the same release (step 16). The day-stats numbers remain accurate.

- **Risk**: The new `CloseCashRegisterModal` is mounted in two places (the global banner and the `/caixa` page) but only one instance can be visible at a time (the modal is bound to a single `showModal` ref per mount). The page's stale card and the global banner's CTA both open the page-local modal. **Likelihood**: N/A — the design is one modal at a time, bound to the page. **Mitigation**: when the banner's CTA is clicked, it routes to `/caixa` (existing behavior), where the page-local modal opens. The banner does not maintain its own modal copy.

- **Risk**: The PRD's Phase 1 success criterion requires an automated regression test per Core Feature. Core Feature F4 (the stale-resolution card) is covered by manual smoke tests only, because the project has no Vue test runner installed. **Likelihood**: high — this is a documented gap, not a probabilistic risk. **Mitigation**: the TechSpec explicitly relaxes the criterion for front-end features without an automated runner (see §Testing Approach) and documents the manual smoke tests as the regression baseline. When a Vue test runner (Vitest or Cypress) is introduced in a future release, the F4 smoke tests should be promoted to automated runner tests and the PRD criterion will be fully satisfied.

## Architecture Decision Records

- [ADR-001: Permit attendants to close stale cash registers](adrs/adr-001-permit-attendants-close-stale.md) — Open the stale-close capability to any active tenant member, with a mandatory justification.
- [ADR-002: Unify the normal and stale close flows](adrs/adr-002-unify-close-flow.md) — Collapse the two close endpoints and modals into one, with the justification required conditionally on staleness.
- [ADR-003: Promote the cash register status banner to a global single source of truth](adrs/adr-003-global-status-banner.md) — Render the status banner globally, remove duplicate inline indicators, and align the API responses with the canonical state machine.
- [ADR-004: Unify the cash register audit log on the `cash_register.closed` event](adrs/adr-004-audit-log-shape.md) — Single event name and field set for every close, with a `force_close` boolean derived from `open_date` at request time; replaces the previous "audit line only on stale close" pattern.
- [ADR-005: Bulk-close banner iterates the unified close endpoint](adrs/adr-005-bulk-close-iterates-unified-endpoint.md) — After removing `close-stale`, the admin-only banner loops the unified `PUT /cash-registers/{id}` per register with `closing_amount = expected_amount` and `closing_note = shared_reason`.
