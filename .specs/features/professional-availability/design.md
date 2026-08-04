# Disponibilidade do Profissional — Design

**Spec**: `.specs/features/professional-availability/spec.md`
**Status**: Draft

---

## Architecture Overview

Duas fontes de dados novas (grade de funcionamento do salão, bloqueios pontuais de profissional) e
um serviço que as combina com a checagem de sobreposição de agendamentos existentes — reaproveitando
o mesmo padrão de "query em lote via `Collection::macro`" que `has_conflict` já usa para evitar N+1
numa lista paginada. `has_conflict` continua existindo como está hoje (badge de dupla-marcação,
escopo restrito a agendamentos de série) — só sua matemática de sobreposição é corrigida (G4). A
nova flag `outside_availability` é um conceito mais amplo, aplicável a qualquer agendamento (série
ou avulso), calculada pelo `AvailabilityChecker`.

```mermaid
graph TD
    A[Admin: PUT /api/organization/business-hours] --> B[(business_hours: 7 linhas)]
    C[Usuário: POST /professionals/id/time-blocks] --> D[(professional_time_blocks)]

    E[AvailabilityChecker::isAvailable] --> B
    E --> D
    E --> F[appointments existentes — overlap real, não mais igualdade de starts_at]

    G[AppointmentController index/store/update] --> H[Collection::loadAvailability macro]
    H --> E
    G --> I[resposta inclui outside_availability, nunca bloqueia]

    J[Appointment::computeHasConflict + loadHasConflict macro] --> K[SQL corrigido: overlap real via starts_at/ends_at]
    J -.escopo inalterado: só agendamentos de série.-> J
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `Collection::macro('loadHasConflict', ...)` (query em lote via `EXISTS` subquery, evita N+1) | `app/Providers/AppServiceProvider.php` | Corrigir a condição de overlap dentro deste macro (G4) e usar o mesmo padrão de subquery `EXISTS` para o novo `loadAvailability` (G5) |
| `abort_if(!$user->isAdmin($organization->id), 403)` | `app/Http/Controllers/Api/OrganizationController.php::update()` | Guarda de `BusinessHourController` (config organizacional = admin-only) |
| `ProfessionalPolicy::update()` (`belongsToOrganization`, sem exigir admin) | `app/Policies/ProfessionalPolicy.php` | Reusado via `$this->authorize('update', $professional)` para autorizar mutações em `professional_time_blocks` — é dado operacional do profissional, mesmo padrão de quem já pode editar o cadastro dele |
| `Service::duration_minutes` + `AppointmentController::buildServiceSnapshot()` (calcula `ends_at` = `starts_at` + duração) | `app/Http/Controllers/Api/AppointmentController.php` | `ends_at` já é sempre populado no fluxo atual de criação/edição — o `AvailabilityChecker` assume isso, sem lidar com `ends_at` nulo (nunca acontece na prática, é só nullable no schema por legado) |
| `AppointmentPolicy`, `$this->authorize('create'/'update', ...)` | `app/Policies/AppointmentPolicy.php` | Reusado sem alteração — disponibilidade não muda quem pode criar/editar agendamento, só adiciona um campo informativo à resposta |
| Padrão `StoreCashReconciliationRequest`/`StoreOrganizationInvitationRequest` (Form Request enxuto) | `app/Http/Requests/` | Mesmo padrão para `UpdateBusinessHoursRequest`/`StoreProfessionalTimeBlockRequest` |
| `AppointmentCard.vue`'s badge de conflito (`hasConflict` computed + botão com `PhWarningCircle`) | `resources/js/Components/Agenda/AppointmentCard.vue` | Mesmo padrão visual para o novo badge de `outside_availability` — cor diferente (âmbar/warning, não vermelho, para diferenciar de "dupla marcação" que já é mais grave) |

### Integration Points

| System | Integration Method |
| --- | --- |
| `routes/api.php` | `GET/PUT /organization/business-hours` dentro do grupo tenant-scoped existente; `GET/POST/DELETE /professionals/{professional}/time-blocks` idem |
| `AppointmentController::index/storeSingle/storeSeries/update` | Chama `Collection::loadAvailability()` no mesmo ponto onde já chama `loadHasConflict()`/`loadSessionNumbers()` |
| `app/Providers/AppServiceProvider.php` | Novo macro `loadAvailability`, registrado ao lado dos dois existentes em `registerCollectionMacros()` |
| `resources/js/types/appointment.ts` | Adiciona `outside_availability?: boolean` ao lado do `has_conflict?: boolean` já existente |

---

## Components

### `BusinessHour` (model) + migration + factory

- **Purpose**: Uma linha por dia da semana (0-6, convenção `Carbon::SUNDAY`..`Carbon::SATURDAY`)
  representando a grade de funcionamento do salão.
- **Location**: `app/Models/BusinessHour.php`, `database/migrations/..._create_business_hours_table.php`, `database/factories/BusinessHourFactory.php`
- **Interfaces**: só atributos (`day_of_week`, `is_closed`, `opens_at`, `closes_at`) — sem métodos
  além do padrão Eloquent
- **Dependencies**: `BelongsToOrganization`
- **Reuses**: nenhum padrão específico de negócio — tabela de configuração simples

### `ProfessionalTimeBlock` (model) + migration + factory

- **Purpose**: Um bloqueio pontual de disponibilidade — dia inteiro (`starts_at`/`ends_at` nulos)
  ou intervalo específico num dia.
- **Location**: `app/Models/ProfessionalTimeBlock.php`, `database/migrations/..._create_professional_time_blocks_table.php`, `database/factories/ProfessionalTimeBlockFactory.php`
- **Interfaces**: `professional(): BelongsTo`, `creator(): BelongsTo`
- **Dependencies**: `BelongsToOrganization`, `SoftDeletes` (mesmo padrão de `Appointment` — é um
  registro de negócio real, não um ledger de auditoria como `CashReconciliation`/
  `OrganizationInvitation`)
- **Reuses**: nada específico

### `AvailabilityChecker` (novo serviço)

- **Purpose**: Responde se um profissional está disponível num dia/intervalo, combinando as 3
  fontes (grade do salão, bloqueios pontuais, sobreposição de agendamentos existentes).
- **Location**: `app/Services/AvailabilityChecker.php`
- **Interfaces**:
  - `isAvailable(Professional $professional, string $date, string $startsAt, string $endsAt, ?int $excludeAppointmentId = null): bool`
  - `unavailabilityReason(Professional $professional, string $date, string $startsAt, string $endsAt, ?int $excludeAppointmentId = null): ?string` —
    retorna `'salon_closed'` | `'outside_business_hours'` | `'professional_blocked'` |
    `'professional_booked'` | `null` (disponível). `isAvailable()` é só
    `unavailabilityReason(...) === null`.
- **Dependencies**: `BusinessHour`, `ProfessionalTimeBlock`, `Appointment`
- **Reuses**: mesma lógica de overlap corrigida em G4, mas como implementação própria (não chama
  `computeHasConflict()`, que continua com seu escopo restrito a série — ver Tech Decisions)

### `Collection::macro('loadAvailability', ...)`

- **Purpose**: Versão em lote de `AvailabilityChecker`, para popular `outside_availability` numa
  lista paginada de agendamentos sem N+1.
- **Location**: `app/Providers/AppServiceProvider.php` (`registerCollectionMacros()`)
- **Interfaces**: `Collection<Appointment>::loadAvailability(): Collection`
- **Reuses**: mesma estrutura de `loadHasConflict` (uma query de grade de horário por organização
  envolvida, uma query de bloqueios cobrindo o conjunto de `professional_id`+`date` da coleção, uma
  subquery `EXISTS` para sobreposição de agendamentos — 3 queries fixas, não uma por linha)

### `BusinessHourController`

- **Purpose**: `GET`/`PUT` da grade de funcionamento do salão.
- **Location**: `app/Http/Controllers/Api/BusinessHourController.php`
- **Interfaces**: `index()`, `update(UpdateBusinessHoursRequest $request)`
- **Dependencies**: `TenantManager`
- **Reuses**: guarda inline admin-only (padrão `OrganizationController`)

### `ProfessionalTimeBlockController`

- **Purpose**: CRUD de bloqueios pontuais, aninhado sob profissional.
- **Location**: `app/Http/Controllers/Api/ProfessionalTimeBlockController.php`
- **Interfaces**: `index(Professional $professional)`, `store(StoreProfessionalTimeBlockRequest $request, Professional $professional)`, `destroy(Professional $professional, ProfessionalTimeBlock $timeBlock)`
- **Dependencies**: nenhuma nova
- **Reuses**: `$this->authorize('update', $professional)` (reusa `ProfessionalPolicy` existente, sem
  Policy nova)

### `AppointmentController` (modificado)

- **Purpose**: Passa a chamar `loadAvailability()` nos mesmos pontos onde já chama
  `loadHasConflict()`/`loadSessionNumbers()` (`index`, `storeSingle`, `storeSeries`, `update`).
- **Location**: `app/Http/Controllers/Api/AppointmentController.php`
- **Changes**: adicionar `(new Collection([$appointment]))->loadAvailability();` ao lado de cada
  chamada existente de `loadHasConflict()`; `index()` chama `$appointments->getCollection()->loadAvailability()`
  ao lado de `loadHasConflict()`
- **Reuses**: 100% do fluxo existente — nenhuma validação nova, nenhum bloqueio, só mais um campo
  na resposta

### `Appointment` (modificado)

- **Purpose**: Corrige `computeHasConflict()` para overlap real (G4); sem outras mudanças de escopo.
- **Location**: `app/Models/Appointment.php`
- **Changes**: `computeHasConflict()` troca `->where('starts_at', $this->normalizeStartsAtStr())`
  por uma condição de overlap (`o.starts_at < this.ends_at AND o.ends_at > this.starts_at`); mesma
  troca na subquery `EXISTS` do macro `loadHasConflict` em `AppServiceProvider`
- **Reuses**: mantém o `if (! $this->series_id) { return false; }` como está — G4 é só sobre a
  matemática de overlap, não sobre estender o escopo de quem é checado

### Frontend: seção "Horário de Funcionamento" em `Organization.vue`

- **Purpose**: Grade de 7 dias (aberto/fechado + horário) editável pelo admin.
- **Location**: `resources/js/Pages/Organization.vue`
- **Reuses**: mesmo padrão de seção empilhada usado para "Equipe" (feature anterior)

### Frontend: bloqueios pontuais em `Professionals.vue`

- **Purpose**: Por profissional, listar/criar/remover bloqueios pontuais.
- **Location**: `resources/js/Pages/Professionals.vue`
- **Reuses**: o padrão de UI exato (modal vs. seção inline vs. linha expansível) fica pra fase de
  Tasks/Execute decidir depois de ler o arquivo completo — não lido a fundo ainda nesta fase de
  Design, só confirmado que a página existe (286 linhas) e é o lugar natural

### Frontend: badge de `outside_availability` em `AppointmentCard.vue`

- **Purpose**: Aviso visual (não-bloqueante) quando o agendamento cai fora da disponibilidade
  calculada.
- **Location**: `resources/js/Components/Agenda/AppointmentCard.vue`, `resources/js/types/appointment.ts`
- **Reuses**: exatamente o padrão do badge `hasConflict` já existente (computed + botão com ícone),
  mas **sem** a restrição `isSeriesAppointment.value &&` (esse badge novo vale pra qualquer
  agendamento) e com cor âmbar/warning em vez de vermelho, para diferenciar visualmente de "dupla
  marcação" (mais grave) vs. "fora do horário/folga" (aviso mais brando)

---

## Data Models

### `business_hours`

```
id                 bigint PK
organization_id    bigint FK -> organizations, cascadeOnDelete
day_of_week        tinyint (0=domingo .. 6=sábado, convenção Carbon::SUNDAY..SATURDAY)
is_closed          boolean default true
opens_at           time nullable
closes_at          time nullable
created_at/updated_at

