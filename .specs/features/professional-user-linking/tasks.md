# Professional↔User Linking Tasks

**Spec**: `.specs/features/professional-user-linking/spec.md`
**Status**: Done — all 7 tasks (T1–T7) shipped 2026-07-21

---

## Execution Plan

### Phase 1: Schema + Model (Sequential)

```
T1 → T2
```

### Phase 2: Backend endpoints (Sequential — T3/T4/T5 all touch ProfessionalController/routes/ReportsController area)

```
T2 → T3 → T4 → T5
```

### Phase 3: Frontend (Sequential, depends on Phase 2)

```
T5 → T6
```

### Phase 4: Docs (Sequential, last)

```
T6 → T7
```

---

## Task Breakdown

### T1: Add `user_id` to `professionals` (migration)

**What**: New migration adding nullable `user_id` FK (`nullOnDelete`) to `professionals`, plus a
unique index on `(organization_id, user_id)` to enforce one-professional-per-user-per-org.
**Where**: `database/migrations/2026_07_20_HHMMSS_add_user_id_to_professionals_table.php`
**Depends on**: None
**Reuses**: Migration style from `2026_04_24_023816_create_professionals_table.php`
(`$table->foreignId(...)->constrained()->...`)
**Requirement**: LINK-01, LINK-02

**Done when**:
- [ ] Column `user_id` nullable, FK to `users.id`, `nullOnDelete()`
- [ ] Unique index `(organization_id, user_id)`
- [ ] `php artisan migrate:fresh` runs clean (SQLite in-memory test DB)

**Tests**: none (schema-only; behavior verified via T3/T4 feature tests)
**Gate**: build (`php artisan migrate:fresh` + no errors)

**Commit**: `feat(professionals): add user_id column linking professionals to users`

---

### T2: `Professional` model — `user_id` fillable + `user()` relation

**What**: Add `user_id` to `$fillable` and a `user(): BelongsTo` relation on `Professional`.
**Where**: `app/Models/Professional.php`
**Depends on**: T1
**Reuses**: Existing `belongsTo` patterns in other models (e.g. `DailyServiceEntry::professional()`)
**Requirement**: LINK-01

**Done when**:
- [ ] `user_id` in `$fillable`
- [ ] `user(): BelongsTo` relation defined
- [ ] No test regressions: `php artisan test --filter=ProfessionalTest` (if exists) or
      `php artisan test tests/Unit/Models` green

**Tests**: none (model-only; exercised by T3/T4 feature tests)
**Gate**: quick

