# Multi-Session Appointments — Tasks

> Atomic tasks with verification. Sequência desenhada para minimizar risco: dados primeiro (migration), depois models, controllers, tests, frontend, cleanup.

## Conventions

- `[P]` = pode rodar em paralelo com outras tasks `[P]` no mesmo grupo
- **Gate check** = comando que deve passar para a task ser considerada completa
- **Atomic commit** = cada task gera 1 commit (com mensagem `<scope>: <descrição>`)
- **Files** = lista explícita de ficheiros a criar/modificar/remover

## Dependency Graph

```
T01 (migration)
  ├─ T02 (models)
  │   └─ T03 (AppServiceProvider macros)
  │       └─ T04 (AppointmentController)
  │           └─ T05 (DailyServiceEntryController)
  │               └─ T06 (StoreAppointmentWithSessionsRequest)
  │                   └─ T07 (routes/api.php cleanup)
  │
  T08 (remove package models/policies/services) [P] com T09
  T09 (remove package controllers/requests) [P] com T08
  T10 (update existing tests) — depende T04
  T11 (create new tests) — depende T04, T05
  T12 (frontend: NewAppointmentModal) — depende T04 (API contract)
  T13 (frontend: AppointmentCard) [P] com T12
  T14 (frontend: Appointments.vue) [P] com T12
  T15 (frontend: DailyEntries.vue) [P] com T12
  T16 (frontend: Customer.vue + useNavigation) [P] com T12
  T17 (frontend types + useNavigation) [P] com T12
  T18 (remove Packages.vue + tests) — depende T08, T09
  T19 (final verification: cy-final-verify)
```

---

## T01 — Migration: drop packages, add `series_id`

**What**: Criar migration que dropa tabelas/columns de packages e adiciona `appointments.series_id` (UUID, nullable, indexado).

**Where**: `database/migrations/2026_06_22_120000_refactor_multi_session_appointments.php`

**Depends on**: — (primeira task)

**Reuses**: N/A (migration nova)

**Done when**:
- `php artisan migrate` aplica sem erro
- `php artisan migrate:fresh` também
- `SHOW TABLES LIKE 'service_package%'` retorna vazio
- Tabela `appointments` tem coluna `series_id` (char(36), nullable, indexada)

**Tests**: 
- Verificar via `php artisan tinker` ou teste de feature que schema está correto

**Gate check**:
```bash
php artisan migrate:fresh
php artisan db:show --counts   # appointments tem series_id, packages não existem
```

**Files**:
- CREATE: `database/migrations/2026_06_22_120000_refactor_multi_session_appointments.php`

**Commit**: `db(migration): drop packages schema, add appointments.series_id`

---

## T02 — Refactor `Appointment` model

**What**: Adicionar `series_id` ao fillable, remover `package_purchase_id` e `package_session_used`, refatorar accessors para usar `series_id`.

**Where**: `app/Models/Appointment.php`

**Depends on**: T01

**Reuses**: Lógica de `getSessionNumberAttribute` e `getHasConflictAttribute` existente

**Done when**:
- `$fillable` contém `series_id`, NÃO contém `package_purchase_id` nem `package_session_used`
- `getSessionNumberAttribute` usa `series_id`
- `getHasConflictAttribute` usa `series_id`
- Novo accessor `getIsFirstSessionAttribute` retorna true para 1ª sessão
- Novo scope `scopeInSeries($q, $seriesId)`

**Gate check**:
```bash
php artisan tinker --execute="echo \App\Models\Appointment::count();"
```

**Files**:
- MODIFY: `app/Models/Appointment.php`

**Commit**: `refactor(appointment): replace package_purchase_id with series_id`

---

## T03 — Refactor `AppServiceProvider` Collection macros

**What**: Atualizar `loadSessionNumbers` e `loadHasConflict` macros para usar `series_id` em vez de `package_purchase_id`.

**Where**: `app/Providers/AppServiceProvider.php`

**Depends on**: T02

**Reuses**: lógica de batch query existente

**Done when**:
- `Collection::loadSessionNumbers` agrupa por `series_id` em vez de `package_purchase_id`
- `Collection::loadHasConflict` aplica-se a appointments com `series_id` em vez de `package_purchase_id`
- Performance: 1 query para buscar siblings por `series_id` (batch)