unique (organization_id, day_of_week)
```

**Relationships**: `belongsTo(Organization)`. Sem soft delete — é config substituída por inteiro a
cada `PUT` (delete-all + insert-7 numa transação), não um histórico.

### `professional_time_blocks`

```
id                 bigint PK
organization_id    bigint FK -> organizations, cascadeOnDelete
professional_id    bigint FK -> professionals, cascadeOnDelete
date               date
starts_at          time nullable (null = dia inteiro, junto com ends_at)
ends_at            time nullable
reason             string nullable
created_by         bigint FK -> users, restrictOnDelete
created_at/updated_at
deleted_at (soft delete)

index (organization_id, professional_id, date)
```

**Relationships**: `belongsTo(Professional)`, `belongsTo(User, 'created_by')`.

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
| --- | --- | --- |
| `PUT /organization/business-hours` com `opens_at >= closes_at` num dia aberto | 422 | Admin vê erro de validação no form da grade |
| `PUT /organization/business-hours` com menos/mais de 7 entradas, ou `day_of_week` fora de 0-6/duplicado | 422 | Mesma resposta — corpo malformado nunca é salvo parcialmente (substituição é atômica) |
| `POST /professionals/{id}/time-blocks` só com `starts_at` (sem `ends_at`) ou vice-versa | 422 | Erro de validação inline no form |
| `starts_at >= ends_at` no bloqueio pontual | 422 | Idem |
| Organização sem grade configurada (todos os dias `is_closed`) | `AvailabilityChecker` retorna `'salon_closed'` pra qualquer consulta | `outside_availability: true` em todo agendamento, nunca bloqueia (G5) — admin é orientado a configurar a grade |
| `{professional}` de outra organização em qualquer rota de time-blocks | 404 (route-model-binding já filtra via `BelongsToOrganization` scope do próprio `Professional`, que já existe hoje) | Comportamento padrão do resto do app |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
| --- | --- | --- |
| `has_conflict` (existente) vs. `outside_availability` (novo) — são a mesma coisa? | Não — `has_conflict` continua restrito a agendamentos de série (escopo histórico inalterado), só ganha matemática de overlap corrigida (G4). `outside_availability` é um conceito novo e mais amplo (grade + bloqueios + overlap), aplicável a qualquer agendamento | Misturar os dois exigiria mudar o comportamento visível de uma feature já em produção (o badge vermelho de conflito passaria a aparecer em agendamentos avulsos, o que não foi pedido); manter separados é mais cirúrgico |
| `AvailabilityChecker` não chama `computeHasConflict()` | Implementação própria de overlap dentro do serviço | `computeHasConflict()` é series-scoped por design; `AvailabilityChecker` precisa checar overlap pra QUALQUER agendamento (inclusive avulso), e também será a base do bloqueio rígido do agendamento público futuro — acoplar aos dois conceitos por engano seria propagar a restrição errada |
| Autorização de `professional_time_blocks` | Reusa `$this->authorize('update', $professional)` (Policy existente), sem Policy nova | `ProfessionalPolicy::update()` já permite qualquer membro da organização — bloqueio pontual é dado operacional do dia a dia, mesmo nível de acesso de editar o cadastro do profissional |
| `professional_time_blocks` usa soft delete, `business_hours` não | Bloqueio pontual é um registro de negócio análogo a `Appointment` (que usa soft delete); grade de horário é config substituída por inteiro a cada save, sem valor em manter histórico de versões antigas | Consistência com o análogo mais próximo de cada um no código existente |
| `loadAvailability` é uma query em lote, não uma checagem por linha | Reusa a mesma estratégia de `loadHasConflict` (3 queries fixas: grade de horário da organização, bloqueios do conjunto profissional+data envolvido, subquery `EXISTS` de overlap) | Uma checagem por linha numa paginação de até 50 agendamentos seria N+1 evitável — o próprio código já estabeleceu esse padrão pros outros dois campos calculados (`session_number`, `has_conflict`) |
