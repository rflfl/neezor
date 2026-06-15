---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T17:42:15Z
status: resolved
file: resources/js/Components/CashRegister/CashRegisterStaleResolutionCard.vue
line: 13
severity: low
author: claude-code
provider_ref:
---

# Issue 002: `formatTimeBR(register.open_time)` in the stale card has no null-time fallback

## Review Comment

`CashRegisterStaleResolutionCard.vue:13` calls `formatTimeBR(register.open_time)` without a fallback for null. If `open_time` is null, `formatTimeBR(null)` (in `resources/js/lib/format.ts:23-25`) is `null.slice(0, 5)` which throws a `TypeError`. Or, if `open_time` is the empty string (e.g., from a malformed server response), the rendered time is an empty string and the description reads "O caixa do dia 12/06/2026 às ainda está aberto." — a sentence fragment.

The round-4 fix standardized on `'--'` as the fallback in `CashRegisterStatusBanner.vue:18`. The bulk banner uses the inline expression `(r.open_time || '--').substring(0, 5)` (same `--` fallback). The card is the only file in the trio that lacks the fallback. The round-3 helper extraction missed it.

The card is only rendered when `state.state === 'stale'`, and a stale register should always have a valid `open_time` (the field is non-nullable in the migration). So this is a defensive concern, not a real bug in the happy path. But the `formatTimeBR` helper does not defend against null input, so any future caller that forgets the fallback will see the same UX defect or throw a runtime error.

Suggested fix (minimal): add the `--` fallback at the call site: `formatTimeBR(register.open_time || '--')`. This matches the convention established in round 4.

Suggested fix (more robust): add the fallback as an option to the helper:
```ts
export function formatTimeBR(value: string, fallback: string = '--'): string {
  return value ? value.slice(0, 5) : fallback;
}
```
Then all three call sites can use `formatTimeBR(value)` and the fallback is centralized. This is the cleaner design but expands the helper's API surface.

The minimal fix at the call site is the lowest-risk change.

## Triage

- Decision: `VALID`
- Root cause: `CashRegisterStaleResolutionCard.vue:13` calls `formatTimeBR(register.open_time)` without a fallback for null. The `formatTimeBR` helper at `lib/format.ts:23-25` is `value.slice(0, 5)` — if `value` is `null` it throws a `TypeError`; if it's an empty string it returns `''`. The round-3 helper extraction and round-4 fix did not catch this call site.
- Fix approach: Add the `--` fallback at the call site: `formatTimeBR(register.open_time || '--')`. Matches the convention from round 4. The card is only rendered when `state.state === 'stale'`, so this is a defensive concern, but the fix is one character.
