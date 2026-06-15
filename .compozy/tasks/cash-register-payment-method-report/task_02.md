---
status: completed
title: "Add TypeScript mirror `resources/js/lib/paymentMethod.ts`"
type: frontend
complexity: low
dependencies: []
---

# Task 02: Add TypeScript mirror `resources/js/lib/paymentMethod.ts`

## Overview
Mirrors the `App\Support\PaymentMethod` PHP class for the Vue side: a single source of `PAYMENT_METHODS` and `PAYMENT_METHOD_LABELS` that the entry forms and the new Reports tab will import. Implements the TypeScript half of ADR-003 and unblocks the Vue refactor.

<critical>
- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>
- MUST live at `resources/js/lib/paymentMethod.ts` and export `PAYMENT_METHODS` (`['cash','pix','credit','debit','mixed'] as const`) and a `PaymentMethod` string-literal union type derived from it
- MUST export `PAYMENT_METHOD_LABELS: Record<PaymentMethod, string>` with the same PT-BR labels as the PHP class
- MUST be a named-export module (no default export), matching the pattern of the existing `resources/js/lib/utils.ts`
- MUST be importable via `@/lib/paymentMethod` from any Vue page (per AGENTS.md Linux case-sensitivity rule, the import path is case-sensitive)
- MUST NOT introduce a Vitest/Jest test runner (project has no front-end test setup per TechSpec testing section)
- MUST ship with at least a type-check verification step (`npm run check:imports` per AGENTS.md) and a documented manual smoke check
</requirements>

## Subtasks
- [ ] 2.1 Create `resources/js/lib/paymentMethod.ts` with `PAYMENT_METHODS`, `PaymentMethod` type, and `PAYMENT_METHOD_LABELS`
- [ ] 2.2 Run `npm run check:imports` and ensure the new module is correctly resolved by the path alias
- [ ] 2.3 Document a manual smoke check (import in a scratch script) verifying labels and keys match the PHP class

## Implementation Details
See TechSpec "Core Interfaces" section for the TypeScript mirror shape. The file follows the same named-export style as `resources/js/lib/utils.ts`. Per AGENTS.md, the import alias is `@/lib/paymentMethod` (lowercase `lib`, PascalCase page directories).

### Relevant Files
- `resources/js/lib/paymentMethod.ts` — new file
- `resources/js/lib/utils.ts` — pattern reference (existing single-export module)

### Dependent Files
- None in this task. Tasks 05 (Vue forms) and 09 (Reports tab) will import this module.

### Related ADRs
- [ADR-003: Add a shared `App\Support\PaymentMethod` class as the single source of truth for the payment-method set](../adrs/adr-003.md) — direct implementation (TS half)

## Deliverables
- `resources/js/lib/paymentMethod.ts` (new)
- Manual verification: type-check passes, manual smoke check documented
- Verification step: `npm run check:imports` runs clean **(REQUIRED)**

## Tests
- Unit tests:
  - [ ] TypeScript compile passes (`npx tsc --noEmit` or the project's equivalent) — the `PaymentMethod` type and `PAYMENT_METHOD_LABELS` shape act as the schema test
  - [ ] `PAYMENT_METHODS` has exactly 5 entries: `cash`, `pix`, `credit`, `debit`, `mixed`
  - [ ] `PAYMENT_METHOD_LABELS` has a label for every key in `PAYMENT_METHODS` and no extra keys
  - [ ] Label values match the PHP class: `Dinheiro`, `PIX`, `Cartão de Crédito`, `Cartão de Débito`, `Misto`
- Test coverage target: >=80% (the type system and the 4 assertions above cover the module)
- All tests must pass

## Success Criteria
- TypeScript compile passes
- `npm run check:imports` passes
- No new npm dependency
- No other code is changed in this task
