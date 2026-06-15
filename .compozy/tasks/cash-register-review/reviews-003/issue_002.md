---
provider: manual
pr:
round: 3
round_created_at: 2026-06-15T17:23:59Z
status: resolved
file: resources/js/Components/CashRegister/CloseCashRegisterModal.vue
line: 31
severity: low
author: claude-code
provider_ref:
---

# Issue 002: `formatCurrency` and `formatDate` duplicated across 4–5 cash-register files

## Review Comment

The PT-BR formatters are copy-pasted across the cash-register components:

- `formatCurrency` (`Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })`): defined in `CashRegisterStaleCleanupBanner.vue:47-52`, `CashRegisterStaleResolutionCard.vue:26-31`, `CloseCashRegisterModal.vue:31-36`, and `CashRegister.vue:106-108`. Four copies, byte-equivalent.
- `formatDate` (`Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' })` and the `+ 'T' + time` variant): defined in `CashRegisterStaleCleanupBanner.vue:39-45`, `CashRegisterStatusBanner.vue:16-21`, `CashRegisterStaleResolutionCard.vue:14-20`, and `CloseCashRegisterModal.vue:38-43`. Four copies with slight variations (some include the year, some don't; some accept a time string, some append `'T00:00:00'`).

The codebase already has a `resources/js/lib/` directory containing `paymentMethod.ts` (a TS mirror of the PHP `App\Support\PaymentMethod`) and `utils.ts`. Adding `resources/js/lib/format.ts` with `formatBRL(value: number): string` and `formatDateBR(value: string, options?: { withYear?: boolean, withTime?: boolean }): string` would centralize the formatters and let all 4 files import them. This matches the existing pattern from the `paymentMethod` precedent.

This is a code-quality / maintainability issue. The behavior is correct today; the duplication is the defect. A future change to the locale, currency, or date format would require editing 4 files instead of 1.

Suggested fix: add `resources/js/lib/format.ts` with the two formatters, then update the 4 Vue files to import and call them. The minor variations (with/without year) are normalized into a single function with an options object.

## Triage

- Decision: `VALID`
- Root cause: `formatCurrency` is duplicated in 4 files and `formatDate` is duplicated in 5 files (with minor variations in year/time inclusion). The codebase has a `resources/js/lib/` directory for shared utilities (`paymentMethod.ts`, `utils.ts`), but no `format.ts`. The pattern matches the `paymentMethod` precedent.
- Fix approach: Add `resources/js/lib/format.ts` with `formatBRL(value)`, `formatDateBR(value, options)`, and `formatTimeBR(value)`. Update the 5 Vue files to import from `@/lib/format`. The minor variations (with/without year, with/without time) are normalized into a single function with an options object. No behavior change; pure refactor.
