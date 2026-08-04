# Disponibilidade do Profissional — Tasks

**Design**: `.specs/features/professional-availability/design.md`
**Status**: Done — T1-T12 all completed on `feature/professional-availability`

**Execution notes**:
- T7 ran after T6 as planned (routes/api.php file-lock, not a functional dependency).
- T9/T10/T11 were originally delegated to 3 parallel sub-agents (matching the previous two
  features' pattern); all three hit the session's usage limit mid-task and failed before making
  any committed changes (one left a single harmless import-line edit, reverted). Executed directly
  instead — same deliverables, same gate checks, just no sub-agent delegation this time.
- An unplanned fix (`27ed4f23`) was needed before T3 could be written safely:
  `AppointmentFactory`'s `ends_at` didn't track overrides to `starts_at`, which the old
  exact-match conflict logic never exposed but real overlap detection would have made flaky.
- A second unplanned fix (`cd551c8a`) landed after T8, during the T12 full-suite gate: a new test
  from T3 was flaky (~40% failure) because two appointments didn't pin an explicit `status`,
  colliding with `loadHasConflict`'s (pre-existing, undocumented-until-now) self-status filter.
  First full-suite failure was wrongly written off as an unrelated flake in the T5 commit message
  — it recurred, was actually investigated, and traced to a real cause.

Sem `.specs/codebase/TESTING.md` neste projeto — mesmos comandos já validados nas duas features
anteriores desta sessão:

- **quick** (PHP, por task): `php artisan test --filter=<TestClassName>`
- **build** (frontend, por task): `npm run check:imports && npm run build`
- **build final** (fim da feature): `composer run test && npm run check:imports && npm run build`

---

## Execution Plan

### Phase 1: Foundation (Parallel OK)

```
T1 [P] ─┐
T2 [P] ─┼──→ (Phase 2)
T3 [P] ─┘
```

T1, T2, T3 não compartilham nenhum arquivo entre si (T1/T2 criam tabelas/models novos; T3 corrige
`Appointment.php` + `AppServiceProvider.php`, arquivos que só voltam a ser tocados na Phase 3 por
T5 — sequenciado depois de T3, não em paralelo com ele).

### Phase 2: Serviço + primeiro controller (Parallel OK)

```
T4 (needs T1, T2) [P] ─┐
T6 (needs T1)     [P] ─┴──→ (Phase 3)
```

### Phase 3: Segundo controller + macro em lote (Parallel OK)

```
T5 (needs T3, T4) [P] ─┐
T7 (needs T2, sequenced after T6 — routes/api.php compartilhado) [P] ─┴──→ (Phase 4)
```

### Phase 4: Integração na agenda (Sequential)

```
T8 (needs T5)
```

### Phase 5: Frontend (Parallel OK — arquivos `.vue`/`.ts` disjuntos)

```
        ┌→ T9  [P] (needs T6)
Phase 4 ┼→ T10 [P] (needs T7)
        └→ T11 [P] (needs T8)
```

### Phase 6: Wrap-up (Sequential)

```
T9, T10, T11 → T12
```

---

## Task Breakdown

### T1: Migration + `BusinessHour` model + factory

**What**: Tabela `business_hours` (7 linhas por organização, uma por dia da semana) + model +
factory.
**Where**: `database/migrations/..._create_business_hours_table.php`, `app/Models/BusinessHour.php`, `database/factories/BusinessHourFactory.php`
**Depends on**: None
**Reuses**: `BelongsToOrganization` trait
**Requirement**: AVAIL-01
**Status**: ✅ Complete — commit `ef6b3902`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] Migration cria `business_hours` (organization_id, day_of_week tinyint, is_closed boolean
      default true, opens_at/closes_at time nullable) com unique `(organization_id, day_of_week)`
- [ ] Model usa `BelongsToOrganization`
- [ ] Factory gera uma linha válida (dia aleatório 0-6, aberto ou fechado)
- [ ] Gate check passa: `php artisan test --filter=CashTransactionTest` (suite existente, só
      confirma que a migration nova não quebra o schema)

**Tests**: none (camada de dados pura)
**Gate**: build

**Commit**: `feat(availability): add business_hours table and model`

---

### T2: Migration + `ProfessionalTimeBlock` model + factory

