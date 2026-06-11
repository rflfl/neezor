---
provider: manual
pr:
round: 2
round_created_at: 2026-06-11T03:08:03Z
status: resolved
file: tests/Feature/Api/DailyEntryApiTest.php
line: 294
severity: low
author: claude-code
provider_ref:
---

# Issue 002: New test repeats factory defaults and factory-derived values in overrides

## Review Comment

The new `test_lancamentos_page_lists_entries_for_selected_date` test (line 290-313) passes eleven explicit overrides to the factory, several of which duplicate what the factory would already produce for the same input:

```php
DailyServiceEntry::factory()->count(3)->create([
    'customer_id' => $this->customer->id,
    'professional_id' => $this->professional->id,
    'service_id' => $this->service->id,
    'cash_register_id' => null,           // factory default when payment_status='pending'
    'service_date' => $today,
    'gross_amount' => 100,
    'professional_percentage' => 40,
    'professional_amount' => 40,          // factory computes this from gross + percentage
    'salon_amount' => 60,                 // factory computes this from gross + percentage
    'payment_status' => 'pending',
    'payment_method' => null,             // factory default when payment_status='pending'
    'notes' => null,                      // factory uses 20% optional; not deterministic
]);
```

`DailyServiceEntryFactory::definition()` (lines 17-40) sets `cash_register_id = null` and `payment_method = null` whenever `payment_status === 'pending'`, and computes `professional_amount` and `salon_amount` from the random `gross_amount` and `professional_percentage` (lines 21-22). With the test's `gross_amount = 100` and `professional_percentage = 40`, the factory would produce `professional_amount = 40` and `salon_amount = 60` automatically — so the explicit `professional_amount` and `salon_amount` overrides are not just redundant, they hide the derivation. A future contributor who changes `gross_amount` to `200` but forgets to update `professional_amount` would silently create inconsistent test data (factory model says `professional_amount = 80`, but the override forces `40`).

**Fix:** drop the redundant keys and let the factory derive the rest. The only values the test needs to be explicit about are the three foreign keys, the date, and the two numeric inputs the assertion depends on:

```php
DailyServiceEntry::factory()->count(3)->create([
    'customer_id' => $this->customer->id,
    'professional_id' => $this->professional->id,
    'service_id' => $this->service->id,
    'service_date' => $today,
    'gross_amount' => 100,
    'professional_percentage' => 40,
    'payment_status' => 'pending',
]);
```

This keeps the test deterministic, matches the style of the surrounding `test_filters_entries_by_date` (which lets the factory compute amounts), and removes a class of "stale-override" bugs.

## Triage

- Decision: `valid`
- Notes: The factory already derives `professional_amount` (40), `salon_amount` (60), `cash_register_id` (null), `payment_method` (null) from `gross_amount=100`, `professional_percentage=40`, and `payment_status='pending'`. Removing these redundant overrides eliminates stale-override risk (changing `gross_amount` without updating derived values). The `notes => null` override was also unnecessary since no assertion depends on notes. Fixed by dropping 5 redundant keys, matching the style of `test_filters_entries_by_date`.
