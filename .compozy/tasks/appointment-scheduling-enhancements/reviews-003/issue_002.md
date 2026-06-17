---
provider: manual
pr:
round: 3
round_created_at: 2026-06-17T14:37:00Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 285
severity: low
author: claude-code
provider_ref:
---

# Issue 002: sortByName is typed for ServiceCategory but called with Service via double-cast

## Review Comment

`NewAppointmentModal.vue:285-287` declares:

```ts
function sortByName(list: ServiceCategory[]): ServiceCategory[] {
  return [...list].sort((a, b) => String(a.name).localeCompare(String(b.name), 'pt-BR'));
}
```

The function is parameterised as `ServiceCategory[]` and returns `ServiceCategory[]`. But the two call sites in the `groupedServices` computed at lines 325 and 333 work with `Service[]` (the entries inside each group are `Service` objects), not `ServiceCategory[]`. To bridge the type mismatch, the call sites use double casts:

```ts
// line 325
sortByName(list) as unknown as Service[],

// line 333
sortByName(others as unknown as ServiceCategory[]) as unknown as Service[],
```

Two `as unknown as X` casts are a code smell — they disable the type system at exactly the boundary where it's most useful. The function body is structurally correct for both shapes (it only reads `.name`), so the fix is to make the function generic over `{ name: string }` instead of hard-coding `ServiceCategory`.

## Suggested fix

```ts
function sortByName<T extends { name: string | number | null | undefined }>(list: T[]): T[] {
  return [...list].sort((a, b) => String(a.name ?? '').localeCompare(String(b.name ?? ''), 'pt-BR'));
}
```

Then the call sites collapse to `sortByName(list)` and `sortByName(others)` with no casts. The generic constraint accepts both `ServiceCategory` and `Service` (both have a `name: string` property per the `Service` interface at line 11-17). The `?? ''` guards the `null | undefined` case that was previously implicit via `String(null)`.

## Triage

- Decision: `VALID`
- Notes: Confirmed by codebase inspection:
  - `NewAppointmentModal.vue:285-287` declares `sortByName(list: ServiceCategory[]): ServiceCategory[]`.
  - `groupedServices` (line 289-338) calls `sortByName` with `Service[]` at line 325 (`sortByName(list) as unknown as Service[]`) and with `Service[]` again at line 333 (`sortByName(others as unknown as ServiceCategory[]) as unknown as Service[]`).
  - `Service` (line 11-17) and `ServiceCategory` (line 6-9) both have a `name: string` property, and the function body only reads `.name` — so it is structurally correct for both.
  - The `as unknown as X` double-cast is a type-system escape hatch at exactly the boundary where the type system is most useful, hiding the fact that the function is naturally generic.
- Root cause: the helper was named and typed for one of its call sites (`ServiceCategory[]`) and then reused for the other (`Service[]`) with casts as glue.
- Intended fix: replace the function with a generic constrained to `{ name: string | number | null | undefined }`, drop both casts at the call sites. The `?? ''` guard handles `null | undefined` names explicitly, replacing the previous implicit `String(null) === 'null'` behavior.

## Resolution

- Action: Replaced `sortByName(list: ServiceCategory[]): ServiceCategory[]` with the generic `sortByName<T extends { name: string | number | null | undefined }>(list: T[]): T[]`. Dropped the `as unknown as Service[]` cast on line 325 and both `as unknown as ...` casts on line 333. The `?? ''` guards the previously-implicit `String(null) === 'null'` behavior.
- Behavior preserved at runtime: both `Service.name` and `ServiceCategory.name` are typed as `string` (non-nullable) per the `Service` (line 11-17) and `ServiceCategory` (line 6-9) interfaces, so the comparator receives strings, identical to the prior `String(a.name).localeCompare(...)` form.
- Verification: `composer run test` (805 passed), `npm run check:imports` (84 files clean), `npm run build` (vite build succeeded) — all exit 0.
