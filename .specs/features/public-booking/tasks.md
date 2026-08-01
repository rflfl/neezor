# Agendamento Público — Tasks

**Design**: `.specs/features/public-booking/design.md`
**Status**: Done — T1-T6 all completed on `feature/public-booking`

Sem `.specs/codebase/TESTING.md` neste projeto — mesmos comandos já validados nas três features
anteriores desta sessão:

- **quick** (PHP, por task): `php artisan test --filter=<TestClassName>`
- **build** (frontend, por task): `npm run check:imports && npm run build`
- **build final** (fim da feature): `composer run test && npm run check:imports && npm run build`

Granularidade mais enxuta que a feature de disponibilidade (AD-012): as 3 ações do
`PublicBookingController` (`show`/`availability`/`store`) viram **uma task só** (T4) — são métodos
no mesmo controller novo, editados sequencialmente de qualquer forma (mesmo arquivo), mesmo
raciocínio já usado pra agrupar `OrganizationInvitationController` (índice/criar/cancelar) numa
task só na feature de gestão de usuários.

---

## Execution Plan

### Phase 1: Foundation (Parallel OK — três arquivos disjuntos)

```
T1 [P] ─┐
T2 [P] ─┼──→ Phase 2
T3 [P] ─┘
```

T1 (migration+model novo), T2 (extrai trait de `AppointmentController.php` + arquivo de trait
novo) e T3 (serviço novo `AvailableSlotFinder`) não compartilham nenhum arquivo entre si.

### Phase 2: Controller público (Sequential)

```
T4 (needs T1, T2, T3)
```

### Phase 3: Frontend (Sequential)

```
T5 (needs T4)
```

### Phase 4: Wrap-up (Sequential)

```
T6 (needs T5)
```

---

## Task Breakdown

### T1: Migration + `CustomerConsent` model + factory [P]

**What**: Registro de consentimento LGPD atrelado a `Customer` (não `User` — `ConsentLog` não
serve).
**Where**: `database/migrations/..._create_customer_consents_table.php`, `app/Models/CustomerConsent.php`, `database/factories/CustomerConsentFactory.php`
**Depends on**: None
**Reuses**: `BelongsToOrganization` trait; mesmo shape de campos de `ConsentLog` (análogo mais
próximo, não os ledgers mais recentes)
**Requirement**: BOOK-03
**Status**: ✅ Complete — commit `1e76efee`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] Migration cria `customer_consents` (organization_id, customer_id FK cascadeOnDelete,
      ip_address nullable, user_agent nullable, accepted_at, timestamps, soft delete)
- [x] Model usa `BelongsToOrganization`, `SoftDeletes`, tem `customer(): BelongsTo`
- [x] Factory gera um registro válido
- [x] Gate check passa: `php artisan test --filter=CashTransactionTest` (suite existente, só
      confirma que a migration nova não quebra o schema)

**Tests**: none (camada de dados pura)
**Gate**: build

**Commit**: `feat(public-booking): add customer_consents table and model`

---

### T2: Extrair `BuildsAppointmentSnapshot` trait [P]

**What**: Move `AppointmentController::buildServiceSnapshot()` (hoje privado) para uma trait
reusável, sem mudar nenhum comportamento.
**Where**: `app/Http/Controllers/Concerns/BuildsAppointmentSnapshot.php` (novo), `app/Http/Controllers/Api/AppointmentController.php` (modifica — usa a trait em vez do método próprio)
**Depends on**: None
**Reuses**: é o método existente, só movido — mesma assinatura, mesmo corpo
**Requirement**: BOOK-03 (pré-requisito de reuso, sem ser uma história em si)
**Status**: ✅ Complete — commit `a539bd3f`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] `BuildsAppointmentSnapshot::buildServiceSnapshot(Appointment, Service, bool $setStatus = false): array`
      tem exatamente a mesma lógica de antes (cálculo de `ends_at`, `professional_amount`,
      `salon_amount`)
- [x] `AppointmentController` usa `use BuildsAppointmentSnapshot;` e chama o método herdado — método
      privado antigo removido
- [x] Toda a suíte de testes de `AppointmentController` já existente (`AppointmentApiTest`,
      `AppointmentSeriesTest`, `AppointmentHasConflictTest`, `AppointmentAvailabilityTest`, etc.)
      continua passando sem nenhuma alteração — é um refactor puro, sem mudança de comportamento
- [x] Gate check passa: `php artisan test --filter=AppointmentApiTest`

**Tests**: feature (verificado pela suíte existente, sem teste novo dedicado — é extração pura)
**Gate**: quick

