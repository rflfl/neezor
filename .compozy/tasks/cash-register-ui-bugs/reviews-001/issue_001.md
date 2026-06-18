---
status: resolved
provider: manual
pr:
round: 1
round_created_at: 2026-06-18T13:46:18Z
file: resources/js/Pages/CashRegister.vue
line: 62
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: Skeleton shows indefinitely when local register fetch fails

## Review Comment

When the `api.get('/cash-registers/${id}')` call in `fetchOpenCashRegister` (line 52-53) throws, the `catch` block at line 62-65 sets `loadError.value` but does not modify `cashRegister.value`. Since `cashRegister.value` remains `null` and `state.value.state` is `'open'`, the `isRegisterLoading` computed (line 115) continues to return `true`, and the skeleton block (line 209-239) is rendered indefinitely.

The user sees both the error banner ("Não foi possível carregar o caixa. Tente recarregar a página.") and the skeleton (pulsing placeholders for the Totals Cards and Status Badge). This is confusing because the skeleton implies "loading" when the error has already occurred. The user may wait for the skeleton to resolve, but it will not.

This issue was introduced by the fix. Before the fix, the page would throw a `TypeError` (which was worse), but the fix added the skeleton without addressing the error case.

**Suggested fix** (one of the following, in order of preference):

1. **Most user-friendly**: Make the `isRegisterLoading` computed also check for an active error, and render a dedicated error section instead of the skeleton when `loadError.value` is set:

   ```ts
   const isRegisterLoading = computed(
     () => state.value.state === 'open'
       && cashRegister.value === null
       && !loadError.value,
   );
   ```

   Then in the template, add a third branch (`v-else-if="loadError"`) that renders a clear "could not load" message inside the open section. The skeleton is no longer the visible state when the error has already occurred.

2. **Simplest**: Set `cashRegister.value` to a non-null placeholder in the `catch` block so the skeleton stops showing:

   ```ts
   } catch (e) {
     console.error('Erro ao buscar caixa:', e);
     loadError.value = 'Não foi possível carregar o caixa. Tente recarregar a página.';
     cashRegister.value = { opening_amount: 0, expected_amount: 0, open_time: '--:--' };
   }
   ```

   The loaded open section then renders with zeroed placeholders, and the error banner above explains the failure. The user can still close the register because the close modal reads from `state.register`, not from `cashRegister.value`.

3. **Most surgical**: Add an `aria-busy="false"` toggle on the skeleton's wrapper when `loadError.value` is set, and keep the skeleton visible. This is the least user-friendly option and does not address the visual confusion; only flag if option 1 or 2 is too invasive.

The recommended approach is option 1, because it makes the loading-vs-error distinction explicit in the template and avoids the skeleton lingering as a misleading visual signal.

## Triage

- Decision: `valid`
- Notes: Confirmed bug. In `resources/js/Pages/CashRegister.vue:62-65`, the `catch` block in `fetchOpenCashRegister` sets `loadError.value` but leaves `cashRegister.value` as `null`. The `isRegisterLoading` computed at line 115 only checks `state.value.state === 'open' && cashRegister.value === null`, so it keeps returning `true` after the error and the skeleton block at lines 209-239 renders indefinitely while the error banner is also visible. The user sees two contradictory states (loading + error).

  Root cause: the loading-state computed does not consider the error flag, and there is no third template branch to render when the open-state fetch has failed.

  Fix approach (option 1 from the review, recommended): update `isRegisterLoading` to also check `!loadError.value`, and add a `v-else-if="loadError"` branch in the template (lines 207-208) that renders a clear "could not load" message inside the open section. This makes the loading-vs-error distinction explicit in the template and stops the skeleton from lingering as a misleading visual signal. No backend changes are needed (the close modal reads from `state.register`, not from `cashRegister.value`, so closing the register still works after a partial load failure).
