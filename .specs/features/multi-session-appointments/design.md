# Multi-Session Appointments — Design

**Spec:** `.specs/features/multi-session-appointments/spec.md`
**Context:** `.specs/features/multi-session-appointments/context.md`
**Status:** Draft

---

## Architecture Overview

A feature **substitui** a abstração de Pacotes por uma **coluna de agrupamento** (`appointments.series_id` UUID) e move a lógica de "N sessões" do controller `storeSeries` para o `store` normal de Appointments, com novo campo `sessions_count` no payload.

A geração de lançamentos passa a considerar `series_id`: apenas o appointment com menor `session_number` de uma série (que ainda não tem entry) pode gerar entry, e o valor é `N × service_price`.

```mermaid
graph TD
    UI[NewAppointmentModal] -->|POST /api/appointments<br/>sessions_count: 4| API[AppointmentController.store]
    API -->|cria 4 appointments<br/>mesmo series_id UUID| DB[(appointments)]
    API -->|retorna 4 + conflicts| UI

    UI2[AppointmentCard] -->|GET /api/appointments?date=X| LIST[AppointmentController.index]
    LIST -->|loadSessionNumbers<br/>por series_id| DB
    LIST -->|loadHasConflict| DB

    UI3[FinalizeAndChargeModal] -->|POST /api/daily-service-entries<br/>appointment_id=1st| ENTRY[DailyServiceEntryController.store]
    ENTRY -->|valida session_number=1<br/>gross_amount = N × price| DB2[(daily_service_entries)]

    API -.->|delega| EXISTING[AppointmentController.storeSeries<br/>removido]
```

### Fluxo end-to-end

1. **Frontend** (`NewAppointmentModal`): utilizador escolhe "Múltiplas sessões", define `sessions_count = 4`, data, hora, profissional, serviço. Preview mostra 4 datas.
2. **POST `/api/appointments`** com `sessions_count: 4`. Controller cria 4 appointments com mesmo `series_id` (UUID gerado server-side via `Str::orderedUuid()`), datas `D, D+7, D+14, D+21`, mesmo `starts_at`, `service_price` snapshot, `professional_amount`/`salon_amount` calculados.
3. **Conflitos**: detecta appointments existentes com mesmo `professional_id + appointment_date + starts_at` para cada uma das 4 datas. Retorna array `conflicts: [{session_index: 2, has_conflict: true, ...}]`. Frontend mostra resumo.
4. **Agenda** (`AppointmentController.index`): cada appointment da série aparece com badge `N/M` calculado por `session_number` (ordenado por data dentro do `series_id`).
5. **Finalizar 1ª sessão**: `FinalizeAndChargeModal` permite criar entry com `appointment_id` da 1ª sessão. Backend valida: `appointment.session_number === 1` e `appointment.daily_service_entry_id === null`. Entry tem `gross_amount = sessions_count × service_price`, `original_appointment_price = service_price`.
6. **2ª+ sessões**: marcadas como `completed` normalmente, mas **não exibem** o botão "Finalizar e Cobrar" (frontend omite quando `session_number > 1`).

---

## Code Reuse Analysis

### Componentes existentes a preservar

| Componente                                | Localização                                  | Como reaproveitar                                |
| ----------------------------------------- | -------------------------------------------- | ------------------------------------------------ |
| `Appointment::buildServiceSnapshot`       | `app/Http/Controllers/Api/AppointmentController.php:276` | Reusar para snapshot de preço em série            |
| `Appointment::getSessionNumberAttribute`  | `app/Models/Appointment.php:77`              | Refatorar para usar `series_id` em vez de FK     |
| `Appointment::getHasConflictAttribute`    | `app/Models/Appointment.php:113`             | Refatorar para usar `series_id` em vez de FK     |
| `loadSessionNumbers` Collection macro     | `app/Providers/AppServiceProvider.php:78`    | Trocar `package_purchase_id` → `series_id`       |
| `loadHasConflict` Collection macro        | `app/Providers/AppServiceProvider.php:122`   | Manter lógica, trocar referência                |
| `AppointmentCard.vue`                     | `resources/js/Components/Agenda/AppointmentCard.vue` | Trocar `isPackageAppointment` → `isSeriesAppointment`; badge `2/4` mantém |
| `NewAppointmentModal.vue`                 | `resources/js/Components/Agenda/NewAppointmentModal.vue` | Trocar bloco "Usar pacote" → "Múltiplas sessões" |
| `AppointmentController::storeSeries`      | `app/Http/Controllers/Api/AppointmentController.php:180` | Lógica migra para `store` (com flag)             |
| `useNavigation.ts`                        | `resources/js/composables/useNavigation.ts:65` | Remover item "Pacotes"                            |

