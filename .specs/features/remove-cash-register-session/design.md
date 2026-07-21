# Remove Cash Register Session — Design

**Spec**: `.specs/features/remove-cash-register-session/spec.md`
**Status**: Approved (2026-07-20 — both Open Questions resolved by user, see bottom)

---

## Architecture Overview

The cash-register session (`CashRegister`: open → track `expected_amount` → close/reconcile) is
deleted outright. `CashTransaction` and `DailyServiceEntry` become organization-scoped records with
no session dependency — they can be written any time, gated only by the existing tenant policy
checks (`BelongsToOrganization` + Policy `organization_id` match), same as every other business
model in the app.

```mermaid
graph TD
    subgraph Before
        A1[User marks entry Paid] --> B1{CashRegisterStatus::current}
        B1 -->|not open| C1[422 blocked]
        B1 -->|open| D1[Create entry + adjust expected_amount]
        E1[User creates CashTransaction] --> B1
    end

    subgraph After
        A2[User marks entry Paid] --> D2[Create entry]
        E2[User creates CashTransaction] --> D2
        D2 --> F2[organization_id + created_by only]
    end

    G[GET /api/reports] --> H[DailyServiceEntry totals]
    G --> I[MonthlyExpense totals]
    G --> J["NEW: CashTransaction totals by type"]
```

The `/relatorios` page (`Reports.vue`) already has the shape the spec's "página Financeiro"
needs — tabs (`resumo`/`despesas`/`pagamentos`), inline modal-based CRUD for `MonthlyExpense`. Design
decision: **extend this page with a 4th tab (`transacoes`)** instead of building a parallel
`/financeiro` page from scratch. See Tech Decisions.

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `Reports.vue` tab pattern + `showExpenseModal`/`expenseForm` CRUD | `resources/js/Pages/Reports.vue` | Add a 4th tab `transacoes`, mirror the despesas modal pattern for the transaction quick-create modal (same reactive/`ref` conventions already in the file) |
| `CashTransactions.vue` create-transaction form fields | `resources/js/Pages/CashTransactions.vue` (deleted after) | Copy the form fields (`type`, `payment_method`, `amount`, `description`) into the new inline modal before deleting the file |
| `ReportsController::__invoke` | `app/Http/Controllers/Api/ReportsController.php` | Extend in place — add a `CashTransaction` aggregation block alongside the existing `DailyServiceEntry`/`MonthlyExpense` queries; same `DateRange::parseOrFail` pattern already used |
| `CashTransactionController`/`CashTransactionPolicy`/`StoreCashTransactionRequest`/`UpdateCashTransactionRequest` | `app/Http/Controllers/Api/`, `app/Policies/`, `app/Http/Requests/` | Keep, simplify — remove the cash-register gate, keep everything else (already tenant-scoped via `BelongsToOrganization`, `CashTransactionPolicy` never referenced `CashRegister`) |
| `BelongsToOrganization` trait | `app/Models/Concerns/` | Already applied to `CashTransaction`; no change needed — it's the only scoping mechanism required once the session gate is gone |
| Destructive-migration pattern | `database/migrations/2026_06_22_162445_refactor_multi_session_appointments.php` | Same shape: single migration, `up()` drops columns/tables, `down()` recreates them for rollback (mirrors the Packages refactor precedent, MSESS-ADR-005) |

### Integration Points

| System | Integration Method |
| --- | --- |
| `/api/reports` | Add `cash_transactions` block to the JSON response; no new endpoint |
| `routes/web.php` | `/relatorios` stays the URL (no rename — avoids breaking bookmarks/links); `/caixa` and `/caixa/transacoes/{type}` are deleted (404) |
| `routes/api.php` | Delete `cash-registers` resource + `/cash-registers/open` + `/cash-registers/stale`; `cash-transactions` resource stays, simplified |
| Nav menu | `useNavigation.ts`: remove the "Caixa" item + submenu entirely; "Relatórios" nav label/icon can stay as-is (it now also covers transactions via the new tab) |