**Gate check**:
```bash
php -l app/Providers/AppServiceProvider.php
php artisan tinker --execute="\$c = collect([]); \$c->loadSessionNumbers();"
```

**Files**:
- MODIFY: `app/Providers/AppServiceProvider.php`
- REMOVE (imports): imports de `ServicePackagePurchase` (se ficar sem uso)

**Commit**: `refactor(macros): use series_id for session_number and conflict`

---

## T04 — Refactor `AppointmentController::store` para suportar `sessions_count`

**What**: Modificar `store` para aceitar `sessions_count` (1-52) e criar N appointments com mesmo `series_id` UUID.

**Where**: `app/Http/Controllers/Api/AppointmentController.php`

**Depends on**: T02, T03

**Reuses**: `buildServiceSnapshot`, lógica de `storeSeries` (movida inline)

**Done when**:
- `POST /api/appointments` com `sessions_count: 4` cria 4 appointments com mesmo `series_id` UUID
- Datas espaçadas 7 dias
- `session_number` calculado para cada um (1, 2, 3, 4)
- `conflicts` array identifica sessões com conflito
- `sessions_count: 1` (ou omitido) mantém comportamento atual (1 appointment)
- `sessions_count: 0` ou `> 52` retorna 422
- `storeSeries` é REMOVIDO (substituído)
- Response shape: `{ data: [...], conflicts: [...] }` quando N>1; appointment direto quando N=1

**Tests** (incluídos em T10/T11):
- Caso de uso descrito em spec US-01
- Boundary tests (0, 52, 53)
- Conflict detection

**Gate check**:
```bash
php -l app/Http/Controllers/Api/AppointmentController.php
php artisan test --filter=AppointmentApiTest
```

**Files**:
- MODIFY: `app/Http/Controllers/Api/AppointmentController.php`
- (Opcional) MODIFY: `routes/api.php` (se houver `storeSeries` route — não há; usa mesmo POST)

**Commit**: `feat(appointments): native multi-session support via sessions_count`

---

## T05 — Refactor `DailyServiceEntryController` para suportar entry de 1ª sessão

**What**: Modificar `store` para validar que `appointment_id` pertence à 1ª sessão da série, calcular `gross_amount = N × service_price`.

**Where**: `app/Http/Controllers/Api/DailyServiceEntryController.php`

**Depends on**: T02 (precisa do `isFirstSessionAttribute`)

**Reuses**: `appointmentEntryExists`, `adjustCashRegisterExpectedAmount`

**Done when**:
- Se `appointment_id` fornecido e `appointment.is_first_session === false` → 422 "Apenas a primeira sessão gera lançamento"
- Se `appointment.series_id` existe e appointment é 1ª:
  - `gross_amount` = `count(siblings) × service_price` (sobrescreve input)
  - `original_appointment_price` = `service_price`
- Se appointment sem `series_id` (sessão única) → comportamento atual
- 2ª tentativa de criar entry para mesmo appointment → 422

**Tests**: incluídos em T11

**Gate check**:
```bash
php -l app/Http/Controllers/Api/DailyServiceEntryController.php
php artisan test --filter=DailyServiceEntry
```

**Files**:
- MODIFY: `app/Http/Controllers/Api/DailyServiceEntryController.php`
- MODIFY: `app/Models/DailyServiceEntry.php` (remover `package_purchase_id` e `package_session_used` do fillable)

**Commit**: `feat(daily-entries): first session generates entry with total value`

---

## T06 — Create `StoreAppointmentWithSessionsRequest`

**What**: Novo FormRequest para validar payload de criação de appointment com/sem série.

**Where**: `app/Http/Requests/StoreAppointmentWithSessionsRequest.php`

**Depends on**: T04 (precisa do controller para usar)

**Reuses**: mensagens PT-BR do `StoreAppointmentSeriesRequest` (referência)

**Done when**:
- Valida `sessions_count: sometimes, integer, min:1, max:52`
- Valida demais campos (customer, professional, service, date, time)
- Mensagens de erro em PT-BR
- `StoreAppointmentSeriesRequest.php` é REMOVIDO (substituído)

**Gate check**:
```bash
php -l app/Http/Requests/StoreAppointmentWithSessionsRequest.php
```