### Componentes a criar

| Componente                                | Localização                                  | Propósito                                         |
| ----------------------------------------- | -------------------------------------------- | ------------------------------------------------- |
| Migration `refactor_multi_session`        | `database/migrations/2026_*_refactor_multi_session_appointments.php` | Drop packages + add `series_id`                   |
| `StoreAppointmentWithSessionsRequest`     | `app/Http/Requests/StoreAppointmentWithSessionsRequest.php` | Validação de `sessions_count` 1..52               |

---

## Components

### Backend

#### 1. `AppointmentController::store` (refatorado)

- **Purpose**: Criar 1 ou N agendamentos conforme `sessions_count`
- **Location**: `app/Http/Controllers/Api/AppointmentController.php`
- **Interfaces**:
  - `store(Request $request): JsonResponse`
    - Valida `sessions_count: 1..52, integer, sometimes` (default 1)
    - Se `sessions_count = 1`: comportamento atual (1 appointment)
    - Se `sessions_count > 1`: cria N appointments com mesmo `series_id` UUID, datas espaçadas 7 dias
    - Retorna `{ data: [...], conflicts: [...] }` quando N>1, ou `{ ...appointment }` quando N=1
- **Dependencies**: `StoreAppointmentWithSessionsRequest`, `Service`, `TenantManager`
- **Reuses**: `buildServiceSnapshot`, lógica de `storeSeries` existente

#### 2. `AppointmentController::storeSeries` (removido)

- Substituído pela lógica inline em `store`. Sem método separado.

#### 3. `Appointment` Model (refatorado)

- **Purpose**: Model do agendamento, agora com `series_id` em vez de `package_purchase_id`
- **Location**: `app/Models/Appointment.php`
- **Mudanças**:
  - Remove fillable: `package_purchase_id`, `package_session_used`
  - Adiciona fillable: `series_id`
  - Adiciona cast: `series_id` (string, sem cast especial)
  - Adiciona scope: `scopeInSeries($query, string $seriesId)` (helper)
  - Adiciona accessor: `getIsFirstSessionAttribute(): bool` (true se for o de menor `appointment_date` do seu `series_id`)
  - Refatora `getSessionNumberAttribute` para usar `series_id` em vez de `package_purchase_id`
  - Refatora `getHasConflictAttribute` para usar `series_id` em vez de `package_purchase_id`
  - Adiciona relação: `series()` para `self` (siblings — appointments com mesmo `series_id`)
- **Dependencies**: nenhuma nova
- **Reuses**: snapshot price logic

#### 4. `DailyServiceEntry` Model (refatorado)

- **Purpose**: Model do lançamento diário
- **Location**: `app/Models/DailyServiceEntry.php`
- **Mudanças**:
  - Remove fillable: `package_purchase_id`, `package_session_used`
  - Mantém `appointment_id` (FK para o appointment que gerou)
  - Adiciona scope: `scopeFirstSessionOnly` (filtra entries que vieram de 1ª sessão)
- **Reuses**: nada a reaproveitar

#### 5. `DailyServiceEntryController::store` (estendido)

- **Purpose**: Validar que apenas 1ª sessão gera entry
- **Location**: `app/Http/Controllers/Api/DailyServiceEntryController.php`
- **Mudanças**:
  - Adiciona validação: se `appointment_id` fornecido, o appointment deve ter `session_number = 1` (i.e., `is_first_session = true`). Se não, 422 com mensagem "Apenas a primeira sessão da série gera lançamento"
  - Calcula `gross_amount` = `N × service_price` quando `appointment.series_id` existe
  - Senão (sessão única, sem series_id), comportamento atual
