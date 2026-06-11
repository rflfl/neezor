---
provider: manual
pr:
round: 1
round_created_at: 2026-06-11T02:43:57Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 379
severity: high
author: claude-code
provider_ref:
---

# Issue 001: Vue template uses .value on a top-level ref, breaking the closed-cash-register hint

## Review Comment

The new conditional in the empty-state block incorrectly accesses `.value` on the `state` ref inside the Vue template. In `<script setup>`, top-level refs are auto-unwrapped in the template, so the ref binding `state` already represents the unwrapped value. Accessing `state.value.state` in the template therefore evaluates to `(undefined).state`, which is `undefined` — the `v-if` never holds, and the "Abra o caixa para registrar um novo atendimento." hint never renders.

This breaks Feature 2 of the PRD: "If the cash register is currently closed, an additional muted line appears: 'Abra o caixa para registrar um novo atendimento.'" The hint is invisible in production today.

The same file uses the correct (no-`.value`) form elsewhere — for example line 242:

```vue
<span v-if="state.state !== 'open'" class="cursor-help" ...>
```

and the script side at line 95 uses `state.value.state` correctly (because that is in `<script setup>`, where the ref is still wrapped).

**Fix:** drop the `.value` accessor in the template so it reads `state.state === 'closed'`:

```vue
<p v-if="state.state === 'closed'" class="text-sm mt-2 opacity-75">
  Abra o caixa para registrar um novo atendimento.
</p>
```

## Triage

- Decision: `INVALID`
- The committed code at commit `227377d6` already uses `state.state === 'closed'` in the template (line 384 of the committed file). The bug described (`state.value.state` in template) was never present in the final commit — the developer used the correct auto-unwrapped form. The only `state.value.state` is at line 95 in `<script setup>` where it is correct usage. No code change was needed.
