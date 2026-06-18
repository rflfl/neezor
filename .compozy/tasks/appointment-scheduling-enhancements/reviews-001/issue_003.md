---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 157
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: fetchPackageSeriesSessions over-fetches 1 year of appointments client-side

## Review Comment

`fetchPackageSeriesSessions` in `Appointments.vue:157-174` issues a single API call to `/api/appointments?date_from={-60d}&date_to={+365d}` (a ~425-day window) and filters the result client-side by `package_purchase_id`:

```js
const start = localDateStr(new Date(Date.now() - 60 * 24 * 60 * 60 * 1000));
const end = localDateStr(new Date(Date.now() + 365 * 24 * 60 * 60 * 1000));
const data = await api.get(`/appointments?date_from=${start}&date_to=${end}`);
const all = data.data || [];
packageSeriesSessions.value = all
  .filter((a) => String(a.package_purchase_id) === String(packagePurchaseId))
  .sort((a, b) => String(a.appointment_date).localeCompare(String(b.appointment_date)));
```

This is wasteful and brittle:

1. The `index` endpoint paginates to 50 results; if a salon has more than 50 appointments in the 425-day window, the response is silently truncated and the reschedule warning becomes incorrect.
2. The data is also loaded with `customer`, `professional`, `service`, `dailyServiceEntry` relations and the conflict/session-number macros — none of which are needed for computing the 7-day gap.
3. For a busy salon this fetches hundreds of rows that are immediately discarded.

## Suggested fix

Add a server-side filter. Either:

(a) Extend `GET /api/appointments?package_purchase_id=X` (cheapest, no new endpoint).

(b) Add `GET /api/service-package-purchases/{id}/appointments` returning only the linked appointments (more RESTful).

The Vue code then becomes a single targeted fetch instead of a year-wide scan.

## Triage

- Decision: `valid`
- Root cause: `AppointmentController::index` did not accept `package_purchase_id`, forcing the Vue caller to over-fetch with a 425-day date range and then filter client-side. With a 50-row pagination cap, a busy salon could silently truncate the result and the reschedule warning would become incorrect.
- Fix approach: Apply option (a). Added an optional `package_purchase_id` filter in `AppointmentController::index` (alongside the existing `professional_id`/`status` filters). The Vue `fetchPackageSeriesSessions` now hits `/appointments?package_purchase_id=X` and drops the client-side `.filter` and the broad date range. Sorting by `appointment_date` is preserved. The index response still includes `loadSessionNumbers`/`loadHasConflict` macros, so `seriesRescheduleWarning` continues to receive `session_number` and `sessions_total` for the label.
- Files changed:
  - `app/Http/Controllers/Api/AppointmentController.php` — added `if ($request->package_purchase_id) { $query->where(...) }` block.
  - `resources/js/Pages/Appointments.vue` — replaced the year-wide scan with a single targeted call.
  - `tests/Feature/Api/AppointmentApiTest.php` — added two tests:
    - `test_index_filters_by_package_purchase_id` — verifies the filter returns only the matching purchase's appointments and excludes other purchases/null ones.
    - `test_index_filters_by_package_purchase_id_ignores_other_purchase_sessions` — verifies the filter is honored even when combined with a date range, so an unrelated purchase's appointment outside the date window is correctly excluded.
- Verification: `php artisan test --filter='AppointmentApiTest'` → 22 passed (100 assertions). `vendor/bin/pint --test` on the controller → passed. `npm run check:imports` → 83 files OK. `npm run build` → built in 1.72s.