**Files**:
- CREATE: `app/Http/Requests/StoreAppointmentWithSessionsRequest.php`
- REMOVE: `app/Http/Requests/StoreAppointmentSeriesRequest.php`

**Commit**: `feat(requests): new StoreAppointmentWithSessionsRequest with sessions_count validation`

---

## T07 — Cleanup `routes/api.php` e `routes/web.php`

**What**: Remover rotas de packages, manter apenas rotas de appointments/daily-entries.

**Where**: `routes/api.php`, `routes/web.php`

**Depends on**: T04 (AppointmentController refatorado), T08/T09 (controllers removidos)

**Reuses**: N/A

**Done when**:
- `routes/api.php` NÃO contém: `service-package-templates`, `service-package-purchases`, `customers/{id}/packages`, `customers/{id}/use-package`
- `routes/web.php` NÃO contém rota `/pacotes`
- `php artisan route:list | grep package` retorna vazio

**Gate check**:
```bash
php artisan route:list | grep -iE "package|pacotes"
# esperado: empty
```

**Files**:
- MODIFY: `routes/api.php`
- MODIFY: `routes/web.php`

**Commit**: `refactor(routes): remove package endpoints`

---

## T08 — Remove package models e policies

**What**: Deletar models e policies de packages (3 models + 2 policies).

**Where**: `app/Models/`, `app/Policies/`

**Depends on**: T01 (tabelas removidas)

**Reuses**: N/A

**Done when**:
- Ficheiros eliminados (ver lista)
- `grep -r "ServicePackage" app/` retorna vazio
- `composer dump-autoload` não reclama

**Gate check**:
```bash
grep -rE "ServicePackage|ServicePackageTemplate|ServicePackagePurchase|ServicePackageUsage" app/ --include="*.php"
# esperado: empty
```

**Files** (DELETE):
- `app/Models/ServicePackageTemplate.php`
- `app/Models/ServicePackagePurchase.php`
- `app/Models/ServicePackageUsage.php`
- `app/Policies/ServicePackageTemplatePolicy.php`
- `app/Policies/ServicePackagePurchasePolicy.php`

**Commit**: `refactor: remove package models and policies`

---

## T09 — Remove package controllers, requests, services

**What**: Deletar controllers, requests, services de packages (3 controllers + 4 requests + 1 service).

**Where**: `app/Http/Controllers/Api/`, `app/Http/Requests/`, `app/Services/`

**Depends on**: T01

**Reuses**: N/A (paralelo com T08)

**Done when**:
- Ficheiros eliminados
- `grep -r "ServicePackage\|PackageService\|UsePackage" app/ --include="*.php"` retorna vazio
- `composer dump-autoload` não reclama

**Gate check**:
```bash
grep -rE "ServicePackage|PackageService|UsePackage" app/ --include="*.php"
# esperado: empty
```

