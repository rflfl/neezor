# TechSpec: Lançamento de Serviço a partir de Agendamento Concluído

> **Slug:** `lancamento-servico-pos-agendamento`
> **PRD:** [\_prd.md](_prd.md)
> **Data:** 2026-06-11
> **Idioma:** English (conforme convenção do projeto)

## Executive Summary

This TechSpec implements the "Finalize and Charge" (Finalizar e Cobrar) flow that allows admins and attendants to convert a completed `Appointment` into a `DailyServiceEntry` directly from the agenda, without navigating to a separate screen. The implementation extends the existing `POST /api/daily-service-entries` endpoint to accept an optional `appointment_id` (validating that it belongs to the current tenant and is in `status=completed`), adds a `original_appointment_price` column to `daily_service_entries` for audit, fixes a pre-existing race condition in the `expected_amount` adjustment using `DB::transaction` + `lockForUpdate`, and ships a new `FinalizeAndChargeModal.vue` Vue 3 component that consumes the same data already loaded by `Appointments.vue`.

**Primary technical trade-off:** we extend the existing `DailyServiceEntry` endpoint and reuse the existing `BelongsToOrganization` trait + `DailyServiceEntryPolicy` authorization, instead of creating a new `/api/appointments/{id}/checkout` endpoint. This minimizes code duplication (cash register validation, `expected_amount` adjustment, commission recalculation) at the cost of slightly muddying endpoint semantics — the same `POST /api/daily-service-entries` now accepts both "avulso" (no `appointment_id`) and "from-appointment" payloads. The semantic ambiguity is resolved through a single new optional field whose presence triggers additional validation, and is the lesser evil compared to the maintenance burden of a parallel endpoint.

## System Architecture

### Component Overview

| Component | Type | Responsibility | Boundaries |
|---|---|---|---|
| `DailyServiceEntryController::store/update` | Backend (Laravel) | Accept `appointment_id` and `original_appointment_price`; validate; persist; adjust `expected_amount` atomically | Does not enforce status transition flow (already handled by frontend) |
| `DailyServiceEntry::appointment()` | Model relation | Eloquent BelongsTo to `Appointment` (already exists) | No change |
| `daily_service_entries.original_appointment_price` | DB column | Snapshot of `appointments.service_price` at checkout time (new) | Nullable; null for avulso entries |
| `FinalizeAndChargeModal.vue` | Frontend (Vue 3) | Pre-filled checkout form, real-time recalculation, cash register banner, success modal | Stateless w.r.t. server; emits `saved` and `close` |
| `Appointments.vue` | Frontend (Vue 3) | Renders "Finalize and Charge" button on completed appointments; opens modal; handles saved event | Existing component, modified |
| `useCashRegisterStatus` | Frontend composable | Reused for modal banner (no change) | Already singleton, already exposes `state` and `recordFailure` |
| `Appointment` event `AppointmentStatusUpdated` | Backend event | Fires when appointment status changes; no listener registered | Out of scope to add listener (Phase 2 candidate) |

### Data Flow

```
[Appointments.vue]
   |
   | (user clicks "Finalize and Charge" on completed appointment)
   v
[FinalizeAndChargeModal.vue mounts]
   |
   | (1) read cash register state via useCashRegisterStatus().state
   | (2) initialize form from props.appointment (gross_amount, service_id, etc.)
   | (3) user may edit service_id -> watch triggers recalculateFromService()
   | (4) user may edit gross_amount / professional_percentage directly
   | (5) user clicks "Confirmar e Lançar"
   v
[POST /api/daily-service-entries]
   |
   | body: { appointment_id, customer_id, professional_id, service_id,
   |         service_date, gross_amount, professional_percentage,
   |         payment_status: 'paid'|'pending', payment_method, notes }
   v
[DailyServiceEntryController::store]
   |
   | (a) authorize('create', DailyServiceEntry::class)   // existing
   | (b) inline validation: appointment_id (optional, scoped to tenant, must be completed)
   | (c) if appointment_id present, lookup Appointment, copy service_price to
   |     original_appointment_price
   | (d) recalculate professional_amount + salon_amount   // existing
   | (e) if payment_status === 'paid':
   |       (e.1) CashRegisterStatus::current()   // existing
   |       (e.2) if state !== 'open': 422 with cash_register_state
   |       (e.3) inject cash_register_id
   | (f) DB::transaction { DailyServiceEntry::create($validated); if paid: lock + adjust expected_amount }
   | (g) return 201 with loaded relations + package_suggestion
   v
[response -> FinalizeAndChargeModal]
   |
   | (1) emit('saved', entry)
   | (2) show success sub-modal (F4)
   | (3) Appointments.vue receives event:
   |       - refreshes appointment list
   |       - shows "Lançamento gerado" badge on the card (uses existing relationship)
   v
[success sub-modal: "Reagendar Cliente" (stub) | "Fechar"]
```

