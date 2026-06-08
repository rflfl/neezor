---
provider: manual
pr:
round: 2
round_created_at: 2026-06-05T17:17:39Z
status: resolved
file: resources/js/Pages/CashRegister.vue
line: 154
severity: low
author: claude-code
provider_ref:
---

# Issue 004: CashRegister.vue hides "Fechar Caixa" instead of disabling it

## Review Comment

`resources/js/Pages/CashRegister.vue:154-159` hides the "Fechar Caixa" button
entirely when the cash register state is not `'open'`:

```html
<div v-if="state.value.state === 'open'" class="flex gap-2">
  <button @click="showCloseModal = true" ...>
    <PhX class="w-5 h-5" />
    Fechar Caixa
  </button>
</div>
```

The PRD and the rest of the implementation follow the "disabled (not hidden)"
UX pattern so the user knows the action exists and the banner explains why
it's not currently available. `DailyEntries.vue:231-240` and
`CashTransactions.vue:170-179` correctly use `<span v-if="state.value.state
!== 'open'" class="cursor-help" :title="...">` wrapping a disabled button.

`CashRegister.vue` should follow the same pattern. Today, an attendant who
arrives at the Caixa page on a stale-state day sees only the banner — no
"Fechar Caixa" button, no `<button disabled>` to hover for the tooltip. The
admin's recovery action is in the `CashRegisterStatusBanner` (correct), but
the attendant can't even see the affordance to learn that "Fechar Caixa" is
the action they would take today.

The fix mirrors `DailyEntries.vue:231-240`:

```html
<span v-if="state.value.state !== 'open'" class="cursor-help"
  :title="state.value.state === 'closed'
    ? 'Abra o caixa antes de poder fechá-lo.'
    : 'Feche o caixa em aberto antes de abrir um novo.'">
  <button
    disabled
    class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 text-white rounded-xl opacity-50 cursor-not-allowed"
  >
    <PhX class="w-5 h-5" />
    Fechar Caixa
  </button>
</span>
<button v-else @click="showCloseModal = true" ...>
  <PhX class="w-5 h-5" />
  Fechar Caixa
</button>
```

## Triage

- Decision: `valid`
- Notes: The "Fechar Caixa" button was hidden entirely via `v-if="state.value.state === 'open'"`, breaking the disabled-but-visible UX pattern used consistently in DailyEntries.vue and CashTransactions.vue. Replaced with the same `<span v-if>` disabled + tooltip pattern, with contextual title messages for `'closed'` vs other states.
