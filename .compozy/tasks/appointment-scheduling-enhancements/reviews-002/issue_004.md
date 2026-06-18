---
provider: manual
pr:
round: 2
round_created_at: 2026-06-17T14:10:21Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 35
severity: low
author: claude-code
provider_ref:
---

# Issue 004: selectedPackageId still typed as `any` after round-1 type tightening

## Review Comment

Commit `eb494331` (which addressed round-1 issue_007) tightened `pendingAppointmentId` and `pendingCustomerId` to `ref<number | null>`, but the same change was not applied to the sibling ref `selectedPackageId` in `resources/js/Pages/Appointments.vue:35`:

```ts
const selectedPackageId = ref<any>('');  // <-- still loose
```

`selectedPackageId` is assigned in two places: `enablePackageSession` (line 265) writes `def.id` (a number) and the user-facing `<select v-model="selectedPackageId">` (line 766) writes whatever the `<option :value="p.id">` produces (also a number). The empty-string sentinel `''` is used in the template's v-model bind and in the `if (!selectedPackageId.value)` guard at line 263. So the realistic type is `number | ''`.

The looser `any` type defeats TypeScript checks on the `selectedPackageId` value: a future code change that assigns, say, a string ID or an object would not be flagged at compile time, and downstream `String(selectedPackageId.value)` casts (lines 463, 482) would silently coerce unexpected types.

The two tightening candidates in commit `eb494331` were both new code from this task; `selectedPackageId` is also new code from this task (line 35), so there is no "out of scope" justification for leaving it loose — the original triage just missed it.

## Suggested fix

```ts
const selectedPackageId = ref<number | ''>('');
```

If the empty-string sentinel is undesirable, refactor the template to use `null` as the "no selection" sentinel and tighten the type to `ref<number | null>(null)`; this is more idiomatic Vue/TS.

## Triage

- Decision: `valid`
- Notes: Confirmed at `resources/js/Pages/Appointments.vue:35` that `selectedPackageId = ref<any>('')`. All assignment sites use either a numeric `p.id` (line 265 — `selectedPackageId.value = def ? def.id : ''`) or the empty-string sentinel (lines 87, 231, 251), and the v-model on the `<select>` (line 766) writes back the numeric `:value="p.id"`. Consumers treat the value as a string-or-number (`String(selectedPackageId.value)` on line 461, and falsy checks on lines 263 and 460 work for both `''` and `null`). The realistic type is therefore `number | ''`. Fix: tighten to `ref<number | ''>('')` to match the convention established by the round-1 `pending*Id` tightening (commit `eb494331`) and to keep the existing falsy-check pattern. The empty-string sentinel is kept to avoid an unrelated refactor of the `<select>` v-model and of the falsy guards, both of which are out of scope for this round-2 review. No new tests are required — the Vue file is not covered by automated tests in the repo (`resources/js` has no test runner configured), and the type tightening is a compile-time check that does not change runtime behavior.
