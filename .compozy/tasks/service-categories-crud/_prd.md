# PRD: Service & Expense Category Management CRUD

## Overview

Service categories and expense categories in Neezor are currently free-text string fields, leading to data inconsistency (typos, duplicate variations like "Cabelo" vs "Cabelos") and preventing reliable grouping, filtering, and reporting by category. This feature introduces managed, bounded category lists for both services and monthly expenses, replacing free-text with a proper CRUD lifecycle and many-to-many (tag) assignment. A one-time data migration preserves existing values, collapsing duplicates into the new managed models.

## Goals

- Eliminate category data inconsistency across all organizations
- Enable reliable filtering and reporting by category on both services and expenses
- Provide a complete CRUD management interface for both category types
- Support multiple categories per service and per expense (tag-style assignment)
- Migrate existing free-text values to the new managed models without data loss
- Maintain backward compatibility for existing API consumers

## User Stories

- As an admin, I want to create, edit, and delete service categories so that my service catalog is consistently categorized.
- As an admin, I want to create, edit, and delete expense categories so that my expense tracking is consistently categorized.
- As an attendant, I want to assign multiple categories to a single service (e.g., "Cabelo" + "Promocional") so that services appear in multiple relevant groupings.
- As an attendant, I want to assign multiple categories to a single expense (e.g., "Operacional" + "Insumos") so that expenses are tracked against the right cost buckets.
- As an admin, I want to see all categories in a list view so that I can audit, merge, or clean them up.
- As an admin, I want to see which services or expenses use a category before deleting it, so that I can avoid accidental data loss.
- As a user, I want to filter services by category on the services page to quickly find relevant services.
- As a user, I want to filter expenses by category on the expenses page to quickly find relevant transactions.

## Core Features

1. **Service Category CRUD** — Dedicated page listing all service categories with create, edit, and soft-delete. Deletion is blocked when the category is in use, with a clear warning showing the count of linked services.
2. **Expense Category CRUD** — Same pattern for expense categories, linked to monthly expenses.
3. **Multi-Category Assignment on Services** — The service create/edit modal gains a multi-select (tag) input replacing the free-text category field. Users select from the existing managed categories; no inline category creation from the service form.
4. **Multi-Category Assignment on Expenses** — Same multi-select replacement on the expense create/edit modal.
5. **Category Filtering** — The services and monthly expenses list pages gain a category filter (multi-select) derived from the managed models.
6. **Data Migration** — Existing free-text `category` values on the `services` table are migrated to the new `service_categories` pivot during deployment. Duplicate values are collapsed into single category records. The existing fixed-list `Rule::in([...])` for monthly expenses is replaced with a lookup against the new managed model, and any current values are mapped into the new pivot.

## User Experience

- **Sidebar navigation** — Two new entries under the "Cadastros" group: "Categorias de Serviços" and "Categorias de Despesas" (final menu grouping decided at implementation time — either two entries or one "Categorias" entry with a submenu).
- **List page** — Table or card layout matching existing CRUD patterns (Services, Customers). Columns: name, link count, created date, and an action menu (edit/delete).
- **Create / Edit modal** — Single field (name) with validation. Same style as existing CRUD modals in the app.
- **Delete confirmation** — Dialog that shows the count of linked services or expenses. When the count is greater than zero, deletion is blocked and the user is prompted to reassign the affected items first.
- **Service form** — The free-text `category` input is replaced by a multi-select (or tag-input) component that fetches options from the new category endpoint. No inline creation.
- **Expense form** — Same replacement on the expense form, sourced from the new expense category endpoint.
- **Filter UI** — A category filter chip/dropdown is added to the services and expenses list pages, with values populated from the new managed models.

## High-Level Technical Constraints

- Must preserve all existing API endpoint contracts during the transition. The existing `GET /api/services/categories` endpoint continues to return a list of category names for backward compatibility, but its data source changes from the free-text column to the new managed model.
- Must support the existing multi-tenant model: every category record is scoped to an `organization_id` via the `BelongsToOrganization` trait and global scope.
- Soft-delete on categories must account for pivot table integrity. Pivots must be restored together with the parent category, or hard-deleted with the parent.
- The existing `services.category` column must be deprecated (kept nullable during the transition) and dropped in a follow-up migration once all consumers are migrated.
- The existing `Rule::in([...])` validation on `monthly_expenses.category` is replaced by validation that references the managed expense categories table.

