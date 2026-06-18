---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: resources/js/Pages/Admin/Tenants/Show.vue
line: 6
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: `ConfirmDestructiveModal` is imported but never rendered (dead import in two pages)

## Review Comment

`resources/js/Components/Admin/ConfirmDestructiveModal.vue` is the original generic
confirmation dialog written for the admin console. After the round 3 fix introduced
`TenantActionModal.vue` for the action-with-fields case, the legacy modal is no longer
needed in any page — but its import statement remains in two pages and it is no longer
rendered in either template.

`Tenants/Show.vue:6` imports the component:

```ts
import ConfirmDestructiveModal from '@/Components/Admin/ConfirmDestructiveModal.vue';
```

…has a comment at lines 52-55 explaining that the modal is "kept for parity"… and then
never uses it. The template at line 281-290 only renders `<TenantActionModal />`:

```html
<TenantActionModal
  v-model:show="showActionModal"
  :action="currentAction"
  :tenant-name="tenant.name"
  :available-plans="available_plans"
  :loading="loading"
  :field-errors="fieldErrors"
  @confirm="handleActionConfirm"
  @cancel="handleActionCancel"
/>
```

There is no `<ConfirmDestructiveModal />` tag anywhere in the file.

`Billing/Plans/Index.vue:6` has the same dead import. The file's two inline modals
(edit-price and archive) are written with raw `<Teleport to="body">` + `<div>` rather
than using the shared component.

This is the same pattern as Issue 006 (the unused `simpleConfirm` ref), and a third
unused symbol in the same file family. The dead code creates confusion: a future
maintainer will look for the modal and either import it (re-introducing the code) or
spend time figuring out where it is used.

## Suggested fix

Decide which of the following is the intended state:

1. **`ConfirmDestructiveModal` is truly dead** — delete the file
   `resources/js/Components/Admin/ConfirmDestructiveModal.vue`, drop the import from
   `Tenants/Show.vue:6` (and the related comment block at lines 52-55 if it is no
   longer relevant), and drop the import from `Billing/Plans/Index.vue:6`.
2. **`ConfirmDestructiveModal` is intended to be reused** — refactor the two inline
   modals in `Billing/Plans/Index.vue` (edit-price at lines 366-422, archive at lines
   425-454) to use `<ConfirmDestructiveModal />` with named slots for the form
   fields, and wire it in `Tenants/Show.vue` (or remove the `TenantActionModal` in
   favor of the simpler dialog). This reduces duplication but requires more changes.

Option 1 is recommended — the inline modals in `Plans/Index.vue` already have custom
form fields that don't fit the generic dialog, so a forced refactor would be more
code, not less. Just remove the dead imports and the now-unused `simpleConfirm` ref
(see Issue 006).


## Triage

- Decision: `valid`
- Notes: Confirmed. `grep -r 'ConfirmDestructiveModal' resources/ tests/ app/ routes/` outside `.compozy/` returned only:
  - `resources/js/Pages/Admin/Tenants/Show.vue:6` (import)
  - `resources/js/Pages/Admin/Billing/Plans/Index.vue:6` (import)
  No `<ConfirmDestructiveModal />` tag anywhere in the codebase. Both pages use the post-round-3 `TenantActionModal` (Show.vue) or their own inline `<Teleport>` modals (Plans/Index.vue). The component file is genuinely dead.
- Fix approach: Followed option 1 (recommended). Deleted the file `resources/js/Components/Admin/ConfirmDestructiveModal.vue`. Dropped the import from `Tenants/Show.vue:6` and the import from `Billing/Plans/Index.vue:6`. Note: removing the import required removing the `watch` import in `Tenants/Show.vue` as well, since it became unused after the `simpleConfirm` removal (Issue 006). The `Button` import is still used.
- Tests: No automated test needed; the change is a dead-code removal. Verified with `grep` that no source file references `ConfirmDestructiveModal` anymore.
