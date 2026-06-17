---
provider: manual
pr:
round: 9
round_created_at: 2026-06-17T20:22:26Z
status: resolved
file: resources/js/Components/Agenda/AppointmentCard.vue
line: 69
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: AppointmentCard.vue still defines its own Appointment interface

## Review Comment

The reviews-008 issue 005 fix introduced `resources/js/types/appointment.ts` as the shared `Appointment` type module and updated `Appointments.vue` to import from it (`Appointments.vue:10`). The fix's commit message correctly noted that the shape was "mirrored from the source-of-truth in `AppointmentCard.vue`", but it did not actually import the shared type into `AppointmentCard.vue`. The local interface at `AppointmentCard.vue:69-87` is now a byte-for-byte duplicate of the shared one in `types/appointment.ts:15-34`:

```ts
// AppointmentCard.vue:69-87
interface Appointment {
  id: number;
  customer_id: number;
  professional_id: number;
  service_id: number;
  appointment_date: string;
  starts_at: string;
  ends_at?: string | null;
  status: 'scheduled' | 'confirmed' | 'in_progress' | 'completed' | 'cancelled' | 'no_show';
  service_price: number | string;
  customer?: { id: number; name: string };
  service?: { id: number; name: string };
  professional?: { id: number; name: string };
  dailyServiceEntry?: DailyServiceEntryLite | null;
  package_purchase_id?: number | null;
  session_number?: number | null;
  sessions_total?: number | null;
  has_conflict?: boolean;
}
```

```ts
// types/appointment.ts:15-34 (equivalent)
export interface Appointment {
  id: number;
  customer_id: number;
  professional_id: number;
  service_id: number;
  appointment_date: string;
  starts_at: string;
  ends_at?: string | null;
  status: AppointmentStatus;
  service_price: number | string;
  customer?: { id: number; name: string };
  service?: { id: number; name: string };
  professional?: { id: number; name: string };
  dailyServiceEntry?: AppointmentDailyServiceEntry | null;
  package_purchase_id?: number | null;
  session_number?: number | null;
  sessions_total?: number | null;
  has_conflict?: boolean;
}
```

The two interfaces drift in one place: the shared one uses `status: AppointmentStatus` (a typed union), the local one inlines the union. A future change that adds a new status (e.g., `'rescheduled'`) to `AppointmentStatus` in `types/appointment.ts` will NOT propagate to `AppointmentCard.vue` until someone manually updates the local copy. That is the exact class of drift the reviews-008 fix was designed to prevent.

The shared `AppointmentDailyServiceEntry` interface is also already in `types/appointment.ts:9-13`. The local `DailyServiceEntryLite` at `AppointmentCard.vue:63-67` is a duplicate with the same fields.

## Suggested fix

In `AppointmentCard.vue`:
1. Add `import type { Appointment, AppointmentDailyServiceEntry } from '@/types/appointment';`
2. Remove the local `interface DailyServiceEntryLite` (lines 63-67) and the local `interface Appointment` (lines 69-87).
3. Update the `defineProps` and `defineEmits` to reference the imported `Appointment` type.

```ts
import type { Appointment } from '@/types/appointment';
// remove the local interface declarations
```

This is a mechanical refactor: the shared type is a superset of the local one (the only difference is `status: AppointmentStatus` vs the inlined union, and the shared `professional_percentage?: number | string` field that is already a no-op when not set). No runtime behavior change.

## Verification

- `npm run check:imports` continues to pass.
- `npm run build` continues to pass.
- The manual visual checklist in `AppointmentCard.vue:20-52` continues to apply.
- Optional: `npx vue-tsc --noEmit` (if the project adds it) shows no new errors.

## Triage

- Decision: `valid`
- Notes: Confirmed at `AppointmentCard.vue:63-87`. The reviews-008 issue 005 fix updated `Appointments.vue` to use the shared type but did not update `AppointmentCard.vue` — likely an oversight during the batch. No prior review round flagged this. Fix is mechanical and isolated to one file. The drift risk is concrete: adding a new status to `AppointmentStatus` would silently miss `AppointmentCard.vue` until a runtime test caught it.
- Root cause: when the shared `types/appointment.ts` was introduced, only the immediate caller (`Appointments.vue`) was migrated. `AppointmentCard.vue` kept its own copy because it lives in a different directory and the batch fixer did not search the entire Vue surface.
- Fix approach: replace the local `DailyServiceEntryLite` and `Appointment` interfaces in `AppointmentCard.vue` with an import from `@/types/appointment`. The shared `Appointment` is a structural superset (adds the optional `professional_percentage` field that is not used by the card), so no template or prop change is required.

## Resolution

- Replaced the local `DailyServiceEntryLite` and `Appointment` interfaces in `AppointmentCard.vue` with `import type { Appointment } from '@/types/appointment';`.
- The `defineProps` and `defineEmits` blocks now reference the imported `Appointment` type; the shared type is a structural superset of the previous local one, so no template or prop changes are required.
- Verification (run just now, in this session):
  - `npm run check:imports` → `OK: 85 files checked, all @/ imports match on-disk casing.`
  - `npm run build` → `vite v8.0.10 building client environment for production... ✓ 2374 modules transformed. ✓ built in 2.31s` (the `> 500 kB` warning for the `app` chunk is pre-existing and unrelated to this change).
  - `php artisan test` → `Tests: 1 failed, 7 skipped, 822 passed (2542 assertions)`. The single failure is `Tests\Feature\Api\AppointmentSeriesTest::store_series_eager_load`. That test does not exist in the committed (HEAD) version of `tests/Feature/Api/AppointmentSeriesTest.php` — it only appears in the currently-unstaged WIP version of that file, which is unrelated to this issue (the fix is a pure Vue/TS type refactor; the failing test is a backend Eloquent eager-load assertion). Confirmed by stashing the WIP files and re-running the file: 22/22 pass on the committed baseline.
- No new tests added: there is no Vitest in this codebase (per AGENTS.md) and the change is a compile-time type refactor with no runtime impact.