**What**: Tabela `professional_time_blocks` (bloqueio pontual — dia inteiro ou intervalo) + model +
factory.
**Where**: `database/migrations/..._create_professional_time_blocks_table.php`, `app/Models/ProfessionalTimeBlock.php`, `database/factories/ProfessionalTimeBlockFactory.php`
**Depends on**: None
**Reuses**: `BelongsToOrganization`, `SoftDeletes` (mesmo padrão de `Appointment`)
**Requirement**: AVAIL-02
**Status**: ✅ Complete — commit `6fc92e4e`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] Migration cria `professional_time_blocks` (organization_id, professional_id FK
      cascadeOnDelete, date, starts_at/ends_at time nullable, reason string nullable, created_by FK
      users restrictOnDelete, timestamps, soft delete) com índice `(organization_id,
      professional_id, date)`
- [ ] Model usa `BelongsToOrganization`, `SoftDeletes`, tem `professional()`/`creator(): BelongsTo`
- [ ] Factory gera um bloqueio de dia inteiro por padrão, com state `partial()` pra intervalo
      específico
- [ ] Gate check passa: `php artisan test --filter=CashTransactionTest`

**Tests**: none
**Gate**: build

**Commit**: `feat(availability): add professional_time_blocks table and model`

---

### T3: Corrigir overlap real em `computeHasConflict()` e `loadHasConflict`

**What**: Troca a comparação de igualdade exata de `starts_at` por overlap real de intervalo
(`starts_at`/`ends_at`), sem mudar o escopo (continua restrito a agendamentos de série).
**Where**: `app/Models/Appointment.php` (`computeHasConflict()`), `app/Providers/AppServiceProvider.php` (subquery `EXISTS` dentro do macro `loadHasConflict`), `tests/Feature/Api/AppointmentHasConflictTest.php` (estende, não substitui)
**Depends on**: None
**Reuses**: nenhuma peça nova — é uma correção cirúrgica na SQL já existente
**Requirement**: G4 da spec (correção de bug, sem Requirement ID próprio — parte de AVAIL-03)
**Status**: ✅ Complete — commit `1a2f8685 (+ prerequisite fix 27ed4f23, + flakiness fix cd551c8a)`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] `computeHasConflict()` usa condição de overlap (`o.starts_at < this.ends_at AND o.ends_at >
      this.starts_at`) em vez de `starts_at` idêntico
- [ ] Mesma troca na subquery `EXISTS` de `loadHasConflict` em `AppServiceProvider.php`
- [ ] `if (! $this->series_id) { return false; }` (per-instance) e o filtro por `series_id` no
      macro em lote continuam exatamente como estão — escopo inalterado
- [ ] Novo teste: dois agendamentos de série do mesmo profissional com sobreposição parcial (ex.
      10h-11h e 10h30-11h30, `starts_at` diferentes) agora são flagados como `has_conflict = true`
      — comportamento que HOJE (antes da correção) não detecta
- [ ] Testes existentes de `AppointmentHasConflictTest` continuam passando (nenhuma regressão no
      caso de igualdade exata, que continua sendo um caso de overlap válido)
- [ ] Gate check passa: `php artisan test --filter=AppointmentHasConflictTest`

**Tests**: feature
**Gate**: quick

**Commit**: `fix(availability): detect real time overlap in has_conflict, not exact starts_at match`

---

### T4: `AvailabilityChecker` (serviço) [P]

**What**: Serviço central que responde se um profissional está disponível, combinando grade de
funcionamento + bloqueios pontuais + overlap de agendamentos existentes.
**Where**: `app/Services/AvailabilityChecker.php`, `tests/Unit/Services/AvailabilityCheckerTest.php`
**Depends on**: T1, T2
**Reuses**: implementação própria de overlap (não chama `computeHasConflict()` — ver Tech Decisions
do design)
**Requirement**: AVAIL-03
**Status**: ✅ Complete — commit `273e1dfa`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] `isAvailable(Professional, string $date, string $startsAt, string $endsAt, ?int
      $excludeAppointmentId = null): bool` e `unavailabilityReason(...): ?string` implementados
- [ ] Dia da semana fechado na grade → `'salon_closed'`
- [ ] Intervalo fora de `opens_at`/`closes_at` do dia (mesmo com o dia aberto) →
      `'outside_business_hours'`
- [ ] Bloqueio pontual (dia inteiro ou intervalo) cobrindo total ou parcialmente o intervalo
      consultado → `'professional_blocked'`
- [ ] Agendamento existente do mesmo profissional com overlap real → `'professional_booked'`
      (`$excludeAppointmentId` permite ignorar o próprio agendamento ao validar uma edição)
- [ ] Nenhuma condição acima → `null` (disponível)
- [ ] Gate check passa: `php artisan test --filter=AvailabilityCheckerTest`

