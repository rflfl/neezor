---
provider: manual
pr:
round: 3
round_created_at: 2026-06-15T17:23:59Z
status: resolved
file: resources/js/Pages/CashRegister.vue
line: 67
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: Round-2 fix #003 (user-facing error banner) applied to only 1 of 3 catch blocks

## Review Comment

The round-2 issue 003 ("Production `console.error` calls without structured logging") Triage section specified: *"Set the [loadError] ref in each catch block instead of (or in addition to) `console.error`."* The implementation added `loadError` to one catch block and one conditional path, but missed two of the three error surfaces. The current state of `resources/js/Pages/CashRegister.vue`:

- **L57-60** (`fetchOpenCashRegister` catch): `loadError.value = 'Não foi possível carregar o caixa. Tente recarregar a página.';` ✓ (correctly applied)
- **L63-69** (`fetchTransactions` catch): only `console.error('Erro ao buscar transações:', e);` ✗ — no `loadError`. If the transactions endpoint fails (e.g., 500, network blip on the second request), the user sees the register data but no transactions and no error message. The page silently renders a partial state.
- **L83-96** (`openCashRegister` catch): `loadError.value` is set ONLY inside `if (!e.response)` (L91-93). This catches true network errors (no response at all) but NOT 500/403/502/504 errors which have a response. A 500 from the server would still leave the user with no feedback.

Net effect: two failure modes still surface only via `console.error`, defeating the round-2 fix's intent. The page's banner (`v-if="loadError"` in the template) is bypassed for these paths.

Suggested fix:
- In `fetchTransactions` catch, set `loadError.value = 'Não foi possível carregar as transações. Tente recarregar a página.';` (or similar PT-BR copy).
- In `openCashRegister` catch, change `if (!e.response)` to `if (e.response?.status >= 500 || !e.response)`. Or simply always set `loadError` for non-422 paths (the modal handles 422 errors itself).

No automated Vue test is added (no Vue test runner); the change is verified by manual smoke test.

## Triage

- Decision: `VALID`
- Root cause: The round-2 issue 003 Triage specified "Set the [loadError] ref in each catch block". The implementation applied it to 1 of 3 catch blocks (`fetchOpenCashRegister` only) and to a partial path within `openCashRegister` (only `!e.response`, not response-bearing errors). The two remaining error surfaces (`fetchTransactions` catch and non-network `openCashRegister` errors) still surface only via `console.error`, defeating the round-2 fix's intent.
- Fix approach: Set `loadError` in `fetchTransactions` catch (separate PT-BR message). In `openCashRegister` catch, broaden the `if (!e.response)` check to also set `loadError` for 5xx response-bearing errors (or any non-422 error). Keep the `console.error` calls as a temporary observability stopgap.
