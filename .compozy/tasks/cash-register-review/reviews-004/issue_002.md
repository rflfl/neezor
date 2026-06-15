---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T17:31:08Z
status: resolved
file: resources/js/Components/CashRegisterStatusBanner.vue
line: 18
severity: low
author: claude-code
provider_ref:
---

# Issue 002: Inconsistent null-time fallback between two banner files

## Review Comment

The two files that render a stale register's open time use different fallbacks when `open_time` is `null`:

- `resources/js/Components/CashRegisterStaleCleanupBanner.vue:139` (template) uses the inline expression `(r.open_time || '--').substring(0, 5)`. When `r.open_time` is `null`, this renders `--` as the time.
- `resources/js/Components/CashRegisterStatusBanner.vue:18` (computed) uses the round-3 `formatTimeBR(r.open_time || '')`. When `r.open_time` is `null`, `formatTimeBR('')` returns `''.slice(0, 5) = ''`. The label becomes `"...de 12/06/2026 às . Feche-o..."` — a trailing period with no time.

Two banners render the same register with different time placeholders for the same null case. The user sees `--` in one banner and an empty string in the other.

This was introduced (or rather, not caught) by the round-3 formatter extraction. The original `CashRegisterStaleCleanupBanner.vue` used `--`; the original `CashRegisterStatusBanner.vue` used `'00:00:00'` as a fallback in the time string. Both produced different outputs for the same null input. The round-3 helper extraction did not normalize the fallbacks.

Suggested fix: pick one canonical fallback. `--` is more visible to the user (an empty string between "às" and "." looks like a typo). The fix is to either:
- (a) Standardize on `'--'` in both files: `formatTimeBR(r.open_time || '--')` in `CashRegisterStatusBanner.vue:18`.
- (b) Have `formatTimeBR` accept a fallback option: `formatTimeBR(value, { fallback: '--' } = {})`.

Option (a) is the minimal change. Option (b) is the more robust design but expands the helper's API surface.

The same helper is used in `CashRegisterStaleResolutionCard.vue:13` with `register.open_time` directly (no fallback), which is fine because the card is only rendered when the register exists and has a valid `open_time` (per the page's `v-if="state.state === 'stale'"` guard).

## Triage

- Decision: `VALID`
- Root cause: Two files render the same register's open time with different fallbacks for null `open_time`. The bulk banner's template uses `(r.open_time || '--').substring(0, 5)` (renders `--`); the status banner's `staleLabel` uses `formatTimeBR(r.open_time || '')` (renders empty string). The latter produces an awkward label like "...de 12/06/2026 às . Feche-o..." with a trailing period and no time. The round-3 formatter extraction did not normalize the fallbacks.
- Fix approach: Standardize on `'--'` in `CashRegisterStatusBanner.vue:18`. Change `formatTimeBR(r.open_time || '')` to `formatTimeBR(r.open_time || '--')`. Minimal change; matches the bulk banner's behavior.
