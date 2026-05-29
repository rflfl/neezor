# Service Packages — Task List

## Tasks

| # | Title | Status | Complexity | Dependencies |
|---|-------|--------|------------|--------------|
| 01 | Database migration for service package tables | **completed** | medium | — |
| 02 | Service package models and factories | **completed** | medium | 01 |
| 03 | Service package policies | **completed** | low | 02 |
| 04 | Service package form requests | **completed** | low | 02 |
| 05 | PackageService business logic | **completed** | medium | 02 |
| 06 | ServicePackageTemplateController (CRUD) | **completed** | medium | 04, 05 |
| 07 | ServicePackagePurchaseController (sell + cash) | **completed** | high | 04, 05 |
| 08 | API routes for service packages | **completed** | low | 06, 07 |
| 09 | Extend CustomerController with package ledger | **completed** | low | 02 |
| 10 | Extend AppointmentController with package suggestion | **completed** | medium | 05, 08 |
| 11 | Extend DailyServiceEntryController with Package Suggestion | **completed** | medium | 05, 08 |
| 12 | UsePackageSessionController | **completed** | medium | 05, 08 |
| 13 | Packages.vue admin page | **completed** | high | 06, 07, 08 |
| 14 | Extend Customer.vue with package ledger section | **completed** | medium | 09 |
| 15 | Feature tests for service packages | **completed** | high | 06, 07, 10, 11, 12 |