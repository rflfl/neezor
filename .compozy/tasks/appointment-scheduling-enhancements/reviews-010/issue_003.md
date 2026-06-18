---
provider: manual
pr:
round: 10
round_created_at: 2026-06-17T20:42:10Z
status: resolved
file: resources/js/types/appointment.ts
line: 52
severity: low
author: claude-code
provider_ref:
---

# Issue 003: SaveResponse.data typed as `unknown` forces an `as unknown[]` cast at the only consumer

## Review Comment

The shared `SaveResponse` interface in `resources/js/types/appointment.ts:49-55` types the `data` field as `unknown`:

```ts
export interface SaveResponse {
  id?: number;
  customer_id?: number;
  data?: unknown;
  conflicts?: SeriesConflict[];
  package_suggestion?: PackageSuggestion | null;
}
```

The reviews-008 issue 005 and reviews-009 issue 004 fixes tightened every other field of this type to its actual shape (the union of the single-appointment, edit, and series response paths). They left `data` as `unknown` to dodge a TypeScript error at the consumer in `NewAppointmentModal.vue:249-260`:

```ts
if (usePackageSession.value && response && Array.isArray(response.data)) {
    seriesConflicts.value = Array.isArray(response.conflicts) ? response.conflicts : [];
    const created = (response.data as unknown[]).length;   // <-- cast forced by `data: unknown`
    ...
}
```

The `as unknown[]` cast defeats the point of the tightening: the `data` field's real shape is well-known and stable. Per the documented response contract (`_techspec.md:163-177`), the series path returns `{ data: Appointment[], conflicts: SeriesConflict[] }`. The single-appointment path returns the `Appointment` model directly (no `data` wrapper, so `response.data` is `undefined`). The edit path is the same as the single-appointment path. So the real type of `data` is `Appointment[] | undefined`.

The current `data?: unknown` has two concrete effects:

1. **The cast at `NewAppointmentModal.vue:251` is a code smell.** The TypeScript compiler cannot verify that `response.data` is an array of length-bearing values; the cast tells it to trust the developer. A future change that renames `data` to `items` (or moves the data into a different wrapper) compiles cleanly here and breaks at runtime.
2. **The type does not propagate `Appointment[]`-shape to the consumer.** A future `response.data.forEach((appointment: Appointment) => ...)` would need another `as Appointment[]` cast. The whole point of the reviews-008 type module was to provide a single source of truth for this exact shape, and the consumer is the one place that shape is consumed.

The reviews-009 issue 004 fix correctly tightened `data: unknown → data: Appointment[]` would have closed this gap, but the issue's author chose to keep `unknown` for compatibility with the modal's existing cast pattern.

## Suggested fix

Two small changes, both in shared code:

1. In `resources/js/types/appointment.ts:52`, change `data?: unknown;` to `data?: Appointment[];`. The `Appointment` interface is already exported from the same file (line 15), so no new import is needed.
2. In `resources/js/Components/Agenda/NewAppointmentModal.vue:251`, drop the cast: `const created = response.data.length;`. The `Array.isArray(response.data)` guard on line 249 narrows the type to `Appointment[]` for the rest of the `if` block.

After both changes, the modal reads:

```ts
if (usePackageSession.value && response && Array.isArray(response.data)) {
    seriesConflicts.value = Array.isArray(response.conflicts) ? response.conflicts : [];
    const created = response.data.length;
    const conflictIndexes = seriesConflicts.value
        .filter((c) => c.has_conflict)
        .map((c) => Number(c.session_index))
        .filter((n) => Number.isFinite(n) && n > 0)
        .sort((a, b) => a - b);
    showSaveSummary(created, conflictIndexes);
    pendingSavedResponse.value = response;
    return;
}
```

The `Appointments.vue:169` handler (`function onAppointmentSaved(response: SaveResponse)`) continues to compile: the type system now distinguishes the three response shapes (single/edit: `Appointment`-shaped, series: `{ data: Appointment[], conflicts: SeriesConflict[] }`) and the handler reads `response.id`, `response.customer_id`, and `response.package_suggestion` — all of which are valid on the Appointment path and `undefined` on the series path. The existing `if (response && response.package_suggestion && response.id)` guard already handles the union correctly.

## Verification

- `npm run check:imports` continues to pass (no new imports).
- `npm run build` continues to pass.
- The save summary flow continues to work: a 4-session series still produces `4 sessões criadas` and the `seriesConflicts` is populated.
- No new tests are required (the project has no Vitest harness per the AGENTS.md); the type tightening is a compile-time guarantee.

## Triage

- Decision: `valid`
- Notes: This is the last `unknown`/`any` escape hatch in the shared `SaveResponse` type. The reviews-008 and reviews-009 fixes migrated every other ref/parameter in `Appointments.vue` and `NewAppointmentModal.vue` to the shared types, but `data: unknown` was left as-is. The cast in the modal is the only consumer of the loose type. The fix is two lines (one in the type module, one in the modal) and unblocks further tightening (e.g., a future `response.data.forEach((appointment: Appointment) => ...)` would compile cleanly).

## Resolution

- `resources/js/types/appointment.ts:52` — changed `data?: unknown;` to `data?: Appointment[];` (the `Appointment` interface is already exported from the same file).
- `resources/js/Components/Agenda/NewAppointmentModal.vue:251` — dropped the `as unknown[]` cast; the `Array.isArray(response.data)` guard on line 249 narrows the type to `Appointment[]` for the rest of the `if` block, so `response.data.length` compiles cleanly.
- The downstream `onAppointmentSaved(response: SaveResponse)` handler in `resources/js/Pages/Appointments.vue:169` only reads `response.id`, `response.customer_id`, and `response.package_suggestion` — all of which remain valid on the tightened union. No change required there.

## Verification

- `npm run check:imports` → `OK: 85 files checked, all @/ imports match on-disk casing.`
- `npm run build` → `✓ built in 2.33s` (2374 modules transformed; chunk-size warning is pre-existing and unrelated to this change).