---

## Components

### `CashTransactionController` (modified)

- **Purpose**: CRUD for income/expense/withdrawal/supply transactions, no session gate.
- **Location**: `app/Http/Controllers/Api/CashTransactionController.php`
- **Changes**:
  - `store()`: remove the `CashRegisterStatus::current()` check and the `cash_register_id`
    assignment; remove `$this->authorize('update', $cashRegister)` (no `$cashRegister` anymore).
    Just `CashTransaction::create([...$validated, 'created_by' => $request->user()->id])`.
  - `update()`/`destroy()`: remove the `CashRegisterStatus`/`CashRegister::STATE_CLOSED` guard
    block entirely; keep the existing `$this->authorize('update'|'delete', $cashTransaction)` (that
    check alone is sufficient — it already resolves via `BelongsToOrganization`+Policy).
  - Remove `updateCashRegisterExpectedAmount()` private method entirely (no `expected_amount` to
    maintain).
  - `index()`: drop the `cash_register_id` filter branch (the column no longer exists).
  - `show()`: drop `->load('cashRegister')` / `.load(['cashRegister', 'creator'])` → just
    `->load('creator')`.
- **Dependencies**: `StoreCashTransactionRequest`, `UpdateCashTransactionRequest` (unchanged).
- **Reuses**: existing policy/request classes as-is.

### `DailyServiceEntryController` (modified)

- **Purpose**: CRUD for service entries; the "paid" path no longer requires an open register.
- **Location**: `app/Http/Controllers/Api/DailyServiceEntryController.php`
- **Changes**:
  - `store()` (lines ~105–126): delete the entire `if ($validated['payment_status'] === 'paid') { ... }`
    block that checks `CashRegisterStatus::current()`, logs `cash_register.write_blocked`, and sets
    `$validated['cash_register_id']`.
  - `store()` (lines ~138–144): delete the `if ($entry->payment_status === 'paid' && $entry->cash_register_id) { $this->adjustCashRegisterExpectedAmount(...) }` block.
  - `update()` (lines ~217–238): delete the equivalent gate block on the `!$wasPaid && $willBePaid`
    transition.
  - `destroy()` (lines ~250, ~255–261): delete `$cashRegisterId` capture and the
    `adjustCashRegisterExpectedAmount()` call.
  - Delete the `adjustCashRegisterExpectedAmount()` private method (lines ~283–302) entirely.
  - `show()`: drop `cashRegister` from the eager-load list (currently loaded implicitly via the
    model relation — remove alongside the model change below).
- **Dependencies**: unchanged otherwise (`Appointment`, `Log`, `DB::transaction`, etc.).
- **Reuses**: all non-cash-register logic stays untouched (session/percentage math, appointment
  linking, unique-violation handling).

### `ReportsController` (modified)

- **Purpose**: Adds `CashTransaction` totals to the existing financial report payload.
- **Location**: `app/Http/Controllers/Api/ReportsController.php`
- **Changes**:
  - Add a query mirroring the existing `$periodExpenses`/`$periodEntries` pattern:
    ```php
    $cashTransactionTotals = CashTransaction::whereBetween('created_at', [$startDate, $endDate])
        ->selectRaw('type, SUM(amount) as total')
        ->groupBy('type')
        ->pluck('total', 'type');

    $cashIncome = (float) ($cashTransactionTotals['income'] ?? 0);
    $cashExpense = (float) ($cashTransactionTotals['expense'] ?? 0);
    $cashWithdrawal = (float) ($cashTransactionTotals['withdrawal'] ?? 0);
    $cashSupply = (float) ($cashTransactionTotals['supply'] ?? 0);
    ```
  - Fold into the profit calc per FIN-02 AC2 — **needs an explicit business-rule decision**, see
    Open Question below. Placeholder used in this design: profit stays
    `periodRevenue - periodCommission - periodExpenses` (service-entry-driven, unchanged) and the
    new `cash_transactions` block is **informational only** (not folded into `period.profit`) —
    this is the conservative option and matches CLAUDE.md's existing rule #3
    (`Profit = Revenue − Commissions − Expenses`) without redefining "Expenses" to silently include
    ad-hoc withdrawals. **Confirm with user before Tasks** (see Open Questions).
  - Add to the JSON response:
    ```php
    'cash_transactions' => [
        'income' => $cashIncome,
        'expense' => $cashExpense,
        'withdrawal' => $cashWithdrawal,
        'supply' => $cashSupply,
    ],
    ```
  - Remove `use App\Services\CashRegisterStatus;` import (unused after this change — verify no
    other usage remains in this file besides the deleted gate check, if any).