**Tests**: unit
**Gate**: quick

**Commit**: `feat(availability): add AvailabilityChecker service`

---

### T5: `Collection::macro('loadAvailability', ...)` [P]

**What**: Versão em lote de `AvailabilityChecker`, populando `outside_availability` numa lista de
agendamentos sem N+1 (3 queries fixas: grade de horário, bloqueios do conjunto envolvido, subquery
`EXISTS` de overlap).
**Where**: `app/Providers/AppServiceProvider.php` (`registerCollectionMacros()`), `tests/Feature/AppointmentAvailabilityMacroTest.php`
**Depends on**: T3 (sequenciado — mesmo arquivo `AppServiceProvider.php`), T4 (funcional — mesma
lógica de disponibilidade, só em lote)
**Reuses**: mesma estrutura de `loadHasConflict` (3 queries fixas, não uma por linha)
**Requirement**: AVAIL-03
**Status**: ✅ Complete — commit `9550db25`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] `Collection<Appointment>::loadAvailability()` popula `outside_availability` (bool) em cada
      appointment da coleção
- [ ] Resultado é idêntico ao que `AvailabilityChecker::isAvailable()` retornaria pra cada
      appointment individualmente (mesmo teste de asserção comparando os dois caminhos)
- [ ] Número de queries executadas não escala com o tamanho da coleção (fixo, ~3 queries
      independente de ter 1 ou 50 agendamentos — assert via `DB::listen`/`assertQueryCount` se
      disponível no projeto, ou contagem manual)
- [ ] Gate check passa: `php artisan test --filter=AppointmentAvailabilityMacroTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(availability): add loadAvailability collection macro`

---

### T6: `BusinessHourController` [P]

**What**: `GET`/`PUT` da grade de funcionamento do salão, admin-only.
**Where**: `app/Http/Controllers/Api/BusinessHourController.php`, `app/Http/Requests/UpdateBusinessHoursRequest.php`, `routes/api.php`, `tests/Feature/Api/BusinessHourTest.php`
**Depends on**: T1
**Reuses**: guarda inline `abort_if(!$user->isAdmin(...), 403)` (padrão `OrganizationController::update()`)
**Requirement**: AVAIL-01
**Status**: ✅ Complete — commit `0fd78893`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] `PUT /api/organization/business-hours` substitui as 7 linhas atomicamente (delete-all +
      insert-7 numa transação); `opens_at >= closes_at` num dia aberto → 422; não-admin → 403
- [ ] `GET /api/organization/business-hours` retorna a grade atual; organização nunca configurada
      retorna os 7 dias com `is_closed = true`
- [ ] Gate check passa: `php artisan test --filter=BusinessHourTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(availability): add business hours endpoints`

---

### T7: `ProfessionalTimeBlockController` [P]

**What**: CRUD de bloqueios pontuais, aninhado sob profissional, aberto a qualquer membro da
organização.
**Where**: `app/Http/Controllers/Api/ProfessionalTimeBlockController.php`, `app/Http/Requests/StoreProfessionalTimeBlockRequest.php`, `routes/api.php`, `tests/Feature/Api/ProfessionalTimeBlockTest.php`
**Depends on**: T2 (funcional); sequenciado depois de T6 por causa de `routes/api.php` compartilhado
**Reuses**: `$this->authorize('update', $professional)` (reusa `ProfessionalPolicy` existente)
**Requirement**: AVAIL-02
**Status**: ✅ Complete — commit `f5ed3d16`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] `POST /professionals/{professional}/time-blocks` cria bloqueio (dia inteiro ou intervalo);
      só um de `starts_at`/`ends_at` → 422; `starts_at >= ends_at` → 422
- [ ] `GET /professionals/{professional}/time-blocks` lista ordenado por data
- [ ] `DELETE /professionals/{professional}/time-blocks/{timeBlock}` remove (soft delete)
- [ ] `{professional}` de outra organização → 404 (via scope já existente do próprio `Professional`)
- [ ] Gate check passa: `php artisan test --filter=ProfessionalTimeBlockTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(availability): add professional time-block endpoints`

---

### T8: Integrar `outside_availability` em `AppointmentController`

