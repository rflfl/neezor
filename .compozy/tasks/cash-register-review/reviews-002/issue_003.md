---
provider: manual
pr:
round: 2
round_created_at: 2026-06-15T17:11:18Z
status: resolved
file: resources/js/Pages/CashRegister.vue
line: 56
severity: low
author: claude-code
provider_ref:
---

# Issue 003: Production `console.error` calls without structured logging

## Review Comment

`CashRegister.vue` has three `console.error` calls in production paths:
- L56: `console.error('Erro ao buscar caixa:', e);` in `fetchOpenCashRegister` (try/catch)
- L66: `console.error('Erro ao buscar transações:', e);` in `fetchTransactions` (try/catch)
- L86: `console.error('Erro ao abrir caixa:', e);` in `openCashRegister` (try/catch)

These are silent-error patterns: the catch block logs to the console (visible only to developers with DevTools open) and returns control to the caller, but the user sees no feedback. The same codebase has a `security` log channel on the backend for audit; the front-end has no Sentry or structured logger wired up (no `resources/js/composables/useLogger.ts` or similar). The previous round-1 issue 012 (latent `store()` bug, acknowledged in TechSpec "Known Risks") is the only documented logging concern; the front-end error-swallow pattern is not yet documented.

Two issues, one fix:
1. **Operational**: when the API is down or returns 500, the user sees a blank page with no explanation. There is no `errorMessage` ref, no toast, no error banner. The 422 path on `openCashRegister` does set `errors.value` (L80-82) and `recordFailure` (L83-85), but a non-422 error (e.g., network failure, 500) leaves the user with nothing.
2. **Observability**: `console.error` does not surface in any production monitoring tool. Without Sentry, errors are invisible to the team.

Suggested fix: introduce a small `useLogger` composable that wraps `console.error` (and any future Sentry integration), and add a user-facing `apiError` ref in the page that displays a banner on top of the page header. The pattern matches the existing `CloseCashRegisterModal.vue:23` (`apiError` ref) and the global banner's accessibility region (`role="status"`, `aria-live="polite"`). Adding the same `apiError` banner to `CashRegister.vue` is consistent with the modal's error UX. The fix is opt-in: the page works today, but the bug surfaces when the API is down.

## Triage

- Decision: `VALID`
- Root cause: Three `console.error` calls in `CashRegister.vue` (L56, L66, L86) silently swallow API failures. The user sees no feedback when the API is down or returns 500. The 422 path on `openCashRegister` already surfaces errors via `errors.value` + `recordFailure`, but the other two paths (`fetchOpenCashRegister`, `fetchTransactions`) leave the page in a blank state.
- Fix approach: Add a `loadError` ref that displays a user-facing error banner at the top of the page (above the header). Set the ref in each catch block instead of (or in addition to) `console.error`. Keep the `console.error` for now — adding Sentry or a `useLogger` composable is a larger refactor outside this batch. The user-facing banner is the immediate UX fix; the observability gap is documented as a follow-up. The fix is opt-in: the page works today, but the bug surfaces when the API is down. No automated Vue test is added (no Vue test runner); the change is verified by manual smoke test.