### External System Interactions

None. This feature is entirely intra-application.

## Implementation Design

### Core Interfaces

The primary type other components depend on is the extended `DailyServiceEntry` model. The relevant additions to the `$fillable` array and the new helper method that hides the cash-register adjustment:

```php
// app/Models/DailyServiceEntry.php (additions)
protected $fillable = [
    // ... existing
    'appointment_id',
    'original_appointment_price', // new
];

// app/Http/Controllers/Api/DailyServiceEntryController.php (new private helper)
private function adjustCashRegisterExpectedAmount(
    int $cashRegisterId,
    string $operation, // 'increment' | 'decrement'
    float $amount
): void {
    DB::transaction(function () use ($cashRegisterId, $operation, $amount) {
        $register = CashRegister::whereKey($cashRegisterId)
            ->where('status', CashRegister::STATE_OPEN)
            ->lockForUpdate()
            ->first();

        if (!$register) return; // caixa fechou mid-transaction: no-op

        $register->expected_amount += ($operation === 'increment' ? $amount : -$amount);
        $register->save();
    });
}
```

```ts
// resources/js/Components/Checkout/FinalizeAndChargeModal.vue (script setup)
const props = defineProps<{
  appointment: Appointment;
  services: Service[];
  professionals: Professional[];
  customers: Customer[];
  cashRegisterState: CashRegisterState;
}>();

const emit = defineEmits<{
  saved: [entry: DailyServiceEntry];
  close: [];
}>();

// Form state, watchers, submit handler...
```

### Data Models

#### `daily_service_entries` (new column)

```php
// database/migrations/<timestamp>_add_original_appointment_price_to_daily_service_entries_table.php
Schema::table('daily_service_entries', function (Blueprint $table) {
    $table->decimal('original_appointment_price', 10, 2)
        ->nullable()
        ->after('gross_amount');
});
```

- Nullable: existing rows and avulso entries remain `null`.
- Decimal(10,2) matches the existing `gross_amount` precision.
- Positioned after `gross_amount` for logical grouping in schema dumps.
- No backfill needed: pre-existing rows have no `appointment_id` (or have a soft-deleted one); the field legitimately stays null.

#### `DailyServiceEntry` model (updated `$fillable`)

```php
protected $fillable = [
    'organization_id', 'customer_id', 'professional_id', 'service_id',
    'cash_register_id', 'appointment_id',
    'original_appointment_price', // new
    'service_date', 'gross_amount', 'professional_percentage',
    'professional_amount', 'salon_amount',
    'payment_status', 'payment_method', 'notes',
];
```

No new relations; `appointment()` already exists at `app/Models/DailyServiceEntry.php:61-64`.

### API Endpoints

#### `POST /api/daily-service-entries` (extended)

**Request body** (additions in **bold**):

```json
{
  "customer_id": 1,
  "professional_id": 1,
  "service_id": 1,
  "appointment_id": 42,                       // NEW: optional
  "service_date": "2026-06-11",
  "gross_amount": 100.00,
  "professional_percentage": 40.00,
  "payment_status": "paid",
  "payment_method": "pix",
  "notes": "Cliente pediu hidratação extra"
}
```

**New validation rules** (inline, added to existing `$request->validate(...)` in `store()`):

```php
'appointment_id' => [
    'nullable',
    'integer',
    'exists:appointments,id,organization_id,' . TenantManager::getTenantId(),
],
```

After validation, in the controller body (after `$validated = $request->validate(...)`):

```php
if (!empty($validated['appointment_id'])) {
    $appointment = Appointment::findOrFail($validated['appointment_id']);
    if ($appointment->status !== 'completed') {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'appointment_id' => ['Apenas agendamentos concluídos podem gerar lançamento.'],
        ]);
    }
    $validated['original_appointment_price'] = $appointment->service_price;
}
```

