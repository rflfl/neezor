# Loyalty Points Program Design

**Spec**: `.specs/features/loyalty-points/spec.md`
**Status**: Draft

---

## Architecture Overview

A new `LoyaltyPointTransaction` ledger table (append-only, same shape philosophy as
`CashTransaction`) is the single source of truth for a customer's balance — the balance itself is
never stored denormalized, it's always `SUM(points)` for that customer, computed on read (same
"compute on the fly" pattern `CustomerController::show()` already uses for its `stats` block since
v0.6.0). All accrual/reversal/redemption/adjustment logic is centralized in one service
(`LoyaltyPointService`) called from `DailyServiceEntryController` (store/update/destroy) and a new
`LoyaltyAdjustmentController`, so the ledger-writing logic exists in exactly one place.

```mermaid
graph TD
    A[DailyServiceEntryController store/update/destroy] --> B[LoyaltyPointService]
    C[LoyaltyAdjustmentController] --> B
    B --> D[LoyaltyPointTransaction ledger]
    E[CustomerController show] -->|SUM points| D
    B --> F[DailyServiceEntry.loyalty_points_earned/redeemed/original_amount]
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `CustomerController::show()` `stats` block pattern | `app/Http/Controllers/Api/CustomerController.php` | Add `loyalty_balance` (and paginated ledger, same pagination style as the v0.6.0 history) to the same response — no new page, extends the existing "Histórico do cliente" section. |
| `original_appointment_price` reference-field pattern | `app/Models/DailyServiceEntry.php` | Directly mirrors the new `original_amount` field: both are "pre-adjustment reference price" fields alongside the actual `gross_amount` used for revenue. |
| `CashTransaction` ledger shape (`type` enum + `amount`/`points` + `created_by`) | `app/Models/CashTransaction.php` | Template for `LoyaltyPointTransaction`'s shape (append-only rows, typed movements, actor tracking). |
| `BelongsToOrganization` trait | `app/Models/Concerns/` | Both new models (`LoyaltyPointTransaction`) and the `organizations` column additions rely on existing tenant scoping — no new scoping mechanism needed. |
| `Settings.vue` tab structure | `resources/js/Pages/Settings.vue` | Add a new "Fidelização" tab (admin-only) for the enable toggle + ratio input, following the existing profile/security tab pattern in the same file. |
| Reports formulas (`revenue = SUM(gross_amount)`, `profit = revenue - commission - expenses`) | `app/Http/Controllers/Api/ReportsController.php` | Zero changes needed — confirmed decision: `gross_amount` becomes the net amount, so every existing aggregate stays correct automatically (see Tech Decisions). |

### Integration Points

| System | Integration Method |
| --- | --- |
| `DailyServiceEntryController::store()` | After creating the entry, if org has loyalty enabled and `payment_status === 'paid'`, call `LoyaltyPointService::earn()`. If `loyalty_points_redeemed` was requested, call `LoyaltyPointService::redeem()` before persisting `gross_amount`/`professional_amount` (redemption changes the price the commission math uses). |
| `DailyServiceEntryController::update()` | Compare old vs new `payment_status`/`gross_amount` to decide: earn (pending→paid), reverse (paid→pending), or adjust-delta (paid→paid with amount change). All three delegate to `LoyaltyPointService`. |
| `DailyServiceEntryController::destroy()` | Before soft-deleting, call `LoyaltyPointService::reverseForEntry($entry)` — reverses both earned and redeemed points for that entry in one call (LOYALTY-03 + LOYALTY-07 share the same reversal primitive). |
| `CustomerController::show()` | Add `loyalty_balance` (int, `SUM(points)` for the customer) to the existing `stats` array; add a paginated `loyalty_history` block alongside the existing `appointments`/`daily_service_entries` pagination (same `?page=` convention). |
| New `LoyaltyAdjustmentController@store` | `POST /api/customers/{customer}/loyalty-adjustments` — admin-only (Policy check mirrors `CustomerPolicy`'s admin gate), validates `points` (non-zero integer) + `reason` (required string), calls `LoyaltyPointService::adjust()`. |
| New `OrganizationLoyaltySettingsController` | `GET/PUT /api/organization/loyalty-settings` — admin-only, reads/writes the two new `organizations` columns. |

---

## Components

### `LoyaltyPointService`

- **Purpose**: Single place that writes to the ledger and keeps `DailyServiceEntry`'s
  loyalty-related columns in sync. No controller ever inserts a `LoyaltyPointTransaction` row
  directly.
- **Location**: `app/Services/LoyaltyPointService.php`
- **Interfaces**:
  - `earn(DailyServiceEntry $entry): void` — credits `floor($entry->gross_amount * $ratio)` points,
    sets `$entry->loyalty_points_earned`, writes a `type=earn` ledger row.
  - `reverseForEntry(DailyServiceEntry $entry): void` — writes offsetting ledger rows for whatever
    that entry currently holds in `loyalty_points_earned` (if any, as `type=reversal`) and
    `loyalty_points_redeemed` (if any, as `type=refund`). Idempotent-safe: does nothing for values
    already at 0/null.
  - `adjustEarnedDelta(DailyServiceEntry $entry, int $newGrossAmountBasedPoints): void` — writes a
    `type=adjustment` ledger row for the difference and updates `loyalty_points_earned`.
  - `redeem(DailyServiceEntry $entry, int $points): void` — validates against current balance,
    sets `original_amount` = current `gross_amount`, reduces `gross_amount` by
    `$points / $ratio`, sets `loyalty_points_redeemed`, writes a `type=redeem` ledger row (negative
    points).
  - `adjust(Customer $customer, int $points, string $reason, User $actor): void` — validates
    balance won't go negative, writes a `type=adjustment` ledger row (manual, no
    `daily_service_entry_id`).
  - `balanceFor(Customer $customer): int` — `SUM(points)` for the customer, 0 if no rows.
- **Dependencies**: `Organization` (for `loyalty_enabled`/`loyalty_points_per_currency_unit`),
  `TenantManager::getCurrentTenant()`.
- **Reuses**: `BelongsToOrganization` global scope already filters the ledger query by tenant.

### `LoyaltyPointTransaction` (new model)

- **Purpose**: Append-only ledger row — one per point movement, never updated or deleted (soft
  deletes not needed since rows are immutable facts, not toggleable state).
- **Location**: `app/Models/LoyaltyPointTransaction.php`
- **Interfaces**: standard Eloquent model, `customer()`, `dailyServiceEntry()` (nullable, only for
  `earn`/`redeem`/`reversal`/`refund` types), `actor()` (nullable `User`, only for `adjustment`).
- **Dependencies**: `Customer`, `DailyServiceEntry`, `User`.
- **Reuses**: `BelongsToOrganization` trait, same as every other business model.

### `LoyaltyAdjustmentController`

- **Purpose**: Thin HTTP layer for manual adjustments (LOYALTY-09/10).
- **Location**: `app/Http/Controllers/Api/LoyaltyAdjustmentController.php`
- **Interfaces**: `store(Request $request, Customer $customer)` → delegates to
  `LoyaltyPointService::adjust()`.
- **Dependencies**: `LoyaltyPointService`, a Form Request (`AdjustLoyaltyPointsRequest`) validating
  `points: required|integer|not_in:0` and `reason: required|string|max:500`.
- **Reuses**: `CustomerPolicy`'s existing admin-gate pattern for authorization.

### `OrganizationLoyaltySettingsController`

- **Purpose**: Read/write the two new `organizations` columns.
- **Location**: `app/Http/Controllers/Api/OrganizationLoyaltySettingsController.php`
- **Interfaces**: `show()`, `update(Request $request)` — validates `enabled: boolean`,
  `points_per_currency_unit: numeric|min:0.01|max:100`.
- **Dependencies**: `TenantManager::getCurrentTenant()`.
- **Reuses**: Same admin-only authorization pattern as `ProfessionalController`'s admin-gated
  fields.

---

## Data Models

### `organizations` (2 new columns, additive migration)

```
organizations
  ...(existing columns unchanged)...