**Commit**: (bundled into T1's commit — same deliverable, schema+model together)

---

### T3: `GET /api/organization/users` endpoint

**What**: New tenant-scoped endpoint returning users of the current organization with `id`,
`name`, `email`, `role` (from `organization_user` pivot), for the "Usuário vinculado" dropdown.
**Where**: `app/Http/Controllers/Api/OrganizationUserController.php` (new, `index` only),
`routes/api.php`
**Depends on**: T2
**Reuses**: `TenantManager::getCurrentTenant()`, `Organization::users()` relation (confirm it
mirrors `User::organizations()` before use — check `app/Models/Organization.php`)
**Requirement**: LINK-05

**Done when**:
- [ ] Endpoint returns array of `{id, name, email, role}` for users belonging to
      `TenantManager::getCurrentTenant()`
- [ ] Respects tenant boundary — users from other organizations never appear
- [ ] Feature test: `tests/Feature/Api/OrganizationUserApiTest.php` — lists users, asserts role
      field present, asserts tenant isolation
- [ ] Gate check passes: `php artisan test --filter=OrganizationUserApiTest`
- [ ] Test count: ≥3 tests pass

**Tests**: feature
**Gate**: quick

**Commit**: `feat(organization): add endpoint listing users of the current organization`

---

### T4: `ProfessionalController` accepts and validates `user_id`

**What**: `store`/`update` accept optional `user_id`; validate it belongs to the current
organization and isn't already linked to another `Professional` in the same org.
**Where**: `app/Http/Controllers/Api/ProfessionalController.php`
**Depends on**: T3
**Reuses**: Existing inline `$request->validate([...])` pattern (no FormRequest classes exist for
Professional today — stay consistent, don't introduce one)
**Requirement**: LINK-01, LINK-02, LINK-03, LINK-04

**Done when**:
- [ ] `user_id` validation: `nullable|integer|exists:users,id` plus a custom rule/closure checking
      (a) the user belongs to the current organization, (b) no other `Professional` in this org
      already has this `user_id` (excluding the current professional on update)
- [ ] Sending `user_id: null` on update clears the link
- [ ] Feature tests added to existing `tests/Feature/Api/ProfessionalApiTest.php` (or equivalent —
      confirm exact filename first) covering AC1.1–AC1.4 from spec.md
- [ ] Gate check passes: `php artisan test --filter=Professional`
- [ ] Test count: at least 4 new tests pass, no existing tests broken

**Tests**: feature
**Gate**: quick

**Commit**: `feat(professionals): validate and persist user_id linking on store/update`

---

### T5: `ReportsController::professionalsPerformance` filters by role/link

**What**: Admin (`$user->isAdmin($orgId)`) keeps seeing all professionals; a non-admin user sees
only the `Professional` row where `user_id === auth()->id()`, or an empty array if unlinked.
**Where**: `app/Http/Controllers/Api/ReportsController.php` (method `professionalsPerformance`)
**Depends on**: T4
**Reuses**: Existing `professionalsPerformance()` from v0.5.5, `User::isAdmin()`
**Requirement**: LINK-06, LINK-07, LINK-08

**Done when**:
- [ ] Admin request: unchanged behavior (all active professionals)
- [ ] Attendant linked to Professional A: response contains only A
- [ ] Attendant with no link: response is `[]`
- [ ] Feature tests added to `tests/Feature/Api/ReportsProfessionalsPerformanceTest.php`
- [ ] Gate check passes: `php artisan test --filter=ReportsProfessionalsPerformanceTest`
- [ ] Test count: 8 existing + at least 3 new = 11 pass

**Tests**: feature
**Gate**: quick

**Commit**: `feat(reports): restrict professional performance to own data for linked attendants`

---

### T6: Frontend — "Usuário vinculado" dropdown in Professional edit form

**What**: Add an optional select in the professional create/edit form (fetch options from
`GET /api/organization/users`, submit as `user_id`).
**Where**: `resources/js/Pages/Professionals.vue` (confirm exact filename/path first)
**Depends on**: T5
**Reuses**: Existing form/modal patterns already in that page

**Done when**:
- [ ] Dropdown lists org users (name + role), including a "Nenhum" / empty option to unlink
- [ ] Selecting a user and saving persists `user_id` via existing save call
- [ ] `npm run check:imports` clean
- [ ] `npm run build` clean

**Tests**: none (no Vue test runner configured in this project — verified via build + imports check,
consistent with v0.5.5's Reports.vue tab which also shipped without a component test)
**Gate**: build

**Commit**: `feat(professionals): add linked-user dropdown to professional form`

---

### T7: Docs sync

**What**: Update `.specs/project/ROADMAP.md`, `.specs/project/STATE.md` (resolve the AD-005
deferred idea), and `spec.md`/`tasks.md` traceability statuses to Verified.
**Where**: `.specs/project/ROADMAP.md`, `.specs/project/STATE.md`,
`.specs/features/professional-user-linking/spec.md`
**Depends on**: T6

**Done when**:
- [ ] ROADMAP.md has a shipped entry for this feature
- [ ] STATE.md's deferred idea (from AD-005) marked resolved, new AD entry added
- [ ] spec.md traceability table all "Verified"

**Tests**: none
**Gate**: none (docs only)

**Commit**: `docs(professionals): mark professional-user-linking as shipped`

---

## Parallel Execution Map

All tasks are sequential — each depends on the schema/endpoint the previous one adds, and the
Professional edit form (T6) needs the org-users endpoint (T3) and validated `user_id` field (T4)
to exist first. No `[P]` tasks in this feature.

```
T1 ─→ T2 ─→ T3 ─→ T4 ─→ T5 ─→ T6 ─→ T7
```

---

## Task Granularity Check

| Task | Scope                                   | Status      |
| ---- | ---------------------------------------- | ----------- |
| T1   | 1 migration                              | ✅ Granular |
| T2   | 1 model (fillable + 1 relation)          | ✅ Granular |
| T3   | 1 controller + 1 route                  | ✅ Granular |
| T4   | 1 controller's 2 methods (store/update) | ✅ Granular |
| T5   | 1 controller method                     | ✅ Granular |
| T6   | 1 Vue page's form section               | ✅ Granular |
| T7   | Docs only                                | ✅ Granular |

## Diagram-Definition Cross-Check

| Task | Depends On (body) | Diagram Shows | Status |
| ---- | ------------------ | -------------- | ------ |
| T1   | None                | None           | ✅ Match |
| T2   | T1                  | T1→T2          | ✅ Match |
| T3   | T2                  | T2→T3          | ✅ Match |
| T4   | T3                  | T3→T4          | ✅ Match |
| T5   | T4                  | T4→T5          | ✅ Match |
| T6   | T5                  | T5→T6          | ✅ Match |
| T7   | T6                  | T6→T7          | ✅ Match |

## Test Co-location Validation

| Task | Code Layer Created/Modified              | Requires    | Task Says | Status |
| ---- | ------------------------------------------ | ----------- | --------- | ------ |
| T1   | Migration (schema)                          | none        | none      | ✅ OK |
| T2   | Model relation/fillable                     | none        | none      | ✅ OK |
| T3   | New API endpoint                            | feature     | feature   | ✅ OK |
| T4   | Controller validation logic                 | feature     | feature   | ✅ OK |
| T5   | Controller filtering logic                  | feature     | feature   | ✅ OK |
| T6   | Vue form (no test runner in this project)   | none        | none      | ✅ OK |
| T7   | Docs                                        | none        | none      | ✅ OK |

No project TESTING.md exists yet; test conventions follow the established pattern already used by
v0.5.5 and every other feature in this codebase (Feature tests via `php artisan test`, no
frontend component test runner configured).
