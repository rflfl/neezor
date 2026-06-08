---
provider: manual
pr:
round: 2
round_created_at: 2026-06-05T17:17:39Z
status: resolved
file: app/Http/Controllers/Api/CashRegisterController.php
line: 47
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: Two more 'open' string literals remain in CashRegisterController

## Review Comment

Reviews-001 issue_005 fixed the bare `'open'` literal at
`DailyServiceEntryController.php:153` by replacing it with
`CashRegister::STATE_OPEN`. The same pattern in
`app/Http/Controllers/Api/CashRegisterController.php` was missed:

- Line 32: `CashRegister::where('status', 'open')->first()` — a raw query.
- Line 47: `'status' => 'open'` in the `CashRegister::create([...])` call.

The TechSpec and the constants established in task_01 require every status
comparison and every status assignment to use the `CashRegister::STATE_OPEN`
constant. These two lines are the only remaining stragglers in the affected
controllers.

The risk is the same as the original issue_005: if the schema's enum ever
gains a new value, a typo in the bare literal would silently fall through
to the no-match case and either block an open or set the wrong status. Using
the constant makes the comparison and assignment explicit, searchable, and
protected by the static analyzer (any rename of the constant surfaces all
call sites at once).

The fix in `store()` is also tied to issue_001 (replacing the raw query with
the service). When that work lands, the line 32 query disappears, so only
line 47 needs the literal replacement.

Replace both with `CashRegister::STATE_OPEN`. Note that line 47 is inside the
`create([...])` call, so the constant must be available there — which it is
because the file already uses `use App\Models\CashRegister;`.

## Triage

- Decision: `VALID`
- Root cause: the constants `CashRegister::STATE_OPEN` exist and are used elsewhere in the same file (lines 65, 128, 175), but the store method and the open-check query still used bare `'open'` string literals at lines 32 and 47.
- Fix: replace `'open'` with `CashRegister::STATE_OPEN` on both lines.
