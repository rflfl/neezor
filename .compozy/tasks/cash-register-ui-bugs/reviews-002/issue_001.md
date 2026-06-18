---
status: resolved
provider: manual
pr:
round: 2
round_created_at: 2026-06-18T13:58:10Z
file: resources/js/Pages/CashRegister.vue
line: 220
severity: low
author: claude-code
provider_ref:
---

# Issue 001: Inner error message duplicates top banner with different wording

## Review Comment

The new `<template v-if="loadError">` branch (lines 213-223) inside the open section hardcodes a static error message:

```html
<p class="text-sm text-muted">
  Não foi possível carregar os dados do caixa. Tente recarregar a página.
</p>
```

This message does not reflect the actual value of `loadError`. The top banner (lines 148-162) shows whatever the `loadError` ref contains, which can be one of three different strings set from three different catch blocks:

- `fetchOpenCashRegister` (line 64): `"Não foi possível carregar o caixa. Tente recarregar a página."`
- `fetchTransactions` (line 74): `"Não foi possível carregar as transações. Tente recarregar a página."`
- `openCashRegister` (line 98): `"Não foi possível abrir o caixa. Tente novamente."`

When the error comes from `fetchTransactions` (a 200-OK response from `GET /api/cash-registers/{id}` succeeded but `GET /api/cash-transactions` failed), the user sees:

1. Top banner: "Não foi possível carregar as transações. Tente recarregar a página."
2. Inner error: "Não foi possível carregar os dados do caixa. Tente recarregar a página."

The two messages disagree on what failed, which is confusing. The top banner is the accurate one; the inner error is a static fallback that does not match the actual condition.

Additionally, the inner error has no `Dispensar` button. The user can only clear both messages via the top banner's "Dispensar" button (which sets `loadError.value = ''`), which also hides the inner error. If the top banner is ever dismissed first (or rendered off-screen on a long page), the inner error has no escape hatch.

The top banner already covers the error case correctly: it shows the actual `loadError` text, has a `Dispensar` button, and uses `role="alert"` / `aria-live="assertive"`. The inner error adds redundancy and a slight wording mismatch without adding new information.

**Suggested fix** (any of the following, in order of preference):

1. **Recommended**: Replace the hardcoded message with the actual `loadError` value so the inner error is contextually accurate and matches the top banner:

   ```html
   <p class="text-sm text-muted">{{ loadError }}</p>
   ```

   The visual style, accessibility, and `Dispensar` flow remain the same. The two messages now agree.

2. **Alternative**: Remove the inner error branch entirely (revert to the two-branch `v-else-if="isRegisterLoading"` / `v-else` chain) and rely on the top banner. The inner section then shows the skeleton until the local ref resolves, and once it does, the loaded content is rendered. If the user dismisses the top banner, the inner section can still load successfully on the next interaction.

3. **Alternative**: Keep the inner error but add a small `Dispensar` button that calls `loadError = ''` (same handler as the top banner), so the user has an in-context way to clear the error.

Option 1 is the smallest and most informative change. It removes the wording mismatch without removing the contextual placement.

## Triage

- Decision: `valid`
- Notes: Confirmed the wording mismatch. `loadError` is set from three different catch blocks with three different Portuguese strings, but the inner error template at line 220 was hardcoded to a generic "Não foi possível carregar os dados do caixa. Tente recarregar a página." — not matching the actual value (e.g. transactions failure showed both "carregar as transações" in the top banner and "carregar os dados do caixa" inline). The inner error also lacked a `Dispensar` button, but the top banner already provides dismissal via `loadError = ''`, which clears the inner error too. Applied Option 1 (recommended) from the review: replaced the static `<p>` content with `{{ loadError }}` so the inner message always matches the top banner. This is the smallest change that removes the redundancy and the wording mismatch.