**Commit**: `refactor(public-booking): extract buildServiceSnapshot into a shared trait`

---

### T3: `AvailableSlotFinder` (serviço) [P]

**What**: Gera candidatos de horário dentro da grade de funcionamento (passo = duração do
serviço) e filtra pelos disponíveis via `AvailabilityChecker`.
**Where**: `app/Services/AvailableSlotFinder.php`, `tests/Unit/Services/AvailableSlotFinderTest.php`
**Depends on**: None (usa `AvailabilityChecker`/`BusinessHour` já existentes desde AD-012)
**Reuses**: `AvailabilityChecker::isAvailable()` por candidato
**Requirement**: BOOK-02
**Status**: ✅ Complete — commit `e3a5ce7f`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] `forDate(Professional $professional, Service $service, string $date): array` retorna
      strings `'H:i'`, começando em `opens_at`, passo = `duration_minutes` do serviço, parando
      antes de ultrapassar `closes_at`
- [x] Dia fechado na grade → array vazio, sem erro
- [x] Candidato que colide com agendamento existente ou bloqueio pontual é excluído do resultado
- [x] Gate check passa: `php artisan test --filter=AvailableSlotFinderTest`

**Tests**: unit
**Gate**: quick

**Commit**: `feat(public-booking): add AvailableSlotFinder service`

---

### T4: `PublicBookingController` (show + availability + store)

**What**: As 3 ações do fluxo público — mostrar a página, listar horários, confirmar o
agendamento com revalidação de disponibilidade (bloqueio rígido).
**Where**: `app/Http/Controllers/PublicBookingController.php` (novo), `routes/web.php`, `routes/api.php`, `tests/Feature/PublicBookingTest.php`
**Depends on**: T1, T2, T3
**Reuses**: `AvailabilityChecker`, `AvailableSlotFinder`, `BuildsAppointmentSnapshot`,
`AppointmentCreated` event (dispara os listeners já existentes sem código novo)
**Requirement**: BOOK-01, BOOK-02, BOOK-03
**Status**: ✅ Complete — commit `c1402986`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] `GET /agendar/{slug}` (nome `public-booking.show`): organização inexistente/suspensa → 404;
      organização válida → Inertia com `organization` (nome/logo), `services` (ativos), 
      `professionals` (ativos)
- [x] `GET /api/public/{slug}/availability` (nome `public-booking.availability`, `throttle`):
      valida `professional_id`/`service_id`/`date`; `date` no passado → 422; retorna
      `{slots: string[]}` via `AvailableSlotFinder`
- [x] `POST /api/public/{slug}/appointments` (nome `public-booking.store`, `throttle`): valida
      campos (`service_id`, `professional_id`, `date`, `starts_at`, `name`, `phone`, `email`
      opcional, `consent`); `consent !== true` → 422 sem criar nada; revalida disponibilidade
      (`AvailabilityChecker`) → 422 se indisponível, sem criar nada; busca `Customer` por
      telefone (`orderByDesc('created_at')->first()`) ou cria; cria `Appointment` via
      `BuildsAppointmentSnapshot` com `status = scheduled`; cria `CustomerConsent`; dispara
      `AppointmentCreated`
- [x] Teste explícito de condição de corrida: criar um agendamento que ocupa o slot entre a
      consulta de `availability` e o `store` → `store` retorna 422, nenhum segundo agendamento é
      criado
- [x] Teste explícito de que `AppointmentCreated` dispara `SendAppointmentConfirmation` e
      `NotifyAdminsOfNewAppointment` (usar `Event::fake()`/`Mail::fake()`, mesmo padrão já usado em
      outros testes deste projeto)
- [x] Gate check passa: `php artisan test --filter=PublicBookingTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(public-booking): add PublicBookingController (show/availability/store)`

---

### T5: `Pages/PublicBooking/Show.vue`

**What**: Wizard público de 4 passos — serviço → profissional → data/horário → dados do cliente +
consentimento → confirmação.
**Where**: `resources/js/Pages/PublicBooking/Show.vue` (novo)
**Depends on**: T4
**Reuses**: estilo de "página fora do `AppLayout`" já estabelecido (`Pages/Invitations/Accept.vue`,
`Pages/Auth/*`), mas sem `AuthenticationCard` (não é um card pequeno de login) — layout próprio na
mesma paleta
**Status**: ✅ Complete — commit `14482596`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] Passo 1: grade de serviços ativos (nome, preço, duração), recebidos como prop da página
- [x] Passo 2: grade de profissionais ativos, recebidos como prop da página
- [x] Passo 3: seletor de data + lista de horários (`GET /api/public/{slug}/availability`,
      atualiza ao trocar data); "nenhum horário disponível" quando a lista vem vazia