## Non-Goals (Out of Scope)

- **Hierarchical categories (parent-child)** — Deferred. Flat categories with tag assignment cover the current needs.
- **Bulk import or export of categories** — Out of scope for this effort.
- **Category colors or icons** — Deferred to a future enhancement.
- **Reordering categories** — Deferred. Alphabetical ordering is sufficient for MVP.
- **Merging or renaming categories in bulk** — Deferred to Phase 2.
- **Cross-tenant category sharing** — Each organization keeps its own category list; no global catalog.

## Phased Rollout Plan

### MVP (Phase 1)

- Service Category model, migration, CRUD API, and Vue list page
- Expense Category model, migration, CRUD API, and Vue list page
- Many-to-many pivot migrations for both entities (`service_category_service` and `expense_category_monthly_expense`)
- Replacement of the service form `category` field with a multi-select sourced from the managed categories
- Replacement of the expense form `category` field with a multi-select sourced from the managed expense categories
- One-time data migration: collapse distinct free-text service `category` values into new `ServiceCategory` records and link existing services via the pivot
- Mapping of current monthly-expense `Rule::in([...])` values into the new `ExpenseCategory` model and pivot
- Update of the existing `GET /api/services/categories` endpoint to source from the new model
- Category filter chip on the services and expenses list pages
- Soft-delete with usage-count guard on both category types

**Success criteria to proceed to Phase 2:**
- All existing free-text values are migrated without data loss
- No new free-text category values can be created from the service or expense forms
- Both category list pages are accessible and functional
- Existing API consumers (including the legacy categories endpoint) continue to work

### Phase 2

- Category usage analytics: most-used categories, unused categories
- Merge and rename tools in the category list pages
- Tooltip for long category names in list views

**Success criteria for Phase 2:**
- Admins can merge two categories into one (with reassignment of all linked items) in a single action
- Admins can rename a category and have all linked items continue to work without re-entry

### Phase 3

- Reordering categories (drag-and-drop or explicit `display_order` field)
- Optional per-category color and icon for at-a-glance scanning

**Long-term success criteria:**
- Categories can be visually distinguished in service and expense list views
- Admins can curate a branded or organized category display order

## Success Metrics

- Zero free-text category entries remain on the `services` table after deployment
- 100% of existing service and expense category values are linked to a managed category record
- At least 80% of new services created after launch have at least one category assigned (versus none)
- At least 70% of new expenses created after launch have at least one category assigned
- The category filter is used in at least 30% of service and expense list page views within 30 days of launch
- No support tickets related to category typos or duplicate variations within 30 days of launch

## Risks and Mitigations

| Risk | Impact | Mitigation |
|------|--------|-----------|
| Existing free-text values have typos, casing, or whitespace variations that complicate migration | Data quality issues and potential loss of grouping intent | Pre-migration audit script that normalizes values (trim, case-insensitive dedupe) and a report for admin review before the migration runs |
| Users resist the change from free-text to a bounded list | Lower adoption, more empty categories | Multi-select UI is discoverable with placeholder text and empty-state messaging; clear category labels reduce friction |
| Category proliferation (admins create too many similar categories) | Defeats the data-consistency goal | Phase 2 adds merge/rename tools. For MVP, rely on the soft-delete + usage guard, which surfaces what is actually in use |
| Backward-compatibility breakage with existing API consumers | Clients depending on the old behavior fail | Keep `GET /api/services/categories` working with the same response shape. Keep the `services.category` column nullable and present during the transition window |
| Pivot table orphaning if a category is hard-deleted | Linked services or expenses lose their categorization | Use soft-delete on categories and pivots, or block hard-delete when usage is greater than zero |

## Architecture Decision Records

- [ADR-001: Dedicated Category CRUDs](adrs/adr-001.md) — Adopt separate list pages for service and expense categories with full CRUD lifecycle, rather than a unified manager or inline-only approach.

## Open Questions

- Should the sidebar have one "Categorias" entry with a submenu/tabs, or two separate entries? (Decided at implementation time based on menu density and visual balance.)
- What is the exact deprecation path for the existing `services.category` column — keep nullable during the transition and drop in a follow-up migration, or drop immediately after the data migration?
- For the migration of monthly expense categories, should the fixed `Rule::in([...])` list values be auto-created as default `ExpenseCategory` records for every existing organization, or only created on demand?