- **Reuses**: `DateRange::parseOrFail`, existing `whereBetween` query style.

### `DashboardController` (modified)

- **Purpose**: Remove the now-nonexistent `open_cash_register` key from the dashboard payload.
- **Location**: `app/Http/Controllers/Api/DashboardController.php`
- **Changes**: remove `'open_cash_register' => CashRegisterStatus::current()` and the
  `CashRegisterStatus` import. **Frontend impact**: any Dashboard.vue code reading
  `open_cash_register` must be removed in the same task (see Dashboard.vue below).

### `Financeiro` tab in `Reports.vue` (new)

- **Purpose**: Quick entry/exit/withdrawal/supply logging without leaving the financial report.
- **Location**: `resources/js/Pages/Reports.vue`
- **Interfaces**:
  - New `activeTab` value `'transacoes'` alongside existing `'resumo' | 'despesas' | 'pagamentos'`.
  - `transactionForm` reactive object (mirrors `expenseForm` pattern): `type`, `payment_method`,
    `amount`, `description`.
  - `showTransactionModal` ref, `openTransactionModal(type: 'income'|'expense'|'withdrawal'|'supply')`.
  - Fetch/list via `useApi().get('/cash-transactions', { params: { start_date, end_date } })`
    reusing the page's existing `startDate`/`endDate` refs.
- **Dependencies**: `useApi` composable (already imported in the file).
- **Reuses**: `expenseForm`/`showExpenseModal` pattern (copy the shape, same reactive idioms), the
  4 transaction-type buttons/labels/colors currently defined in `CashRegister.vue`'s
  `transactionTypeLabels` (lines ~141-142) and `CashTransactions.vue`'s `typeConfig` (lines ~31-35).

---

## Data Models

### Migration: `YYYY_MM_DD_HHMMSS_remove_cash_register_session.php`

```php
public function up(): void
{
    Schema::table('cash_transactions', function (Blueprint $table) {
        $table->dropForeign(['cash_register_id']);
        $table->dropColumn('cash_register_id');
        $table->dropIndex(['organization_id', 'cash_register_id']); // drop if named index blocks column drop
    });

    Schema::table('daily_service_entries', function (Blueprint $table) {
        $table->dropForeign(['cash_register_id']);
        $table->dropColumn('cash_register_id');
    });

    Schema::dropIfExists('cash_registers');
}

public function down(): void
{
    Schema::create('cash_registers', function (Blueprint $table) {
        // mirrors 2026_04_24_023818_create_cash_registers_table.php verbatim
    });

    Schema::table('cash_transactions', function (Blueprint $table) {
        $table->foreignId('cash_register_id')->nullable()->constrained()->cascadeOnDelete();
    });

    Schema::table('daily_service_entries', function (Blueprint $table) {
        $table->foreignId('cash_register_id')->nullable()->constrained()->nullOnDelete();
    });
}
```

**Note for the implementing task**: read the exact column list from
`database/migrations/2026_04_24_023818_create_cash_registers_table.php` before writing `down()` —
don't invent field names. Existing `cash_transactions`/`daily_service_entries` rows are preserved
(only the FK column is dropped) — this satisfies the spec's edge case about not losing transaction
history, while `cash_registers` itself is destructively dropped (decision confirmed by user).