- [x] Passo 4: form com nome, telefone, e-mail (opcional), checkbox de consentimento obrigatório
      pra habilitar o botão de confirmar
- [x] Confirmação: `POST /api/public/{slug}/appointments`; sucesso mostra tela de confirmação;
      422 de disponibilidade mostra mensagem e volta pro passo 3 com a lista de horários atualizada
- [x] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none (sem framework de teste JS neste projeto)
**Gate**: build

**Commit**: `feat(public-booking): add public booking wizard page`

---

### T6: Gate final da feature

**What**: Regressão completa antes de considerar a feature pronta pra merge.
**Where**: N/A
**Depends on**: T5
**Reuses**: N/A
**Requirement**: BOOK-01 a BOOK-03 (todas)
**Status**: ✅ Complete

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] `composer run test` 100% verde — 1573 passed, 8 skipped, 0 failed
- [x] `npm run check:imports && npm run build` sem erro
- [x] Traceability da spec atualizada (`Pending` → `Verified` em cada BOOK-0X)

**Tests**: none
**Gate**: build

**Commit**: `docs(specs): mark public-booking requirements verified`

---

## Parallel Execution Map

```
Phase 1 (Parallel):
  T1 [P] ─┐
  T2 [P] ─┼──→ Phase 2
  T3 [P] ─┘

Phase 2 (Sequential):
  T4 (needs T1, T2, T3)

Phase 3 (Sequential):
  T5 (needs T4)

Phase 4 (Sequential):
  T6 (needs T5)
```

Nenhuma delegação a sub-agentes em paralelo planejada desta vez — T5 é uma página só (não 3
superfícies frontend disjuntas como na feature de disponibilidade), e as duas últimas rodadas de
sub-agentes bateram no limite de sessão sem terminar nada; mais direto executar tudo sequencialmente.

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T1: migration + model + factory | 1 tabela, 1 model, 1 factory | ✅ Granular |
| T2: extrai 1 trait, refatora 1 controller | 1 conceito (extração), 2 arquivos cohesivos | ✅ Granular (refactor puro) |
| T3: 1 serviço, 1 método | 1 classe, mesma responsabilidade | ✅ Granular |
| T4: 3 ações no mesmo controller novo | 1 arquivo, mesmo recurso (agendamento público) | ✅ Granular (cohesivo — mesmo padrão de agrupamento já usado em `OrganizationInvitationController`) |
| T5: 1 página `.vue` | 1 arquivo | ✅ Granular |
| T6: gate final | Verificação, sem código novo | ✅ Granular |

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| --- | --- | --- | --- |
| T1 | None | Nenhuma seta de entrada | ✅ Match |
| T2 | None | Nenhuma seta de entrada | ✅ Match |
| T3 | None | Nenhuma seta de entrada | ✅ Match |
| T4 | T1, T2, T3 | Phase 1→2, `needs T1, T2, T3` anotado | ✅ Match |
| T5 | T4 | Phase 2→3, `needs T4` anotado | ✅ Match |
| T6 | T5 | Phase 3→4, `needs T5` anotado | ✅ Match |

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires (convenção do projeto) | Task Says | Status |
| --- | --- | --- | --- | --- |
| T1: migration/model/factory | Camada de dados pura | none | none | ✅ OK |
| T2: refactor (trait + controller) | Testável via suíte existente de `AppointmentController` — sem comportamento novo | feature (verificado pela suíte existente) | feature | ✅ OK |
| T3: serviço isolado | Testável sem controller/rota | unit | unit | ✅ OK |
| T4: Controller (Feature) | 3 endpoints HTTP públicos | feature | feature | ✅ OK |
| T5: Vue page | Sem framework de teste JS neste projeto | none | none | ✅ OK |
| T6: Gate final | Verificação, não produz código | none | none | ✅ OK |

Todas as três validações passam — nenhuma restruturação necessária antes de apresentar.

---

## Sobre ferramentas (MCPs/Skills)

Nenhuma task precisa de MCP ou skill externa — tudo reaproveita padrões já estabelecidos no
código (Collection macros, controllers públicos fora do grupo tenant-scoped, `AvailabilityChecker`
já pronto desde AD-012). Se durante T3/T4 surgir dúvida genuína sobre geração de horários/fusos, sigo
a Knowledge Verification Chain antes de assumir.
