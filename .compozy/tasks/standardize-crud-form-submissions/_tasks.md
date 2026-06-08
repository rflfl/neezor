# Standardize CRUD Form Submissions — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Refactor Customers.vue (Wave 1) | completed | low | — |
| 02 | Refactor Services.vue (Wave 1) | completed | low | — |
| 03 | Refactor Packages.vue (Wave 1) | completed | medium | — |
| 04 | Refactor MyData.vue (Wave 1) | completed | medium | — |
| 05 | Refactor ConsentRequired.vue (Wave 1) | completed | low | — |
| 06 | Verify Wave 1 — Bug fix wave | completed | low | 01, 02, 03, 04, 05 |
| 07 | Refactor Professionals.vue (Wave 2) | completed | low | 06 |
| 08 | Refactor Appointments.vue (Wave 2) | completed | medium | 07 |
| 09 | Refactor CashTransactions.vue (Wave 2) | completed | low | 07 |
| 10 | Refactor CashRegister.vue (Wave 2) | completed | medium | 07 |
| 11 | Refactor DailyEntries.vue (Wave 2) | completed | medium | 08 |
| 12 | Refactor Reports.vue (Wave 2) | completed | low | 07 |
| 13 | Verify Wave 2 — Standardization wave | completed | low | 07, 08, 09, 10, 11, 12 |
| 14 | Final verification — `useForm` removal and build check | completed | low | 13 |

## Wave Summary

- **Wave 1 (tasks 01–06):** Fix the 5 buggy pages (Customers, Services, Packages, MyData, ConsentRequired) that throw the Inertia response error. Each task is independent; wave-level verification runs all 97 PHP tests + manual smoke.
- **Wave 2 (tasks 07–13):** Standardize the 6 correct pages (Professionals, Appointments, CashTransactions, CashRegister, DailyEntries, Reports) by removing the residual `useForm` dependency. Professionals is the reference pattern for the rest of Wave 2.
- **Final (task 14):** Grep for any remaining `useForm` imports, run `npm run build` and `npm run check:imports` to confirm no regressions.

## Verification Commands

```bash
# PHP API regression (97 tests)
composer run test

# Targeted API tests
php artisan test --filter='CustomerApiTest|ServiceApiTest|AppointmentApiTest|DailyEntryApiTest|ServicePackageApiTest|ServicePackageTemplateApiTest'

# Frontend compile
npm run build

# Import casing (AGENTS.md convention)
npm run check:imports

# Confirm no useForm remains in business CRUD pages
grep -rn "useForm" resources/js/Pages/Customers.vue resources/js/Pages/Services.vue resources/js/Pages/Packages.vue resources/js/Pages/MyData.vue resources/js/Pages/ConsentRequired.vue resources/js/Pages/Professionals.vue resources/js/Pages/Appointments.vue resources/js/Pages/CashTransactions.vue resources/js/Pages/CashRegister.vue resources/js/Pages/DailyEntries.vue resources/js/Pages/Reports.vue
```