**What**: Chama `loadAvailability()` nos mesmos pontos onde já chama `loadHasConflict()`/
`loadSessionNumbers()` — nunca bloqueia, só adiciona o campo à resposta.
**Where**: `app/Http/Controllers/Api/AppointmentController.php`, `tests/Feature/Api/AppointmentAvailabilityTest.php`
**Depends on**: T5
**Reuses**: pontos de integração já existentes (`index`, `storeSingle`, `storeSeries`, `update`)
**Requirement**: AVAIL-04
**Status**: ✅ Complete — commit `0d35e050`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] `index()`, resposta de `storeSingle()`/`storeSeries()`, resposta de `update()` incluem
      `outside_availability`
- [ ] Criar/atualizar um agendamento fora da disponibilidade calculada retorna 201/200 normalmente
      (nunca 422 por causa disso)
- [ ] Gate check passa: `php artisan test --filter=AppointmentAvailabilityTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(availability): surface outside_availability on appointment responses`

---

### T9: Seção "Horário de Funcionamento" em `Organization.vue` [P]

**What**: Grade de 7 dias editável pelo admin (aberto/fechado + horário), nova seção empilhada.
**Where**: `resources/js/Pages/Organization.vue`
**Depends on**: T6
**Reuses**: mesmo padrão de seção empilhada usado pra "Equipe" (feature anterior)
**Requirement**: AVAIL-01
**Status**: ✅ Complete — commit `8f0b2fcd (executed directly, sub-agent hit session limit)`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] Lista os 7 dias com toggle aberto/fechado + inputs de horário quando aberto
- [ ] Salva via `PUT /organization/business-hours`, mostra erros de validação inline
- [ ] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(availability): add business hours section to Organization page`

---

### T10: Bloqueios pontuais em `Professionals.vue` [P]

**What**: Por profissional, listar/criar/remover bloqueios pontuais.
**Where**: `resources/js/Pages/Professionals.vue`
**Depends on**: T7
**Reuses**: a decidir na execução, depois de ler o arquivo completo (modal vs. seção inline vs.
linha expansível — design.md deixou isso em aberto de propósito)
**Requirement**: AVAIL-02
**Status**: ✅ Complete — commit `580e3dcb (executed directly, sub-agent hit session limit)`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] Cada profissional tem acesso a uma lista de bloqueios (dia inteiro ou intervalo) com criação
      e remoção
- [ ] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(availability): add time-block management to Professionals page`

---

### T11: Badge de `outside_availability` em `AppointmentCard.vue` [P]

**What**: Aviso visual (âmbar, não vermelho) quando o agendamento cai fora da disponibilidade —
vale pra qualquer agendamento, não só série.
**Where**: `resources/js/Components/Agenda/AppointmentCard.vue`, `resources/js/types/appointment.ts`
**Depends on**: T8
**Reuses**: exatamente o padrão do badge `hasConflict` já existente, sem a restrição
`isSeriesAppointment.value &&`
**Requirement**: AVAIL-04
**Status**: ✅ Complete — commit `1083087c (executed directly, sub-agent hit session limit)`

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [ ] Badge aparece (chip compacto + card completo) quando `outside_availability` é `true`, em
      qualquer agendamento (série ou avulso)
- [ ] Cor/ícone diferenciam visualmente do badge de conflito existente
- [ ] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(availability): add outside_availability badge to AppointmentCard`

---

### T12: Gate final da feature

**What**: Regressão completa antes de considerar a feature pronta pra merge.
**Where**: N/A
**Depends on**: T9, T10, T11
**Reuses**: N/A
**Requirement**: AVAIL-01 a AVAIL-04 (todas)
**Status**: ✅ Complete

**Tools**: MCP: NONE · Skill: NONE

**Done when**:
- [x] `composer run test` 100% verde — 1554 passed, 8 skipped, 0 failed
- [x] `npm run check:imports && npm run build` sem erro
- [x] Traceability da spec atualizada (`Pending` → `Verified` em cada AVAIL-0X)

**Tests**: none
**Gate**: build

**Commit**: `docs(specs): mark professional-availability requirements verified`

---

## Parallel Execution Map

```
Phase 1 (Parallel):
  T1 [P] ─┐
  T2 [P] ─┼──→ Phase 2
  T3 [P] ─┘

Phase 2 (Parallel):
  T4 [P] (needs T1, T2)
  T6 [P] (needs T1)

Phase 3 (Parallel):
  T5 [P] (needs T3, T4)
  T7 [P] (needs T2, sequenced after T6 — routes/api.php compartilhado)

Phase 4 (Sequential):
  T8 (needs T5)

Phase 5 (Parallel — arquivos .vue/.ts disjuntos):
  T9  [P] (needs T6)
  T10 [P] (needs T7)
  T11 [P] (needs T8)

Phase 6 (Sequential):
  T9, T10, T11 → T12