**Files** (DELETE):
- `app/Http/Controllers/Api/ServicePackageTemplateController.php`
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php`
- `app/Http/Controllers/Api/UsePackageSessionController.php`
- `app/Http/Requests/StoreServicePackageTemplateRequest.php`
- `app/Http/Requests/UpdateServicePackageTemplateRequest.php`
- `app/Http/Requests/StoreServicePackagePurchaseRequest.php`
- `app/Http/Requests/UsePackageSessionRequest.php`
- `app/Services/PackageService.php`

**Commit**: `refactor: remove package controllers, requests, and PackageService`

---

## T10 — Update existing tests

**What**: Atualizar testes que referenciam packages para usar `series_id` / `sessions_count`.

**Where**: `tests/Feature/Api/`

**Depends on**: T04 (controller refatorado)

**Reuses**: N/A

**Done when**:
- `tests/Feature/Api/AppointmentApiTest.php` — adicionar casos com `sessions_count`
- `tests/Feature/Api/AppointmentSessionNumberTest.php` — trocar `package_purchase_id` por `series_id`
- `tests/Feature/Api/AppointmentHasConflictTest.php` — trocar referência
- `tests/Feature/Api/AppointmentSeriesTest.php` — usar `sessions_count` em vez de `package_purchase_id`
- `tests/Feature/DatabaseSeederTest.php` — verificar/ajustar se seeders têm packages

**Tests removidos** (lista em T18, mas alguns podem ser removidos aqui):
- `ServicePackageMigrationTest` → REMOVER (testa migration que não existe mais)

**Gate check**:
```bash
php artisan test --filter=Appointment
# esperado: passa
```

**Files**:
- MODIFY: `tests/Feature/Api/AppointmentApiTest.php`
- MODIFY: `tests/Feature/Api/AppointmentSessionNumberTest.php`
- MODIFY: `tests/Feature/Api/AppointmentHasConflictTest.php`
- MODIFY: `tests/Feature/Api/AppointmentSeriesTest.php`
- MODIFY (se aplicável): `tests/Feature/DatabaseSeederTest.php`
- REMOVE: `tests/Feature/Api/ServicePackageMigrationTest.php`

**Commit**: `test(appointments): migrate package-related tests to series_id`

---

## T11 — Create new tests for multi-session behavior

**What**: Criar testes que cobrem o comportamento de multi-sessão e geração de entry.

**Where**: `tests/Feature/Api/`

**Depends on**: T04, T05

**Reuses**: patterns de `AppointmentApiTest`

**Done when**:
- `MultiSessionAppointmentTest.php`:
  - Criar série de 3, verificar 3 appointments com mesmo `series_id`
  - Datas espaçadas 7 dias
  - `session_number` 1, 2, 3
  - Conflito: criar appointment manual, depois série conflitante → `conflicts[1].has_conflict = true`
  - `sessions_count: 0` → 422
  - `sessions_count: 53` → 422
  - `sessions_count: 1` (ou omitido) → 1 appointment
- `MultiSessionDailyEntryTest.php`:
  - Série de 3, finalizar 1ª, criar entry → `gross_amount = 3 × price`
  - Tentar entry de 2ª sessão → 422
  - Tentar 2º entry para mesma 1ª → 422
  - Entry afeta `expected_amount` do caixa

**Gate check**:
```bash
php artisan test --filter=MultiSession
# esperado: passa
```

**Files**:
- CREATE: `tests/Feature/Api/MultiSessionAppointmentTest.php`
- CREATE: `tests/Feature/Api/MultiSessionDailyEntryTest.php`

**Commit**: `test: add multi-session appointment and entry test coverage`

---

## T12 — Frontend: refactor `NewAppointmentModal.vue`

**What**: Substituir bloco "Usar pacote" por "Múltiplas sessões". Remover dependências de `package_purchase_id` e `auto_schedule`.

**Where**: `resources/js/Components/Agenda/NewAppointmentModal.vue`

**Depends on**: T04 (API contract definido)

**Reuses**: `previewSessions` computed (adaptar para usar `sessionsCount`), `seriesCascadeNote`/`seriesRescheduleWarning` (manter)

**Done when**:
- UI tem checkbox "Múltiplas sessões" + input numérico (1-52) quando ativo
- Preview mostra N datas a 7 dias
- `saveAppointment` envia `sessions_count` (N) em vez de `package_purchase_id` + `auto_schedule`
- Remove estados: `usePackageSession`, `availablePackages`, `selectedPackageId`, `packageSeriesSessions`
- Remove funções: `enablePackageSession`, `disablePackageSession`, `onPackageChange`, `fetchAvailablePackages`, `fetchPackageSeriesSessions`
- `summaryDescription` ainda funciona com `conflicts` (estrutura mantida)

**Gate check**:
```bash
npm run check:imports
npx tsc --noEmit
```

**Files**:
- MODIFY: `resources/js/Components/Agenda/NewAppointmentModal.vue`

**Commit**: `feat(ui): replace package session with multi-session in appointment modal`

---

## T13 — Frontend: refactor `AppointmentCard.vue`

**What**: Trocar `isPackageAppointment` por `isSeriesAppointment` baseado em `series_id`.

**Where**: `resources/js/Components/Agenda/AppointmentCard.vue`

**Depends on**: T04 (API retorna `series_id`)

**Reuses**: lógica de badge de sessão existente

**Done when**:
- `isSeriesAppointment` computed: `appointment.series_id != null`
- Badge `N/M` funciona idêntico
- Badge de conflito funciona idêntico
- Aria labels atualizados (remover "pacote")

**Gate check**:
```bash
npx tsc --noEmit
```

**Files**:
- MODIFY: `resources/js/Components/Agenda/AppointmentCard.vue`

**Commit**: `refactor(ui): appointment card uses series_id instead of package_purchase_id`

---

## T14 — Frontend: refactor `Appointments.vue`

**What**: Remover modal de `packageSuggestion` e lógica associada.

**Where**: `resources/js/Pages/Appointments.vue`

**Depends on**: T12 (modal alinhado), T13 (card)

**Reuses**: N/A (paralelo com T15-T17)

**Done when**:
- Remove estado: `packageSuggestion`, `pendingAppointmentId`, `pendingCustomerId`, `packageUseError`
- Remove funções: `confirmPackageUse`, `declinePackageUse`
- Remove bloco `v-if="packageSuggestion"` (modal)
- `onAppointmentSaved` não processa mais `package_suggestion`
- Import de `PhPackage` removido (se ficar sem uso)

**Gate check**:
```bash
npx tsc --noEmit
npm run check:imports
```

**Files**:
- MODIFY: `resources/js/Pages/Appointments.vue`

**Commit**: `refactor(ui): remove package suggestion modal from agenda`

---

## T15 — Frontend: refactor `DailyEntries.vue`

**What**: Remover modal de `packageSuggestion` e lógica associada.

**Where**: `resources/js/Pages/DailyEntries.vue`

**Depends on**: T12 (paralelo com T14)

**Reuses**: N/A

**Done when**:
- Remove estado: `packageSuggestion`, `pendingEntryId`, `pendingCustomerId`
- Remove funções: `confirmPackageUse`, `declinePackageUse`
- Remove bloco `v-if="packageSuggestion"`
- `saveEntry` não processa mais `package_suggestion`
- Import de `PhPackage` removido

**Gate check**:
```bash
npx tsc --noEmit
```

**Files**:
- MODIFY: `resources/js/Pages/DailyEntries.vue`

**Commit**: `refactor(ui): remove package suggestion modal from daily entries`

---

## T16 — Frontend: refactor `Customer.vue`

**What**: Remover seção "Pacotes" que lista `service_package_purchases`. (P3 opcional: adicionar listagem de séries.)

**Where**: `resources/js/Pages/Customer.vue`

**Depends on**: T12 (paralelo com T14, T15)

**Reuses**: N/A

**Done when**:
- Remove seção que chama `service_package_purchases`
- Remove fetch de packages
- UI continua funcional

**Gate check**:
```bash
npx tsc --noEmit
```

**Files**:
- MODIFY: `resources/js/Pages/Customer.vue`

**Commit**: `refactor(ui): remove packages section from customer page`

---

## T17 — Frontend: refactor `types/appointment.ts` e `useNavigation.ts`

**What**: Atualizar tipos TS e remover "Pacotes" do menu.

**Where**: `resources/js/types/appointment.ts`, `resources/js/composables/useNavigation.ts`

**Depends on**: T12 (paralelo)

**Reuses**: N/A

**Done when**:
- `types/appointment.ts`:
  - `Appointment` interface: `package_purchase_id` → `series_id`
  - `PackageSuggestion` interface: REMOVIDA
  - `SaveResponse` interface: `package_suggestion` removido
- `useNavigation.ts`:
  - Remove item "Pacotes"
  - Remove import de `PhPackage`

**Gate check**:
```bash
npx tsc --noEmit
```

**Files**:
- MODIFY: `resources/js/types/appointment.ts`
- MODIFY: `resources/js/composables/useNavigation.ts`

**Commit**: `refactor(ui): update appointment types and remove Packages from menu`

---

## T18 — Remove `Packages.vue` e tests de packages

**What**: Deletar página Vue de packages e tests específicos de packages (que não foram atualizados em T10).

**Where**: `resources/js/Pages/Packages.vue`, `tests/Feature/Api/`

**Depends on**: T08, T09 (controllers removidos), T10 (tests atualizados)

**Reuses**: N/A

**Done when**:
- Ficheiros eliminados (ver lista)
- `grep -r "ServicePackage\|package" resources/js/ --include="*.vue"` retorna apenas usos legítimos (não de packages)
- `grep -r "ServicePackage\|PackageService" tests/ --include="*.php"` retorna vazio

**Gate check**:
```bash
ls resources/js/Pages/Packages.vue 2>&1  # expected: not found
ls tests/Feature/Api/ServicePackage*.php 2>&1  # expected: not found
```

**Files** (DELETE):
- `resources/js/Pages/Packages.vue`
- `tests/Feature/Api/ServicePackageModelsTest.php`
- `tests/Feature/Api/UsePackageSessionControllerTest.php`
- `tests/Feature/Api/AppointmentPackageSuggestionTest.php`
- `tests/Feature/Api/DailyServiceEntryPackageSuggestionTest.php`
- `tests/Feature/Api/ServicePackageTemplateApiTest.php`
- `tests/Feature/Api/ServicePackagePurchaseControllerTest.php`
- `tests/Feature/Api/ServicePackageFormRequestTest.php`
- `tests/Feature/Api/ServicePackageRoutesTest.php`
- `tests/Feature/Api/PackageComponentTest.php`
- `tests/Feature/Api/CustomerPackageLedgerTest.php`
- `tests/Feature/Api/ServicePackageApiTest.php`
- `tests/Feature/Api/AppointmentPackageTest.php`
- `tests/Feature/Api/PackageServiceTest.php`

**Commit**: `refactor: remove Packages.vue and package-specific tests`

---

## T19 — Final verification (cy-final-verify)

**What**: Rodar suite completa de testes + smoke test manual + verificar que nenhuma referência a packages sobreviveu.

**Depends on**: TODAS as tasks anteriores

**Reuses**: skill `cy-final-verify` (se disponível)

**Done when**:
- `php artisan migrate:fresh` + `composer run test` passa 100%
- `npm run check:imports` passa
- `npx tsc --noEmit` passa
- `npm run build` (se aplicável) passa
- `grep -rE "ServicePackage|package_purchase_id|service_package_|pacotes|UsePackage" . --include="*.php" --include="*.vue" --include="*.ts"` retorna vazio
- Smoke test manual documentado:
  - Criar agendamento simples (N=1)
  - Criar agendamento com N=4
  - Ver badge 2/4 na agenda
  - Finalizar 1ª sessão, gerar entry
  - Tentar gerar entry de 2ª sessão → erro
  - Reagendar 2ª sessão quebrando intervalo → ver aviso

**Gate check**:
```bash
composer run test
npm run check:imports
npx tsc --noEmit
grep -rE "ServicePackage|package_purchase_id|service_package_|pacotes|UsePackage" . \
  --include="*.php" --include="*.vue" --include="*.ts" \
  | grep -v "\.specs/\|node_modules/\|vendor/" \
  # esperado: empty
