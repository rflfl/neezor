---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: resources/js/Pages/Admin/Tenants/Show.vue
line: 56
severity: medium
author: claude-code
provider_ref:
---

# Issue 006: `Tenants/Show.vue` declares unused `simpleConfirm` ref

## Review Comment

`Tenants/Show.vue` (lines 56-59) declares a `simpleConfirm` ref that is never used:

```ts
// Lightweight destructive modal still used for plain confirm/cancel
// flows that need no extra fields (currently unused — kept for parity
// with the previous behavior of using ConfirmDestructiveModal for
// suspend/reactivate, which have a single reason field now).
const simpleConfirm = ref<{ show: boolean; action: ActionKind | null }>({
  show: false,
  action: null,
});
```

A grep for `simpleConfirm` in the same file returns only the declaration — the ref is
never read or written. This is leftover scaffolding from before the round 3 fix
introduced `TenantActionModal` and consolidated all five actions (suspend, reactivate,
change-plan, change-status, extend-trial) into a single modal flow.

The accompanying comment at lines 52-55 references `ConfirmDestructiveModal`, which is
itself a dead import (see Issue 005). The two dead-code patterns are interlinked: the
author left both in place during the refactor, marked them with comments, but never
cleaned them up.

## Suggested fix

Delete lines 52-59 (the comment block and the `simpleConfirm` declaration) and the
related `import` of `ConfirmDestructiveModal` at line 6. The component's template at
lines 281-290 already uses `<TenantActionModal />` and no other modal is rendered. If a
plain "are you sure?" confirm/cancel is ever needed, restore both the import and the
ref at that point — not preemptively.


## Triage

- Decision: `valid`
- Notes: Confirmed. `Tenants/Show.vue` lines 52-59 declare `simpleConfirm` ref and lines 52-55 carry a comment block referencing the (also dead) `ConfirmDestructiveModal`. `grep -n 'simpleConfirm' resources/js/Pages/Admin/Tenants/Show.vue` returns only the declaration site — never read or written. The `ActionKind` type alias is still in use (passed to `TenantActionModal`), so it is preserved.
- Fix approach: Removed the comment block (lines 52-55) and the `simpleConfirm` ref (lines 56-59). Combined with Issue 005, the import statement is also gone.
- Tests: No automated test needed; the change is a dead-code removal. Verified the file still type-checks by reading the full file post-edit.