```

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T1: migration + model + factory | 1 tabela, 1 model, 1 factory | ✅ Granular |
| T2: migration + model + factory | 1 tabela, 1 model, 1 factory | ✅ Granular |
| T3: corrigir overlap em 2 pontos (model + macro) | 1 conceito (fix de overlap), 2 arquivos cohesivos | ✅ Granular (cohesivo, mesmo bug) |
| T4: 1 serviço, 2 métodos | 1 classe, mesma responsabilidade | ✅ Granular |
| T5: 1 macro | 1 função registrada | ✅ Granular |
| T6: 1 controller, 2 endpoints | 1 controller, mesma história | ✅ Granular |
| T7: 1 controller, 3 endpoints | 1 controller, mesma história | ✅ Granular |
| T8: 4 pontos de integração no mesmo controller | 1 arquivo, mesma mudança aplicada uniformemente | ✅ Granular (cohesivo) |
| T9: 1 seção em 1 arquivo `.vue` | 1 arquivo, 1 seção | ✅ Granular |
| T10: 1 funcionalidade em 1 arquivo `.vue` | 1 arquivo | ✅ Granular |
| T11: 1 badge em 2 arquivos (component + types) | 1 conceito cohesivo | ✅ Granular |
| T12: gate final | Verificação, sem código novo | ✅ Granular |

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| --- | --- | --- | --- |
| T1 | None | Nenhuma seta de entrada | ✅ Match |
| T2 | None | Nenhuma seta de entrada | ✅ Match |
| T3 | None | Nenhuma seta de entrada | ✅ Match |
| T4 | T1, T2 | Phase 1→2, `needs T1, T2` anotado | ✅ Match |
| T6 | T1 | Phase 1→2, `needs T1` anotado | ✅ Match |
| T5 | T3, T4 | Phase 2→3 (T4) + Phase 1→3 (T3), `needs T3, T4` anotado | ✅ Match |
| T7 | T2 (+ sequenciado após T6) | Phase 1→3 (T2) + `sequenced after T6` anotado | ✅ Match |
| T8 | T5 | Phase 3→4, `needs T5` anotado | ✅ Match |
| T9 | T6 | Phase 4→5 (via T6 concluído na Phase 2), `needs T6` anotado | ✅ Match |
| T10 | T7 | `needs T7` anotado | ✅ Match |
| T11 | T8 | `needs T8` anotado | ✅ Match |
| T12 | T9, T10, T11 | T9,T10,T11 → T12 | ✅ Match |

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires (convenção do projeto) | Task Says | Status |
| --- | --- | --- | --- | --- |
| T1: migration/model/factory | Camada de dados pura | none (precedente: `CashReconciliation`/`OrganizationInvitation` model+migration) | none | ✅ OK |
| T2: migration/model/factory | Camada de dados pura | none | none | ✅ OK |
| T3: fix de SQL em model + macro | Testável isoladamente via Feature test existente | feature (estende `AppointmentHasConflictTest`, não pode ser adiado — é a spec do bug) | feature | ✅ OK |
| T4: serviço isolado | Testável sem controller/rota | unit | unit | ✅ OK |
| T5: macro (depende de T4 existir) | Testável via Collection direto, sem precisar do controller (T8) | feature | feature | ✅ OK |
| T6: Controller (Feature/API) | Endpoint HTTP tenant-scoped | feature | feature | ✅ OK |
| T7: Controller (Feature/API) | Endpoint HTTP tenant-scoped | feature | feature | ✅ OK |
| T8: Controller (Feature/API) | Endpoint HTTP tenant-scoped | feature | feature | ✅ OK |
| T9: Vue page (seção) | Sem framework de teste JS neste projeto | none | none | ✅ OK |
| T10: Vue page (seção) | Sem framework de teste JS | none | none | ✅ OK |
| T11: Vue component + types | Sem framework de teste JS | none | none | ✅ OK |
| T12: Gate final | Verificação, não produz código | none | none | ✅ OK |

Todas as três validações passam — nenhuma restruturação necessária antes de apresentar.

---

## Sobre ferramentas (MCPs/Skills)

Nenhuma task precisa de MCP ou skill externa — tudo reaproveita padrões já estabelecidos no próprio
código (Collection macros, Form Requests, guardas inline, Policies existentes). Se durante T4/T5
surgir dúvida genuína sobre a semântica de overlap de intervalos em SQL (edge cases de `ends_at`
nulo, por exemplo), sigo a Knowledge Verification Chain antes de assumir.