```

**Files**: N/A (verificação)

**Commit**: N/A (relatório)

---

## Summary

- **Total tasks**: 19
- **Parallel groups**: T08+T09 (removal); T12+T13+T14+T15+T16+T17 (frontend)
- **Sequential critical path**: T01 → T02 → T03 → T04 → T05/T06 → T07 → T10 → T11 → T12-T17 → T18 → T19
- **Estimated commits**: 18 (T19 não commita)
- **Backwards compat**: NÃO (destructive migration por decisão do utilizador)
- **Rollback strategy**: `down()` da nova migration restaura packages; frontend rollback via git revert do último batch de commits frontend

## Risks & Mitigations

| Risco                                                | Mitigação                                                                              |
| ---------------------------------------------------- | -------------------------------------------------------------------------------------- |
| Migration falha em produção com packages existentes  | Migration inclui `down()` que restaura; orientar deploy a fazer backup antes           |
| Frontend quebra por import residual                 | `npm run check:imports` + `npx tsc --noEmit` no gate de cada task frontend             |
| Testes de outros módulos referenciam packages        | T10 audita e atualiza; gate check por `grep` em T19                                    |
| Performance da query de siblings por series_id       | Índice em `series_id` (T01); T03 usa batch query                                       |
| Comportamento de "Finalizar e Cobrar" não oculto p/ 2ª+ sessões | Frontend omite via `v-if` em `AppointmentCard.vue` (verificado em T13)        |
| Decisão edge case (1ª cancelada) confunde utilizador | Documentado em `context.md`; mensagem clara na UI ao tentar criar entry                |