- **Reuses**: `appointmentEntryExists`, `adjustCashRegisterExpectedAmount`

#### 6. `AppServiceProvider` Collection Macros (refatorados)

- **Purpose**: Manter helpers de sessão/conflito
- **Mudanças em `loadSessionNumbers`**:
  - Substituir `package_purchase_id` por `series_id`
  - Buscar siblings por `series_id` em vez de FK para `service_package_purchases`
  - Definir `sessions_total` baseado em `count(siblings) + 1` (incluindo o próprio) — ou, melhor, query `COUNT(*)` por `series_id`
- **Mudanças em `loadHasConflict`**:
  - Mesma lógica, mas considerar `series_id` em vez de `package_purchase_id`

#### 7. `StoreAppointmentWithSessionsRequest` (novo)

- **Purpose**: Validar payload de criação com/sem série
- **Location**: `app/Http/Requests/StoreAppointmentWithSessionsRequest.php`
- **Rules**:
  - `customer_id`: required, exists
  - `professional_id`: required, exists
  - `service_id`: required, exists
  - `appointment_date`: required, date
  - `starts_at`: required, date_format:H:i
  - `sessions_count`: sometimes, integer, min:1, max:52
- **Mensagens PT-BR** para todos os campos

#### 8. Migration `2026_*_refactor_multi_session_appointments`

- **Purpose**: Substituir schema de packages por `series_id`
- **Operações**:
  1. `Schema::table('appointments')`:
     - `dropForeign(['package_purchase_id'])`
     - `dropColumn(['package_purchase_id', 'package_session_used'])`
     - `addColumn('series_id')`: `uuid` (char(36)) nullable + index
  2. `Schema::table('daily_service_entries')`:
     - `dropForeign(['package_purchase_id'])`
     - `dropColumn(['package_purchase_id', 'package_session_used'])`
  3. `Schema::dropIfExists('service_package_usages')`
  4. `Schema::dropIfExists('service_package_purchases')`
  5. `Schema::dropIfExists('service_package_templates')`
- **`down()`**: inverte (recria packages, remove series_id) — para rollback em caso de problema
- **ATENÇÃO**: A migration `2026_05_28_000001_create_service_package_tables` também precisa ser **revertida** antes (drop manual) ou **deixada como "noop"** (se já rodamos a nova, ela conflita). **Decisão**: não modificar a antiga. A nova migration assume o estado pós-pacotes e é independente.

### Frontend

#### 9. `NewAppointmentModal.vue` (refatorado)

- **Purpose**: Modal de novo agendamento com opção de multi-sessões
- **Mudanças**:
  - Remove estado `usePackageSession`, `availablePackages`, `selectedPackageId`, `packageSeriesSessions`
  - Adiciona estado `sessionsCount` (default 1)
  - Adiciona UI: checkbox ou toggle "Múltiplas sessões" + input numérico (1-52) quando ativo
  - Adapta `previewSessions` para usar `sessionsCount` em vez de `selectedPackage.sessions_total`
  - Remove bloco de seleção de pacote
  - Adapta `saveAppointment` para enviar `sessions_count` em vez de `package_purchase_id` + `auto_schedule`
  - Mantém `seriesCascadeNote` e `seriesRescheduleWarning` (apenas adaptam referências)
- **Reuses**: `formatPreviewDate`, `groupedServices`, `selectedServiceSummary`

#### 10. `AppointmentCard.vue` (refatorado)

- **Purpose**: Card de agendamento na agenda
- **Mudanças**:
  - `isPackageAppointment` → `isSeriesAppointment` (computed: `appointment.series_id !== null`)
  - `hasConflict` mantém lógica
  - Badge `N/M` mantém estrutura
  - Aria labels atualizados (remover "pacote")

#### 11. `Appointments.vue` (refatorado)

