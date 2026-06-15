---
provider: manual
pr:
round: 8
round_created_at: 2026-06-15T18:02:15Z
status: resolved
file: resources/js/Pages/CashRegister.vue
line: 8
severity: low
author: claude-code
provider_ref:
---

# Issue 001: `formatDateBR` import orphaned by round-7 dead-code deletion

## Review Comment

`resources/js/Pages/CashRegister.vue:8` imports `formatDateBR` from `@/lib/format`:

```ts
import { formatBRL, formatDateBR } from '@/lib/format';
```

After the round-7 fix deleted the local `formatDate` wrapper (L116-118 of the prior version), no code in this file uses `formatDateBR`. A grep of the file returns only the import statement itself:

```
8:import { formatBRL, formatDateBR } from '@/lib/format';
```

The `formatDateBR` helper is still used by other cash-register components (`CashRegisterStatusBanner.vue:6`, `CloseCashRegisterModal.vue:5`, `CashRegisterStaleResolutionCard.vue:3`, `CashRegisterStaleCleanupBanner.vue:8` reads it transitively via the format module), so the helper itself stays in the lib. The unused import is local to `CashRegister.vue`.

The round-7 Triage explicitly noted: *"The `formatDateBR` import at L8 stays (other code in the file does not use it, but the import is harmless and a future iteration may need it)."* — but after the wrapper deletion, "future iteration may need it" is speculation, and an unused import in a 318-line file is dead weight that future contributors will second-guess. The natural follow-up to the round-7 fix is to drop the unused import.

This is a trivial cleanup (1-line deletion), not a behavioral defect. The project does not have `tsc` or `eslint` in the build (per `AGENTS.md`), so unused imports are not caught by any tooling — they accumulate silently. A round-7 follow-up that removes the now-orphaned import closes the loop on the dead-code cleanup.

Suggested fix: change the import at L8 from:
```ts
import { formatBRL, formatDateBR } from '@/lib/format';
```
to:
```ts
import { formatBRL } from '@/lib/format';
```

One-line deletion. If a future iteration needs `formatDateBR` in this file, it can be re-imported at that point.

## Triage

- Decision: `VALID`
- Root cause: The round-7 fix deleted the local `formatDate` wrapper in `CashRegister.vue`. The wrapper was the only consumer of `formatDateBR` in this file, so the import at L8 is now orphaned. No code in the file uses `formatDateBR` after the wrapper's deletion.
- Fix approach: Change the L8 import from `import { formatBRL, formatDateBR } from '@/lib/format';` to `import { formatBRL } from '@/lib/format';`. One-line deletion. The `formatDateBR` helper remains in `lib/format.ts` for the other 4 cash-register files that use it.