### `CashTransaction` model (modified)

```php
protected $fillable = [
    'created_by',
    'type',
    'payment_method',
    'amount',
    'description',
];
// cashRegister() relation removed entirely
```

### `DailyServiceEntry` model (modified)

```php
protected $fillable = [
    // ... existing fields minus 'cash_register_id'
];
// cashRegister() relation removed entirely
```

### `CashRegister` model — **deleted**

---

## Full Removal List (P2 story, FIN-04)

| Category | Path | Action |
| --- | --- | --- |
| Model | `app/Models/CashRegister.php` | Delete |
| Controller | `app/Http/Controllers/Api/CashRegisterController.php` | Delete |
| Policy | `app/Policies/CashRegisterPolicy.php` | Delete |
| Request | `app/Http/Requests/CloseCashRegisterRequest.php` | Delete |
| Service | `app/Services/CashRegisterStatus.php` | Delete |
| Event | `app/Events/CashRegisterOpened.php`, `app/Events/CashRegisterClosed.php` | Delete |
| Listener | `app/Listeners/SendCashRegisterOpenedNotification.php`, `app/Listeners/SendCashRegisterClosedSummary.php` | Delete |
| Mailable | `app/Mail/CashRegisterOpened.php`, `app/Mail/CashRegisterClosed.php` | Delete |
| View | `resources/views/emails/cash-register/opened.blade.php`, `.../closed.blade.php` | Delete |
| Factory | `database/factories/CashRegisterFactory.php` | Delete |
| Provider wiring | `app/Providers/EventServiceProvider.php` | Remove the two event→listener bindings |
| Provider wiring | `app/Providers/AppServiceProvider.php` | Remove `Gate::policy(CashRegister::class, ...)` |
| Seeder | `database/seeders/DatabaseSeeder.php` | Remove `CashRegister` creation + `cash_register_id` linking logic |
| Factory | `database/factories/CashTransactionFactory.php` | Remove `cash_register_id` from definition |
| Vue page | `resources/js/Pages/CashRegister.vue` | Delete |
| Vue page | `resources/js/Pages/CashTransactions.vue` | Delete (fields migrated into `Reports.vue` tab first) |
| Vue component | `resources/js/Components/CashRegisterStatusBanner.vue` | Delete |
| Vue component | `resources/js/Components/CashRegisterStaleCleanupBanner.vue` | Delete |
| Vue component | `resources/js/Components/CashRegister/CloseCashRegisterModal.vue` | Delete |
| Vue component | `resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue` | Delete |
| Composable | `resources/js/composables/useCashRegisterStatus.ts` | Delete |
| Type | `resources/js/types/cash-register.ts` | Delete |
| Layout | `resources/js/Layouts/AppLayout.vue` | Remove banner mounts + `refresh()` call |
| Composable/nav | `resources/js/composables/useNavigation.ts` | Remove "Caixa" item + submenu |
| Component | `resources/js/Components/Checkout/FinalizeAndChargeModal.vue` | Remove `cashRegisterState` prop, `isPaidBlockedByCash`, blocked-state UI block, "Abrir Caixa" button |
| Page | `resources/js/Pages/DailyEntries.vue` | Remove `useCashRegisterStatus` usage, disable/tooltip logic |
| Page | `resources/js/Pages/Appointments.vue` | Remove `useCashRegisterStatus`/`cashRegisterState` prop plumbing |
| Page | `resources/js/Pages/Dashboard.vue` | Remove "Caixa" quick-link card (or repoint to `/relatorios`), remove `open_cash_register` read |
| Route | `routes/web.php` | Remove `/caixa`, `/caixa/transacoes/{type}` |
| Route | `routes/api.php` | Remove `cash-registers` resource + `/cash-registers/open` + `/cash-registers/stale` |
| Tests | `tests/Feature/Api/CashRegisterApiTest.php`, `CloseCashRegisterRequestTest.php` | Delete |
| Tests | `tests/Unit/Services/CashRegisterStatusTest.php` | Delete |
| Tests | `tests/Feature/Api/CashTransactionTest.php` | Update — remove gate assertions, add "works without any register" cases |
| Tests | `tests/Feature/Api/DailyEntryApiTest.php`, `DailyServiceEntryAppointmentCheckoutTest.php`, `MultiSessionDailyEntryTest.php` | Update — remove "caixa aberto" setup/assertions |
| Tests | `tests/Feature/Api/DashboardApiTest.php`, `ReportsTest.php` | Update — remove `open_cash_register` assertions, add `cash_transactions` block assertions |
| Tests | `tests/Unit/Support/PaymentMethodFactoryTest.php` | Verify relevance — likely no change needed (incidental `payment_method` reuse per exploration) |
| Admin UI | `resources/js/Pages/Admin/Tenants/Show.vue` | No change — `cash_transactions` count display is independent of `CashRegister` |
| Marketing copy | `resources/js/Pages/Welcome.vue` | Optional cleanup, lowest priority — no functional dependency |

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
| --- | --- | --- |
| `CashTransaction` created with invalid `type`/`payment_method` | Existing `StoreCashTransactionRequest` validation (unchanged) | 422 with field errors, same as today |
| Old bookmarked link to `/caixa` or `/caixa/transacoes/sangria` | Route no longer registered | Standard Inertia/Laravel 404 page |
| `GET /api/reports` with a period containing no transactions | `cash_transactions` block returns all-zero values (COALESCE via `?? 0` on `pluck`) | Report renders zeros, no error |
| Rollback (`php artisan migrate:rollback`) after this migration | `down()` recreates `cash_registers` and re-adds nullable FK columns | No data loss on the FK columns (nullable); `cash_registers` rows themselves are gone forever (was already truncated in `up()`) — same accepted trade-off as the Packages refactor |