- **Purpose**: Página de agenda
- **Mudanças**:
  - Remove import de `PhPackage` (se ficar sem uso)
  - Remove estado `packageSuggestion`, `pendingAppointmentId`, `pendingCustomerId`, `packageUseError`
  - Remove função `confirmPackageUse`, `declinePackageUse`
  - Remove bloco `v-if="packageSuggestion"` (modal de sugestão de pacote)
  - Adapta `onAppointmentSaved` para não precisar mais de `package_suggestion`

#### 12. `DailyEntries.vue` (refatorado)

- **Purpose**: Página de lançamentos
- **Mudanças** (simétricas a Appointments.vue):
  - Remove import de `PhPackage` (se ficar sem uso)
  - Remove estado `packageSuggestion`, `pendingEntryId`, `pendingCustomerId`
  - Remove função `confirmPackageUse`, `declinePackageUse`
  - Remove bloco `v-if="packageSuggestion"`
  - Adapta `saveEntry` para não esperar `package_suggestion`

#### 13. `Customer.vue` (refatorado)

- **Purpose**: Página de detalhe do cliente
- **Mudanças**:
  - Remove seção "Pacotes" que lista `service_package_purchases`
  - Adiciona (P3) listagem de séries futuras do cliente (opcional, ver spec)

#### 14. `useNavigation.ts` (refatorado)

- **Purpose**: Configuração do menu lateral
- **Mudanças**:
  - Remove item `{ name: 'Pacotes', href: '/pacotes', icon: PhPackage }`
  - Remove import de `PhPackage` (se ficar sem uso)

#### 15. `types/appointment.ts` (atualizado)

- **Purpose**: Tipos TypeScript compartilhados
- **Mudanças**:
  - `Appointment` interface: `package_purchase_id` → `series_id`; mantém `session_number` e `sessions_total`
  - `PackageSuggestion` interface: removida
  - `SaveResponse`: remove `package_suggestion`; mantém `data` e `conflicts`

---

## Data Models

### `appointments` (refatorado)

| Coluna                    | Tipo            | Nullable | Mudança                |
| ------------------------- | --------------- | -------- | ---------------------- |
| `id`                      | bigint          | no       | mantém                 |
| `organization_id`         | bigint          | no       | mantém                 |
| `customer_id`             | bigint          | no       | mantém                 |
| `professional_id`         | bigint          | no       | mantém                 |
| `service_id`              | bigint          | no       | mantém                 |
| `appointment_date`        | date            | no       | mantém                 |
| `starts_at`               | time            | no       | mantém                 |
| `ends_at`                 | time            | no       | mantém                 |
| `status`                  | string          | no       | mantém                 |
| `service_price`           | decimal(10,2)   | no       | mantém                 |
| `professional_percentage` | decimal(5,2)    | no       | mantém                 |
| `professional_amount`     | decimal(10,2)   | no       | mantém                 |
| `salon_amount`            | decimal(10,2)   | no       | mantém                 |
| `notes`                   | text            | yes      | mantém                 |
| `daily_service_entry_id`  | bigint          | yes      | mantém                 |
| **`series_id`**           | **char(36) UUID** | **yes** | **NOVO — index**       |
| ~~`package_purchase_id`~~ | ~~bigint~~      | ~~yes~~  | **REMOVIDO**           |
| ~~`package_session_used`~~| ~~boolean~~     | ~~yes~~  | **REMOVIDO**           |
| `created_at` / `updated_at` / `deleted_at` | timestamps | yes | mantém |

**Índices novos**:
- `appointments_series_id_index` em `series_id`

### `daily_service_entries` (refatorado)

| Coluna                     | Tipo           | Nullable | Mudança      |
| -------------------------- | -------------- | -------- | ------------ |
| `id`                       | bigint         | no       | mantém       |
| ... (manter todas)         |                |          |              |
| `appointment_id`           | bigint         | yes      | mantém       |
| `original_appointment_price` | decimal(10,2) | yes     | mantém       |
| ~~`package_purchase_id`~~  | ~~bigint~~     | ~~yes~~  | **REMOVIDO** |
| ~~`package_session_used`~~ | ~~boolean~~    | ~~yes~~  | **REMOVIDO** |

### Tabelas removidas

- `service_package_templates`
- `service_package_purchases`
- `service_package_usages`

---

## API Contracts

### `POST /api/appointments` (refatorado)

