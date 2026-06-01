# LGPD Legal Pages — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Database migrations: consent_logs + config | completed | low | — |
| 02 | Backend models and services | completed | medium | task_01 |
| 03 | Enable Jetstream terms feature + markdown placeholders | **completed** | low | task_02 |
| 04 | Hook consent logging on registration | **completed** | low | task_02 |
| 05 | Fix footer legal links | pending | low | task_03 |
| 06 | Inject reconsent prop into HandleInertiaRequests | pending | low | task_02 |
| 07 | AppReconsentBanner Vue component + ConsentRequired page | pending | medium | task_06 |
| 08 | EnsureReconsentMiddleware | pending | medium | task_06 |
| 09 | ReconsentController + API route | pending | low | task_08 |
| 10 | MyData page + controller + API routes | pending | medium | task_02 |
| 11 | Integration tests: consent flow + data rights | pending | medium | task_01, task_02, task_03, task_04, task_06, task_07, task_08, task_09, task_10 |