---

## Tech Decisions

| Decision | Choice | Rationale |
| --- | --- | --- |
| Where does the spec's "página Financeiro" live? | Extend existing `Reports.vue`/`/relatorios` with a 4th tab, instead of a new `/financeiro` route | `Reports.vue` already has the exact tabbed + inline-modal-CRUD shape the spec describes (see `despesas` tab); building a parallel page would duplicate the date-range/report-fetch logic. **Deviates from the spec's literal `/financeiro` route — confirm before Tasks** (Open Question below). |
| Does `cash_transactions` fold into `period.profit`? | No — informational block only, profit formula unchanged | Avoids silently redefining "Expenses" in CLAUDE.md's business rule #3 without an explicit product decision. **Open Question — confirm before Tasks.** |
| Migration: destroy `cash_registers` rows or keep read-only? | Fully destructive (`Schema::dropIfExists`) | Matches the user's explicit decision in Specify (same precedent as Packages refactor, MSESS-ADR-005) |
| `cash_transactions`/`daily_service_entries` existing rows | Preserved — only `cash_register_id` FK column dropped | Rows are legitimate financial history; only the session link is meaningless post-refactor |
| `CashTransactionPolicy`/`StoreCashTransactionRequest` | No changes needed | Verified: neither references `CashRegister` today — tenant scoping via `BelongsToOrganization` was already sufficient |

---

## Open Questions — Resolved (2026-07-20)

1. **Route**: ✅ Confirmed — extend `/relatorios` (`Reports.vue`) with a 4th `transacoes` tab.
   `/financeiro` as a separate page/route is dropped from scope; spec.md's G5/FIN-03 references to
   "página Financeiro" now mean "the transactions tab inside `/relatorios`", not a new URL.
2. **Profit formula**: ✅ Confirmed — informational only. `period.profit` stays
   `periodRevenue - periodCommission - periodExpenses` (service-entry-driven, unchanged); the new
   `cash_transactions` block in the `/api/reports` payload does not affect it.