**Request**:
```json
{
  "customer_id": 1,
  "professional_id": 2,
  "service_id": 3,
  "appointment_date": "2026-07-01",
  "starts_at": "10:00",
  "sessions_count": 4,    // NOVO, optional, default 1, range 1-52
  "notes": "..."           // optional
}
```

**Response (N=1, sessão única)**:
```json
{
  "id": 100,
  "customer_id": 1,
  ... (appointment completo)
}
```
(igual ao atual)

**Response (N>1, série)**:
```json
{
  "data": [
    { "id": 100, "session_number": 1, "series_id": "uuid-...", ... },
    { "id": 101, "session_number": 2, "series_id": "uuid-...", ... },
    { "id": 102, "session_number": 3, "series_id": "uuid-...", ... },
    { "id": 103, "session_number": 4, "series_id": "uuid-...", ... }
  ],
  "conflicts": [
    { "session_index": 2, "appointment_id": 101, "has_conflict": true, "reason": "professional_slot_occupied" }
  ]
}
```

**Errors**:
- 422 `sessions_count` fora de [1, 52]
- 422 `customer_id`/`professional_id`/`service_id` não existem
- 422 (N>1) algum erro durante a transação (rollback de todos os N)

### `GET /api/appointments` (mantém contrato)

- Filtros existentes: `date`, `today`, `date_from`, `date_to`, `professional_id`, `status`
- **Remove** filtro: `package_purchase_id` (substituir mentalmente por `series_id`, mas optamos por não expor `series_id` como filtro por agora)
- Cada appointment no payload inclui `session_number`, `sessions_total`, `has_conflict`, `series_id`

### `POST /api/daily-service-entries` (estendido)

**Request** (mesmo que atual):
```json
{
  "customer_id": 1,
  "professional_id": 2,
  "service_id": 3,
  "appointment_id": 100,   // pode ser appointment de 1ª sessão de série
  "service_date": "2026-07-01",
  "gross_amount": 400,     // <- Frontend envia 400 (N × 100); backend valida e pode sobreescrever
  "professional_percentage": 40,
  "payment_status": "paid",
  "payment_method": "pix"
}
```

**Backend logic** (em `store`):
1. Se `appointment_id` fornecido:
   - Carrega appointment
   - Valida `appointment.status === 'completed'`
   - Valida `appointment.is_first_session === true` (senão, 422 "Apenas a primeira sessão gera lançamento")
   - Valida `appointment.daily_service_entry_id === null` (senão, 422 "Já existe lançamento para este agendamento")
   - Se `appointment.series_id !== null`:
     - `sessions_total = count(appointments WHERE series_id = X)`
     - `gross_amount = sessions_total × appointment.service_price` (sobrescreve input do frontend para garantir consistência)
     - `original_appointment_price = appointment.service_price`

### Rotas removidas

- `GET /api/service-package-templates` (e POST/PUT/DELETE)
- `GET /api/service-package-purchases` (e POST)
- `GET /api/customers/{id}/packages`
- `POST /api/customers/{id}/use-package`
- `GET /pacotes` (web)

---

## Error Handling Strategy

| Erro                                          | Handling                          | User Impact                                      |
| --------------------------------------------- | --------------------------------- | ------------------------------------------------ |
| `sessions_count` < 1 ou > 52                  | 422 validation error              | "Quantidade de sessões deve ser entre 1 e 52"    |
| Conflito ao criar série (data/hora ocupados)  | 201 com array `conflicts`         | UI mostra resumo: "4 sessões criadas, 1 conflito" |
| Tentar criar entry de sessão ≠ 1ª             | 422 validation error              | "Apenas a primeira sessão da série gera lançamento" |
| Tentar criar 2º entry para mesmo appointment  | 422 (FK unique + validação)       | "Já existe um lançamento para este agendamento"   |
| 1ª sessão cancelada, 2ª finalizada            | 422 ao tentar criar entry         | Decisão: 1ª cancelada "bloqueia" a geração até desmarcar |
| Migration rollback                            | Manual (rollback composer)        | N/A (operação de dev)                            |

---

## File Removal Plan