+ loyalty_enabled                    boolean, default false
+ loyalty_points_per_currency_unit   decimal(6,2), default 1.00
```

### `daily_service_entries` (4 new nullable columns, additive migration)

```
daily_service_entries
  ...(existing columns unchanged, gross_amount's MEANING changes — see Tech Decisions)...
+ original_amount           decimal(10,2) nullable  -- pre-discount price, set only when points were redeemed
+ loyalty_points_earned     integer nullable        -- snapshot, persisted at entry time (mirrors professional_amount's "persist, don't recompute" rule)
+ loyalty_points_redeemed   integer nullable        -- points spent to fund this entry's discount
+ loyalty_discount_amount   decimal(10,2) nullable  -- original_amount - gross_amount, stored for display even though derivable
```

### `loyalty_point_transactions` (new table)

```
loyalty_point_transactions
  id
  organization_id       FK, BelongsToOrganization
  customer_id           FK → customers
  daily_service_entry_id FK → daily_service_entries, nullable (null for manual adjustments)
  actor_id              FK → users, nullable (null for system-generated earn/reversal/refund rows)
  type                  string: earn | redeem | reversal | refund | adjustment
  points                integer (positive for earn/refund/positive-adjustment, negative for redeem/reversal/negative-adjustment)
  reason                string, nullable (required at the application layer only for type=adjustment)
  created_at, updated_at
```

**Relationships**: `Customer hasMany LoyaltyPointTransaction`; `DailyServiceEntry hasMany
LoyaltyPointTransaction` (0, 1, or 2 rows: one `earn`, one `redeem`, plus their eventual
`reversal`/`refund` counterparts if the entry is later cancelled).

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
| --- | --- | --- |
| Redeem more points than customer's current balance | `LoyaltyPointService::redeem()` throws `ValidationException` before any write | 422 with a clear message, entry is not created/updated |
| Manual adjustment would take balance negative | `LoyaltyPointService::adjust()` throws `ValidationException` | 422, same pattern |
| Redemption discount would exceed the entry's price (would make `gross_amount` negative) | Capped/rejected — redemption amount in R$ cannot exceed `original_amount` | 422 with a clear message |
| Organization has loyalty disabled but a request still sends `loyalty_points_redeemed` | Silently ignored (treated as if the field wasn't sent) — the UI already hides the redemption input when disabled, so this only matters for direct API calls | No error; simply no discount applied |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
| --- | --- | --- |
| `gross_amount` becomes the net (post-discount) amount instead of adding a separate discount-subtracting step to every report aggregate | Confirmed with user | `ReportsController` sums `gross_amount` as `revenue` in 5+ places (dashboard, chart, top services, PDF, professional performance); making `gross_amount` already-net means zero of those queries need to change, and profit is automatically correct. The trade-off (commission needs a separate `original_amount` base) is cheap — it mirrors the `original_appointment_price` pattern already established in this exact model. |
| Balance computed on read (`SUM` over the ledger), never denormalized | Confirmed via reuse of the `stats` pattern from `CustomerController::show()` | Avoids an entire class of balance-drift bugs (the same reasoning that makes an append-only ledger trustworthy in the first place — a denormalized counter could drift from it over time). |
| One shared reversal primitive (`reverseForEntry`) for both earn-reversal and redeem-refund | Single method, not two | An entry can have earned points, redeemed points, or (after edits) both — a single call that reverses "whatever this entry currently holds" is simpler and safer than requiring callers to know which case applies. |
| `floor()` for points calculation, no rounding up | Confirmed via Edge Cases (0-point entries are fine, no minimum threshold) | Avoids ever crediting more points than the ratio strictly earns — conservative default consistent with money-precision handling elsewhere in the codebase (`round()` used for commission, but that's splitting an exact amount, not creating new value). |

---

## Open Questions for Tasks Phase

- Exact wording/i18n for the new Vue UI (Settings tab, Customer.vue balance display, redemption
  input on the daily-entry form) — not a design-level decision, left for Execute.
- Whether `LoyaltyPointService::adjustEarnedDelta` needs its own dedicated test file or lives
  inside the broader `LoyaltyPointServiceTest` — a Tasks-phase granularity call, not architectural.