**Response 201** (unchanged shape, but entry now has `appointment_id` and possibly `original_appointment_price`):

```json
{
  "id": 123,
  "organization_id": 1,
  "customer_id": 5,
  "professional_id": 2,
  "service_id": 7,
  "appointment_id": 42,
  "cash_register_id": 3,
  "original_appointment_price": 100.00,
  "gross_amount": 100.00,
  "professional_percentage": 40.00,
  "professional_amount": 40.00,
  "salon_amount": 60.00,
  "payment_status": "paid",
  "payment_method": "pix",
  "notes": null,
  "service_date": "2026-06-11",
  "created_at": "2026-06-11T15:30:00.000000Z",
  "updated_at": "2026-06-11T15:30:00.000000Z",
  "customer": { "id": 5, "name": "Maria Silva" },
  "professional": { "id": 2, "name": "João Santos" },
  "service": { "id": 7, "name": "Corte Feminino", "price": 100.00 },
  "package_suggestion": null
}
```

**Response 422** (new case — `appointment_id` not in `completed` status):

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "appointment_id": ["Apenas agendamentos concluídos podem gerar lançamento."]
  }
}
```

**Response 422** (existing — caixa fechado):

```json
{
  "message": "Não há caixa aberto. Abra o caixa primeiro.",
  "errors": { "cash_register": ["Não há caixa aberto"] },
  "cash_register_state": { "state": "closed" }
}
```

#### `GET /api/cash-registers/open` (no change)

Reused by the modal to read current state on mount. Response shape unchanged. Implementation in `CashRegisterController::open`.

#### `GET /api/services?active=true` (no change)

Reused — `services` list is already loaded by `Appointments.vue` in `fetchRelatedData()` and passed as a prop to the modal.

#### `PUT /api/appointments/{id}` (no change)

Reused — when admin marks an appointment as `completed` via the existing "Finalizar" button, no new behavior is needed. The "Finalize and Charge" button only appears **after** status is `completed`.

### Frontend Components

#### `FinalizeAndChargeModal.vue`

**Props:**
- `appointment: Appointment` (required)
- `services: Service[]` (required, already loaded by parent)
- `professionals: Professional[]` (required, already loaded by parent)
- `customers: Customer[]` (required, already loaded by parent)
- `cashRegisterState: CashRegisterState` (required, from `useCashRegisterStatus`)

**Emits:**
- `saved(entry: DailyServiceEntry)` — fired after backend 201 response
- `close()` — fired on X button, backdrop click, or successful close

**Internal state (reactive):**
- `form.service_id` (number, default = `appointment.service_id`)
- `form.gross_amount` (number, default = `appointment.service_price`)
- `form.professional_percentage` (number, default = `appointment.professional_percentage`)
- `form.payment_status` ('paid' | 'pending', default = 'paid')
- `form.payment_method` ('cash' | 'pix' | 'card' | 'mixed', default = 'pix')
- `form.notes` (string, default = '')
- `errors: Record<string, string[]>`
- `loading: boolean`
- `savedEntry: DailyServiceEntry | null` (triggers success sub-modal)
- `savingAsPending: boolean` (true when user clicked "Salvar como Pendente" after caixa fechado banner)

**Computed:**
- `professionalAmount = computed(() => round(form.gross_amount * form.professional_percentage / 100, 2))`
- `salonAmount = computed(() => form.gross_amount - professionalAmount.value)`
- `isPaidBlockedByCash = computed(() => form.payment_status === 'paid' && props.cashRegisterState.state !== 'open')`
- `canSubmit = computed(() => !loading.value && !isPaidBlockedByCash.value && form.gross_amount > 0)`

**Watchers:**
- `watch(() => form.service_id, (newId) => recalculateFromService(newId))`

**Methods:**
- `recalculateFromService(serviceId: number)`: finds the `Service` in `props.services`, sets `form.gross_amount` and `form.professional_percentage` from it. Recalculations cascade via computed.
- `submit()`: builds payload, calls `api.post('/daily-service-entries', payload)`, on success emits `saved` and shows success sub-modal, on 422 sets `errors` and (if `cash_register_state` is present) calls `recordFailure(...)` to sync the global state.
- `saveAsPending()`: sets `form.payment_status = 'pending'` and calls `submit()`.

**Sub-modal (success):** inline within the same component (v-if on `savedEntry`), showing client + service + amount + payment method, with two buttons: "Reagendar Cliente" (emits `close`; Phase 2 will route to a new appointment form) and "Fechar" (emits `close`).

#### `Appointments.vue` (modifications)

- New ref `showFinalizeModal: boolean` and `finalizeTargetAppointment: Appointment | null`.
- New button in the action buttons block (line ~437), rendered only when `appointment.status === 'completed'`:
  ```vue
  <button
    v-if="appointment.status === 'completed' && !appointment.daily_service_entry_id"
    @click="openFinalizeModal(appointment)"
    class="..."
  >
    <PhCurrencyDollar /> Finalizar e Cobrar
  </button>
  ```
  (The `!appointment.daily_service_entry_id` check requires the appointment to expose whether a launch was already created; see Open Question 1.)
- New "Lançamento gerado" badge rendered when `appointment.daily_service_entry_id` is truthy, with `PhCheckCircle` icon, tooltip, and `@click` to open the launch in a new tab.
- Template addition: `<FinalizeAndChargeModal v-if="showFinalizeModal" :appointment="finalizeTargetAppointment" :services="services" :professionals="professionals" :customers="customers" :cashRegisterState="cashRegisterState" @saved="onEntrySaved" @close="closeFinalizeModal" />`
- New handler `onEntrySaved(entry)`: calls `fetchAppointments()` to refresh; the new badge appears because the appointment now has `daily_service_entry_id` populated.

## Integration Points

This feature has **no external system integrations** (no payment gateway, no SMS/email provider, no third-party API). It operates entirely within the existing Laravel + Inertia + Vue stack.

Internal integration points:

- **`useCashRegisterStatus` composable**: reused for the modal's banner; no changes.
- **`DailyServiceEntry` policy**: existing; no changes.
- **`Appointment` event `AppointmentStatusUpdated`**: existing; not consumed in this feature (Phase 2 candidate for cross-tab invalidation).
- **Soft-delete on `Appointment`**: when a soft-deleted appointment is referenced via `appointment_id` in a launch, the `exists:` validation will fail (because `exists:` ignores soft-deleted by default in Laravel; verify in implementation). Mitigation: the `exists:` rule with explicit scoping already handles this correctly.

## Impact Analysis

| Component | Impact Type | Description and Risk | Required Action |
|---|---|---|---|
| `daily_service_entries` table | Modified | New nullable column `original_appointment_price` (decimal 10,2). Low risk: nullable, no default, no backfill. | Add migration in same release |
| `DailyServiceEntry` model | Modified | Add `original_appointment_price` to `$fillable`. Low risk. | Update fillable array |
| `DailyServiceEntryController::store` | Modified | Validate `appointment_id`; persist `original_appointment_price`; wrap `expected_amount` adjustment in `DB::transaction` + `lockForUpdate`. Medium risk: changes critical path. | Update logic; add helper method |
| `DailyServiceEntryController::destroy` | Modified | Wrap `expected_amount` adjustment in `DB::transaction` + `lockForUpdate`. Low risk: existing logic preserved. | Update logic; reuse helper |
| `DailyServiceEntryController::update` | Not modified | Out of scope (bug latent but not blocking). | Document as tech debt |
| `DailyServiceEntryController::index/show` | Not modified | No change in output shape; `original_appointment_price` will be returned automatically once added to model. | None |
| `tests/Feature/Api/DailyEntryApiTest` | Modified | 3 existing tests touching `expected_amount` need review; +5 new tests for appointment_id validation, original_appointment_price, atomic adjustment, etc. | Update test set |
| `database/factories/DailyServiceEntryFactory.php` | Modified | Add `original_appointment_price` to definition; add `paid()` and `pending()` named states. | Update factory |
| `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` | New | Standalone Vue 3 component, ~250 lines. | Create file |
| `resources/js/Pages/Appointments.vue` | Modified | Add "Finalizar e Cobrar" button, "Lançamento gerado" badge, modal mount, `onEntrySaved` handler. Estimated +60 lines. | Update component |
| `resources/js/types/` | New types (if missing) | TypeScript types for `Appointment`, `Service`, `DailyServiceEntry`, `CashRegisterState` may need to be added or extended. Low risk if types already exist. | Verify and add |
| `daily_service_entries` indexes | Not modified | No new index needed; `appointment_id` already has an implicit FK index. | None |
| `Appointment` model | Not modified | No new relation needed; the inverse `hasOne(DailyServiceEntry)` would be nice for the badge but is not required (the badge can be derived from `exists(daily_service_entries where appointment_id = ...)`). | Optional: add relation in Phase 2 |
| API documentation / OpenAPI | Modified (if maintained) | Document new optional `appointment_id` field and `original_appointment_price` response field. | Update docs if they exist |

## Testing Approach

### Unit Tests

**Backend unit tests** (PHPUnit feature tests, not pure unit):

- `test_store_with_appointment_id_persists_appointment_id_and_original_price`
  - Setup: appointment with `service_price=100`, `status=completed`.
  - Action: `POST /api/daily-service-entries` with `appointment_id`.
  - Assert: response 201; `assertDatabaseHas('daily_service_entries', ['appointment_id' => $id, 'original_appointment_price' => '100.00'])`.
- `test_store_with_appointment_id_calculates_original_price_from_appointment_service_price`
  - Same setup; verify `original_appointment_price` equals the `appointment.service_price` snapshot, **not** the `service.price` at the moment of the request (defends against drift if `Service.price` changes between appointment creation and checkout).
- `test_store_rejects_appointment_id_with_status_scheduled`
  - Action: send `appointment_id` where the appointment has `status='scheduled'`.
  - Assert: 422 with `errors.appointment_id`.
- `test_store_rejects_appointment_id_with_status_confirmed_in_progress_cancelled_no_show`
  - Parametrized: 5 status values that are not `completed`. All should yield 422.
- `test_store_rejects_appointment_id_from_other_organization`
  - Setup: appointment in org A, user in org B.
  - Action: POST with that `appointment_id`.
  - Assert: 422 (the `exists:appointments,id,organization_id,TenantManager::getTenantId()` rule catches it).
- `test_store_without_appointment_id_still_works` (regression)
  - Action: POST without `appointment_id`.
  - Assert: 201; `original_appointment_price` is null.
- `test_store_paid_entry_atomic_expected_amount_adjustment`
  - Setup: `CashRegister::factory()->openToday()` with `expected_amount=0`.
  - Action: dispatch two `POST /api/daily-service-entries` requests "in parallel" (PHPUnit can't truly parallelize; simulate with two `DB::transaction` calls in a single test that asserts `lockForUpdate` is acquired by inspecting query log or by using a `beforeCommit` listener).
  - Assert: final `expected_amount` equals sum of two `salon_amount`s, never overwritten.
- `test_destroy_paid_entry_atomic_expected_amount_decrement`
  - Setup: cash register with `expected_amount=100`, one paid entry with `salon_amount=60`.
  - Action: `DELETE /api/daily-service-entries/{id}`.
  - Assert: `expected_amount` becomes `40.00`; second concurrent DELETE on the same entry yields 404 (race resolved correctly).

**Frontend unit/smoke tests** (Vitest + Vue Test Utils):

- `test_finalize_modal_renders_with_appointment_data`
  - Mount with a fixture appointment; assert form fields are pre-populated.
- `test_finalize_modal_recalculates_on_service_change`
  - Change `form.service_id`; assert `form.gross_amount` and `form.professional_percentage` updated from `props.services`.
- `test_finalize_modal_shows_cash_banner_when_closed`
  - Mount with `cashRegisterState = { state: 'closed' }`; assert banner visible and "Confirmar" disabled while `payment_status=paid`.

### Integration Tests

- `test_complete_flow_from_completed_appointment_to_paid_entry`
  - Setup: create appointment, mark as `completed` via `PUT /api/appointments/{id}`.
  - Action: `POST /api/daily-service-entries` with `appointment_id` and `payment_status=paid` (cash open).
  - Assert: 201; appointment now has one launch; cash register `expected_amount` updated; launch has `original_appointment_price`.
- `test_complete_flow_with_caja_fechado_creates_pending_entry`
  - Same setup but with cash closed and `payment_status=pending`.
  - Assert: 201; `cash_register_id` is null; `expected_amount` not affected.
- `test_tenant_isolation_blocks_cross_org_appointment_checkout`
  - Setup: org A with appointment, org B with user.
  - Action: org B user POSTs to org A's appointment_id.
  - Assert: 422 (caught by `exists:` rule with organization scope).

### Test Data Requirements

- `CashRegisterFactory::openToday()` (existing) — ensures `open_date = currentBusinessDay()`.
- New `DailyServiceEntryFactory::paid()` and `::pending()` named states.
- New `AppointmentFactory::completed()` named state.
- Existing `OrganizationFactory`, `CustomerFactory`, `ProfessionalFactory`, `ServiceFactory` (no changes needed).

## Development Sequencing

### Build Order

1. **Migration: add `original_appointment_price` to `daily_service_entries`** — no dependencies. Sets the stage for backend changes.
2. **Update `DailyServiceEntry` model `$fillable`** — depends on step 1. Adds the new field to the whitelist.
3. **Update `DailyServiceEntryFactory` (definition + add `paid()`/`pending()` states)** — depends on step 2. Enables test fixtures.
4. **Add `AppointmentFactory::completed()` state** — no dependencies. Enables test fixtures.
5. **Backend: extend `DailyServiceEntryController::store` validation + persistence + atomic adjustment** — depends on steps 1, 2, 3. Implements the core server logic.
6. **Backend: wrap `destroy` adjustment in `DB::transaction` + `lockForUpdate`** — depends on step 2 only. Can technically be done in parallel with step 5, but logically it shares the new helper.
7. **Backend: feature tests for the new validation and atomic adjustment** — depends on steps 3, 4, 5, 6. Validates the backend.
8. **Frontend: create `FinalizeAndChargeModal.vue` standalone component** — depends on step 7 (so backend contracts are locked). Reuses existing composables and types.
9. **Frontend: smoke test for the modal** — depends on step 8. Lightweight mount test.
10. **Frontend: integrate modal into `Appointments.vue` (button, badge, mount, handlers)** — depends on step 8.
11. **End-to-end: run full test suite + manual smoke in browser** — depends on all previous steps. Final validation.

### Technical Dependencies

- **No new package dependencies.** This feature is implemented entirely with the existing Laravel 13 + Vue 3 + Inertia + Tailwind stack. No new Composer or npm packages required.
- **No infrastructure dependencies.** The fix to `expected_amount` adjustment uses the same MySQL/SQLite transaction semantics already in use.
- **Team dependencies:** none blocking. One developer can carry steps 1–11 in a single 4-week sprint.
- **Blocking constraint:** the new `appointment_id` field must be persisted by the controller (step 5) before the modal can be tested end-to-end (step 11). This is reflected in the build order.

## Monitoring and Observability

### Log Events

- **`security.channel: cash_register.write_blocked`** — already logged by `DailyServiceEntryController::store` and `update` when a `paid` entry is attempted with no open cash register. No change.
- **New structured info log on successful creation from appointment:** add a single `Log::info('daily_service_entry.created_from_appointment', [...])` call after `DB::transaction` commits. Fields: `entry_id`, `appointment_id`, `actor_id`, `organization_id`, `original_appointment_price`, `gross_amount`, `payment_status`. Useful for adoption metrics and post-launch analysis.
  - **Channel:** default `daily` log (not `security` — this is a business event, not a security event).
  - **Rationale:** the metric "≥90% of completed appointments generate a launch within 24h" requires counting `entry_id` with non-null `appointment_id` against `appointments` with `status=completed` and no launch — this log makes that calculation straightforward in any log aggregator without needing DB joins.

### Metrics to Track

- **Launches per appointment completed** (adoption): `count(daily_service_entries where appointment_id is not null) / count(appointments where status=completed and date = today)`. Target: ≥0.9 within 24h.
- **Time-to-checkout** (efficiency): `avg(launch.created_at - appointment.updated_at) for launches where appointment_id is not null`. Target: ≤2 minutes median.
- **Divergência de valor** (audit): `count(*) where original_appointment_price <> gross_amount`. Track weekly. High values signal either price drift in `Service` (expected, low %) or admin policy issues.
- **Modal abandonment rate** (UX health): would require client-side telemetry; out of scope for MVP. Track via qualitative feedback in support channel.
- **Error rate on `POST /api/daily-service-entries`** (stability): existing log + 4xx/5xx ratio. Target: 422 ≤ 5%, 5xx ≤ 0.5%.

### Alerting

- **5xx on `POST /api/daily-service-entries` > 1% in 10 minutes** — page on-call. (Existing alert for the endpoint, unchanged.)
- **`cash_register.write_blocked` rate > 20/min** — flag in dashboard, no page. Indicates systemic cash-register hygiene issue.
- **Daily adoption < 50% by day 14** — manual review by product owner. Indicates UX friction not caught in QA.

## Technical Considerations

### Key Decisions

| Decision | Rationale | Trade-off | Alternatives Rejected |
|---|---|---|---|
| Extend `POST /api/daily-service-entries` with optional `appointment_id` | Zero code duplication for caixa validation, `expected_amount` adjustment, commission recalc | Endpoint semantics slightly muddied (avulso vs from-appointment) | (a) Create `POST /api/appointments/{id}/checkout`: 70% code duplication; (b) Create `StoreDailyServiceEntryRequest` refactor: out of MVP scope |
| Fix `expected_amount` race condition with `DB::transaction` + `lockForUpdate` | Pre-existing bug; small fix (~10 lines); matches existing pattern in `CashRegisterController::update` | Adds transactional overhead (negligible); requires updating 3 existing tests | (a) Leave as-is: tech debt; (b) Create `CashRegisterLedger` service: YAGNI for 2 callers |
| Add `original_appointment_price` column | Auditing divergence between contracted and launched value | +1 migration, 1 column duplication conceptually | (a) JOIN with `appointments` on demand: risks losing history on soft-delete; (b) Computed accessor: N+1 problem |
| Frontend recalculates in real time on `service_id` change | Zero latency, data already in memory | Stale data if `Service` changed in another tab | (a) Backend `GET /services/{id}` round-trip: latency; (b) Backend is source of truth: violates "tudo editável" PRD decision |
| `FinalizeAndChargeModal.vue` as standalone component in `Components/Checkout/` subfolder | `Appointments.vue` already 543 lines; future reusability | +1 folder structure precedent | (a) Inline in `Appointments.vue`: 700-line page; (b) Use `DialogModal`: pattern mismatch with project |
| Smoke test only for the Vue modal | Project has no existing Vue component tests; setting up full coverage is out of scope | UI regressions in modal may not be caught automatically | (a) Full Vitest coverage: 4x test count, mostly duplicating API tests; (c) No Vue tests: regression risk |

### Known Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| `AppointmentController::update` allows editing `service_id` after `completed` status, causing `original_appointment_price` to drift from the launch's `gross_amount` | Low | Medium | Documented behavior; `original_appointment_price` is intentionally a snapshot at launch time, not a live link |
| Soft-deleted `Appointment` is referenced via `appointment_id` in a launch (admin deletes the appointment after checkout) | Low | Low | `exists:` rule ignores soft-deleted rows in Laravel; the launch becomes orphaned by `appointment_id` (still has `customer_id`, `professional_id`, etc., so reports still work). Phase 2: add `withTrashed()` rule for explicit reactivation. |
| `useCashRegisterStatus` singleton state goes stale if admin opens caixa in another tab | Medium | Low | Existing 422 path catches it on submit; the modal also calls `refresh()` on mount. Acceptable for MVP. |
| Migration `add_original_appointment_price` runs against a large `daily_service_entries` table in production | Low | Low | Adding a nullable column with no default is a metadata-only operation in MySQL 8+ and instant in SQLite; no downtime expected. |
| Tests that depend on `useApi` mocking break if the project upgrades Axios | Low | Low | All tests use the same `useApi` interface; if a refactor happens, tests surface immediately. |
| The new "Finalizar e Cobrar" button is missed by admin who habitually clicks only "Finalizar" | High | Medium | (a) Tooltip on first use; (b) "Lançamento gerado" badge on completed appointments with no launch gives persistent visual cue; (c) Phase 2 alert for "completed > 24h sem launch" |
| The 3 existing tests touching `expected_amount` break after `lockForUpdate` refactor | Medium | Low | Run tests after step 6; adjust fixtures if needed; if `CashRegisterFactory::openToday()` is used, the lock should be transparent |
| `Appointments.vue` exposes whether a launch exists for the badge via either a new column on `Appointment` or a new endpoint, adding one more API call per refresh | Medium | Low | Phase 2: add `daily_service_entry_id` (nullable FK) to `appointments` table for eager loading. MVP: use existing `daily_service_entries.appointment_id` indexed by `organization_id, appointment_id` — N+1 risk is real for a day with many appointments. Mitigation: eager load in `AppointmentController::index` (see Open Question 1) |

## Architecture Decision Records

- [ADR-001: Abordagem de UX para "Finalizar e Cobrar" a partir da agenda](adrs/adr-001.md) — Botão dedicado ao lado do "Finalizar" no card do agendamento concluído; modal pré-preenchido, totalmente editável, com status padrão "Pago" e tratamento explícito de caixa fechado.
- [ADR-002: Validação no endpoint existente (não novo endpoint de checkout)](adrs/adr-002.md) — Estender `POST /api/daily-service-entries` com `appointment_id` opcional em vez de criar `POST /api/appointments/{id}/checkout`; zero duplicação de lógica de caixa.
- [ADR-003: Correção de race condition no ajuste de `expected_amount` via `DB::transaction` + `lockForUpdate`](adrs/adr-003.md) — Aproveitar o trabalho para corrigir bug latente em `DailyServiceEntryController::store` e `destroy`; pattern match com `CashRegisterController::update` (linhas 76-97).
- [ADR-004: Recálculo de valor/comissão no frontend em tempo real](adrs/adr-004.md) — Watcher em `form.service_id` recalcula `gross_amount` e `professional_percentage` a partir de `props.services` (já em memória).
- [ADR-005: Componente `FinalizeAndChargeModal.vue` standalone em subpasta `Components/Checkout/`](adrs/adr-005.md) — Isolar modal em arquivo próprio; `Appointments.vue` não cresce além do necessário; reusabilidade futura viável.
- [ADR-006: Coluna `original_appointment_price` para auditoria de divergência](adrs/adr-006.md) — Snapshot de `appointments.service_price` no momento do checkout; permite relatórios de divergência e auditoria.

## Open Questions

1. **Como o `Appointments.vue` sabe se um agendamento já tem lançamento (para mostrar/esconder o botão e exibir o badge)?** Três opções:
   - (a) Adicionar `daily_service_entry_id` nullable (FK) em `appointments` — eager load na `index()`. **Recomendado**: O(1) na listagem, simples. Requer migration.
   - (b) Subquery na `index()` que faz `EXISTS (SELECT 1 FROM daily_service_entries WHERE appointment_id = appointments.id)`. Sem schema change, mas pesado.
   - (c) Frontend faz request extra por agendamento na primeira renderização. N+1 problem.
   - **Recomendação para o TechSpec**: opção (a). Adicionar à lista de migrations da feature.

2. **Cache do estado de caixa no front (`useCashRegisterStatus`): 30s é suficiente?** O singleton já existe; o `recordFailure()` em 422 já sincroniza. Aceitável no MVP.

3. **Criar listener para `AppointmentStatusUpdated` que invalida o cache de `useCashRegisterStatus` quando um agendamento é finalizado?** Fora do escopo do MVP. A abertura do modal já chama `refresh()`. Phase 2.

4. **`StoreDailyServiceEntryRequest` refactor para PT-BR** (substituir validação inline)? Tech debt documentado; fora do MVP. Phase 2.

5. **Bug no `DailyServiceEntryController::update` que NÃO recalcula `expected_amount` ao mudar `gross_amount` em entry paid** — confirmado na exploração. Fora do escopo do MVP; documentado como tech debt. Phase 2.

6. **Migration faltante para `package_purchase_id` e `package_session_used` em `daily_service_entries`** — campos estão no `$fillable` mas não na migration original. Confirmar se a migration foi feita em outro momento (checar `database/migrations/`) antes de criar migrations novas; se faltar, adicionar na mesma release.

7. **`DailyEntries.vue` está com bug `/api/api/...`** (duplo prefix, já que `useApi.js` define `baseURL: '/api'`). Não bloqueia a feature, mas deve ser corrigido em uma PR separada antes do release para evitar confusão. **Recomendação**: incluir como tarefa opcional no mesmo PR se for trivial (1 linha de find/replace).

8. **Smoke test do modal usa Vitest — projeto tem configuração de teste Vue?** Confirmar em `package.json` (script `test`, presença de `@vue/test-utils` e `vitest`); se não tiver, decidir entre: (a) incluir setup mínimo como parte da feature, (b) pular smoke test e confiar em testes manuais + feature tests de API. **Recomendação**: pular no MVP; documentar; adicionar Vitest como tarefa de tech debt no backlog.