### Backend PHP (10 ficheiros)
- `app/Models/ServicePackageTemplate.php`
- `app/Models/ServicePackagePurchase.php`
- `app/Models/ServicePackageUsage.php`
- `app/Http/Controllers/Api/ServicePackageTemplateController.php`
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php`
- `app/Http/Controllers/Api/UsePackageSessionController.php`
- `app/Http/Requests/StoreServicePackageTemplateRequest.php`
- `app/Http/Requests/UpdateServicePackageTemplateRequest.php`
- `app/Http/Requests/StoreServicePackagePurchaseRequest.php`
- `app/Http/Requests/UsePackageSessionRequest.php`
- `app/Http/Requests/StoreAppointmentSeriesRequest.php` (substituído)
- `app/Policies/ServicePackageTemplatePolicy.php`
- `app/Policies/ServicePackagePurchasePolicy.php`
- `app/Services/PackageService.php`

### Frontend Vue/TS (4 ficheiros)
- `resources/js/Pages/Packages.vue`
- (Não há testes Vue; ignorar)

### Tests PHP (15+ ficheiros)
- `tests/Feature/Api/ServicePackageModelsTest.php`
- `tests/Feature/Api/UsePackageSessionControllerTest.php`
- `tests/Feature/Api/AppointmentPackageSuggestionTest.php`
- `tests/Feature/Api/DailyServiceEntryPackageSuggestionTest.php`
- `tests/Feature/Api/ServicePackageTemplateApiTest.php`
- `tests/Feature/Api/ServicePackageMigrationTest.php`
- `tests/Feature/Api/ServicePackagePurchaseControllerTest.php`
- `tests/Feature/Api/ServicePackageFormRequestTest.php`
- `tests/Feature/Api/ServicePackageRoutesTest.php`
- `tests/Feature/Api/PackageComponentTest.php`
- `tests/Feature/Api/CustomerPackageLedgerTest.php`
- `tests/Feature/Api/ServicePackageApiTest.php`
- `tests/Feature/Api/AppointmentPackageTest.php`
- `tests/Feature/Api/PackageServiceTest.php`
- `tests/Feature/Api/AppointmentSeriesTest.php` (atualizar, não remover — testa série)

### Rotas (a remover)
- `routes/api.php` linhas 70-73 (packages) e linha 41 (use-package)
- `routes/web.php` linhas 73-75 (route /pacotes)
- `routes/web.php` linha 65-66 (não — daily-entries mantém)

### Imports em `AppServiceProvider.php`
- Remover imports de `ServicePackagePurchase` (linha 16)
- Refatorar macros `loadSessionNumbers` e `loadHasConflict` para usar `series_id` em vez de `package_purchase_id`

---

## Tech Decisions

| Decisão                                         | Escolha                          | Rationale                                       |
| ----------------------------------------------- | -------------------------------- | ----------------------------------------------- |
| Tipo de identificador de série                  | UUID (`Str::orderedUuid`)        | Client-side generation, ordem temporal, melhor para InnoDB |
| Onde gerar UUID                                 | Backend (`AppointmentController::store`) | Consistência; frontend não precisa conhecer     |
| Onde calcular `session_number`                  | Backend (Eloquent accessor + Collection macro) | Performance + simplicidade (já existe)          |
| Onde validar conflito                           | Backend (`loadHasConflict` macro) | Autoridade única, evita race conditions         |
| Preço do lançamento (N × service_price)         | Backend override                 | Segurança (frontend pode enviar errado); evita inconsistência |
| N máximo                                        | 52                               | ~1 ano de sessões semanais                       |
| Hard delete de packages                         | Sim                              | Decisão de produto (substituir, não coexistir)   |
| Cascade em edição/exclusão                      | Não                              | Decisão de UX; simples, sem reordenação          |
| Manter `package_session_used` coluna            | Não (drop)                       | Não é usada no novo modelo                       |

---

## Performance Considerations

- **Índice em `series_id`**: Importante para queries que carregam siblings (session_number, conflict). Adicionado na migration.
- **`loadSessionNumbers` macro**: hoje faz N+1 queries potenciais. Refatorar para batch:
  ```php
  $seriesGroups = Appointment::whereIn('series_id', $seriesIds)
      ->orderBy('appointment_date')->orderBy('starts_at')->orderBy('id')
      ->select('id', 'series_id', 'appointment_date')
      ->get()
      ->groupBy('series_id')
      ->map(fn ($g) => $g->pluck('id')->values());
  ```
- **`loadHasConflict` macro**: já está otimizado (1 query EXISTS). Manter.

---

## Test Strategy

### Testes a REMOVER (referem-se a packages)
Ver lista em "File Removal Plan".

### Testes a ATUALIZAR
- `tests/Feature/Api/AppointmentApiTest.php`: adicionar casos com `sessions_count`
- `tests/Feature/Api/AppointmentSessionNumberTest.php`: trocar `package_purchase_id` por `series_id`
- `tests/Feature/Api/AppointmentHasConflictTest.php`: trocar referência
- `tests/Feature/Api/AppointmentSeriesTest.php`: trocar `package_purchase_id` por `sessions_count`
- `tests/Feature/Api/ServicePackageMigrationTest.php`: REMOVER
- `tests/Feature/Api/DatabaseSeederTest.php`: verificar se seeders têm packages (remover se houver)

### Testes a CRIAR
- `tests/Feature/Api/MultiSessionAppointmentTest.php`:
  - Criar série com `sessions_count = 3` → 3 appointments com mesmo `series_id`
  - Datas espaçadas exatamente 7 dias
  - Mesmos `customer_id`, `professional_id`, `service_id`, `starts_at`
  - `session_number` 1, 2, 3 ordenados por data
  - Conflito: criar appointment manual na data 2, depois criar série que cai nessa data → conflicts[1].has_conflict = true
  - `sessions_count = 0` → 422
  - `sessions_count = 53` → 422
- `tests/Feature/Api/MultiSessionDailyEntryTest.php`:
  - Criar série, finalizar 1ª, criar entry com `appointment_id` da 1ª → gross_amount = N × price
  - Tentar criar entry de 2ª sessão → 422
  - Tentar criar 2º entry para mesma 1ª → 422 (unique)
  - Entry de 1ª com `payment_status = paid` afeta `expected_amount` corretamente
- `tests/Feature/Api/AppointmentSeriesGroupingTest.php`:
  - `GET /api/appointments?date=...` retorna appointments com `session_number` e `sessions_total` corretos
  - `session_number` reflete ordem mesmo após reorder/delete
  - `has_conflict` calculado corretamente
- `tests/Unit/AppointmentModelTest.php`:
  - `isFirstSessionAttribute` retorna true apenas para 1ª
  - `getSessionNumberAttribute` retorna null para appointment sem `series_id`

### Gate check
- `composer run test` deve passar 100% (após atualização dos testes)
- `php artisan migrate:fresh && composer run test` deve funcionar
- Smoke test manual: criar série de 3, finalizar 1ª, gerar entry, ver badges

---

## Verification & Rollout

1. **Implementar** em branch `refactor/pacotes-de-servicos` (já ativa)
2. **Migration** primeiro (dropar packages, adicionar `series_id`)
3. **Backend models/controllers** (refatorar)
4. **Backend tests** (atualizar, criar novos)
5. **Frontend** (refatorar modal, card, página agenda, página entries, navegação)
6. **Smoke test manual**: 
   - Criar agendamento simples (N=1) → funciona como antes
   - Criar agendamento com N=4 → 4 appointments criados
   - Ver badge 2/4 na agenda
   - Finalizar 1ª sessão → gerar entry com valor total
   - Tentar finalizar 2ª sessão → não mostra "Finalizar e Cobrar"
   - Reagendar 2ª sessão quebrando intervalo → ver aviso
7. **Regression**: rodar `php artisan test --testsuite=Feature`
8. **Verificação final**: `cy-final-verify` (carga atual de verificação de skills)

---

## Out of Scope (re-affirmado)

- Visual design overhaul do modal (manter estilo atual)
- Notificações (vai para v0.6.0)
- Bulk operations (vai para backlog)
- Configurable intervals (decidido: 7 dias fixo)
