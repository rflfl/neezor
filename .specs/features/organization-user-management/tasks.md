# Convite e Gestão de Usuários da Organização — Tasks

**Design**: `.specs/features/organization-user-management/design.md`
**Status**: Done — T1-T10 all completed on `feature/organization-user-management`

**Execution note**: T3 was actually executed *after* T4 (not before, as originally sequenced) —
`store()` needs `URL::temporarySignedRoute('invitations.show', ...)`, and that named route is
defined by T4. This was a real dependency the Design phase missed (T3 was scoped as depending only
on T1/T2). No other task ordering changed. See commit `4af14ba7` and AD-011 in
`.specs/project/STATE.md` for the full account.

Sem `.specs/codebase/TESTING.md` neste projeto (brownfield sem esse doc formal) — uso os comandos
já validados nesta sessão (feature de conferência de caixa) como gate:

- **quick** (PHP, por task): `php artisan test --filter=<TestClassName>`
- **build** (frontend, por task): `npm run check:imports && npm run build`
- **build final** (fim da feature): `composer run test && npm run check:imports && npm run build`

---

## Execution Plan

### Phase 1: Foundation (Parallel OK)

```
T1 [P] ─┐
        ├──→ (Phase 2)
T2 [P] ─┘
```

### Phase 2: Backend — sequencial por causa de `routes/api.php`/`routes/web.php` compartilhados

Nenhuma dessas quatro tasks pode rodar em paralelo com as outras três: todas adicionam rotas nos
mesmos arquivos (`routes/api.php`, e T4 também `routes/web.php`). T5 e T6 não têm dependência
funcional de T1-T4, mas são sequenciadas aqui só para evitar edição concorrente do mesmo arquivo.

```
T3 (needs T1,T2) → T4 (needs T1) → T5 (no functional dep) → T6 (no functional dep)
```

### Phase 3: Frontend (Parallel OK — arquivos `.vue` disjuntos)

```
        ┌→ T7 [P] (needs T3, T5)
Phase 2 ┼→ T8 [P] (needs T4)
        └→ T9 [P] (needs T6)
```

### Phase 4: Wrap-up (Sequential)

```
T7, T8, T9 → T10
```

---

## Task Breakdown

### T1: Migration + `OrganizationInvitation` model + factory

**What**: Tabela `organization_invitations` (token opaco, expira em 7 dias, ledger de
aceite/revogação) + model Eloquent + factory.
**Where**: `database/migrations/..._create_organization_invitations_table.php`,
`app/Models/OrganizationInvitation.php`, `database/factories/OrganizationInvitationFactory.php`
**Depends on**: None
**Reuses**: `BelongsToOrganization` trait; shape de campos de `ImpersonationToken`
**Requirement**: ORGU-01
**Status**: ✅ Complete — commit `78393253`

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] Migration cria `organization_invitations` (organization_id, email, role enum, invited_by,
      token_hash unique, expires_at, accepted_at nullable, revoked_at nullable, timestamps) com
      índices `(organization_id, email)` e `(token_hash)`
- [ ] Model usa `BelongsToOrganization`, tem `organization()`/`invitedBy(): BelongsTo`
- [ ] Factory gera um convite pendente válido por padrão
- [ ] Gate check passa: `php artisan test --filter=CashTransactionTest` (suite existente, só para
      confirmar que a migration nova não quebra o schema — mesmo truque usado na feature anterior)

**Tests**: none (camada de dados pura, comportamento coberto pelos testes de T3/T4)
**Gate**: build

**Commit**: `feat(org-users): add organization_invitations table and model`

---

### T2: `OrganizationInvitationMail`

**What**: Mailable com o link assinado de convite.
**Where**: `app/Mail/OrganizationInvitationMail.php`,
`resources/views/emails/organization/invitation.blade.php`,
`tests/Feature/Mail/OrganizationInvitationMailTest.php`
**Depends on**: None
**Reuses**: `app/Mail/ImpersonationMagicLink.php` (mesma estrutura de propriedades readonly +
`envelope()`/`content()`) e seu teste `tests/Feature/Mail/ImpersonationMagicLinkTest.php` como
gabarito de asserções
**Requirement**: ORGU-01
**Status**: ✅ Complete — commit `ca7da6ab`

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] Mailable implementa `ShouldQueue`, recebe `url`, `organization`, `role`, `invitedBy`,
      `expiresAt`
- [ ] `envelope()->subject` é legível (nome da organização), `content()->view` aponta pra view nova
- [ ] View renderiza nome da organização, quem convidou, role, prazo de expiração e o link
- [ ] Teste cobre: implementa `ShouldQueue`; view correta; subject correto; `assertSeeInHtml` nos
      dados relevantes; `Mail::fake()` + `Mail::assertQueued` (mesmos 5 testes do gabarito)
- [ ] Gate check passa: `php artisan test --filter=OrganizationInvitationMailTest` — 5 passed

**Tests**: unit
**Gate**: quick

**Commit**: `feat(org-users): add OrganizationInvitationMail`

---

### T3: `OrganizationInvitationController` (convidar / listar / cancelar)

**What**: Endpoints admin-only de convite: criar (com reenvio implícito), listar pendentes,
cancelar.
**Where**: `app/Http/Controllers/Api/OrganizationInvitationController.php`,
`app/Http/Requests/StoreOrganizationInvitationRequest.php`, `routes/api.php` (dentro do grupo
tenant-scoped existente), `tests/Feature/Api/OrganizationInvitationTest.php`
**Depends on**: T1, T2
**Reuses**: guarda inline `abort_if(!$user->isAdmin($tenant->id), 403)` (padrão de
`OrganizationController::update()`); `Str::random(64)` + `hash('sha256', ...)` (padrão de
`ImpersonationController::start()`)
**Requirement**: ORGU-01, ORGU-04
**Status**: ✅ Complete — commit `4af14ba7` (executed after T4, see execution note above)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] `POST /api/organization/invitations` cria convite, enfileira `OrganizationInvitationMail`;
      convite duplicado pendente pro mesmo e-mail revoga o antigo e cria novo; e-mail já membro da
      organização atual → 422; role inválido/e-mail inválido → 422; não-admin → 403
- [ ] `GET /api/organization/invitations` lista só pendentes (não aceitos/revogados/expirados) da
      organização atual
- [ ] `DELETE /api/organization/invitations/{invitation}` seta `revoked_at`; já aceito → 422;
      convite de outra organização → 404
- [ ] Gate check passa: `php artisan test --filter=OrganizationInvitationTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(org-users): add invite/list/cancel endpoints`

---

### T4: `OrganizationInvitationAcceptController` (aceitar convite — os 3 cenários)

**What**: Página pública de aceite + endpoint de aceite cobrindo conta nova / conta existente
logada / conta existente deslogada.
**Where**: `app/Http/Controllers/OrganizationInvitationAcceptController.php`, `routes/web.php`
(`GET /convite/{token}`, fora do grupo tenant-scoped, `middleware('signed')`), `routes/api.php`
(`POST /invitations/{token}/accept`, fora do grupo tenant-scoped, `throttle:20,1`),
`tests/Feature/Api/OrganizationInvitationAcceptTest.php`
**Depends on**: T1 (não depende de T2/T3 — usa a factory de T1 direto nos testes)
**Reuses**: transação com `lockForUpdate()` (padrão de `ImpersonationController::consume()`);
`LoginResponse::intendedPath()` reaproveitado sem alteração via `session(['url.intended' => ...])`
setado manualmente
**Requirement**: ORGU-02
**Status**: ✅ Complete — commits `c5241555`, `c6234472` (token added to Inertia props)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] `show()`: token inválido/expirado/revogado/aceito → 404 sem detalhes; caso contrário retorna
      Inertia `Invitations/Accept` com `organization`, `email`, `role`, `email_has_account`,
      `viewer_matches`; se `email_has_account && !viewer_matches`, seta
      `session(['url.intended' => $request->fullUrl()])`
- [ ] `accept()` cenário A (e-mail sem conta): cria `User` com `name`+`password` do request,
      `Hash::make`, `attach` na organização do convite com o role do convite,
      `current_organization_id` = organização do convite, `Auth::login()`, marca `accepted_at`
- [ ] `accept()` cenário B (e-mail com conta, autenticado com aquele e-mail): `attach` direto no
      usuário autenticado, mesmo efeito de `current_organization_id`/`accepted_at`
- [ ] `accept()` cenário C (e-mail com conta, não autenticado ou autenticado com e-mail diferente):
      409, sem side-effect nenhum
- [ ] Dois `accept()` concorrentes no mesmo token (via `lockForUpdate()`): só o primeiro sucede, o
      segundo recebe 403 "já utilizado", sem duplicar vínculo `organization_user`
- [ ] Gate check passa: `php artisan test --filter=OrganizationInvitationAcceptTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(org-users): add invitation accept flow (new/existing/mismatched account)`

---

### T5: `OrganizationUserController` — alterar role e remover membro

**What**: Adiciona `update`/`destroy` ao controller hoje só-leitura, com guarda de último-admin e
limpeza de `current_organization_id`.
**Where**: `app/Http/Controllers/Api/OrganizationUserController.php` (modifica),
`app/Http/Requests/UpdateOrganizationUserRoleRequest.php`, `routes/api.php`,
`tests/Feature/Api/OrganizationUserManagementTest.php`
**Depends on**: None funcional — sequenciado depois de T3/T4 só por causa de `routes/api.php`
compartilhado
**Reuses**: guarda inline `abort_if(!$user->isAdmin(...), 403)`
**Requirement**: ORGU-03
**Status**: ✅ Complete — commit `ecb85528`

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] `PUT /api/organization/users/{user}` troca role no pivot da organização atual; deixaria a
      organização sem admin → 422; não-admin → 403; `{user}` de outra organização → 404
- [ ] `DELETE /api/organization/users/{user}` remove o pivot da organização atual, sem apagar
      `User` nem desvincular `created_by`/`Professional.user_id`; deixaria sem admin → 422
- [ ] Remover um usuário cujo `current_organization_id` era a organização atual: recalcula para
      outra organização à qual ele ainda pertence, ou `null` se não pertencer a nenhuma
- [ ] Gate check passa: `php artisan test --filter=OrganizationUserManagementTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(org-users): add role update and member removal`

---

### T6: `OrganizationSwitchController` + shared prop de organizações

**What**: Endpoint de troca de organização ativa + lista de organizações do usuário nos shared
props do Inertia.
**Where**: `app/Http/Controllers/Api/OrganizationSwitchController.php`, `routes/api.php`,
`app/Http/Middleware/HandleInertiaRequests.php` (modifica), `tests/Feature/Api/OrganizationSwitchTest.php`
**Depends on**: None funcional — sequenciado depois de T3/T4/T5 só por causa de `routes/api.php`
compartilhado
**Reuses**: `User::belongsToOrganization()`
**Requirement**: ORGU-06
**Status**: ✅ Complete — commit `1bf63564`

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] `POST /api/organization/switch` com `organization_id` de uma organização à qual o usuário
      pertence atualiza `current_organization_id`; organização à qual não pertence → 403, sem
      alterar estado
- [ ] `HandleInertiaRequests::share()` inclui `auth.user.organizations` (lista `{id, name}` de
      todas as organizações do usuário autenticado)
- [ ] Gate check passa: `php artisan test --filter=OrganizationSwitchTest`

**Tests**: feature
**Gate**: quick

**Commit**: `feat(org-users): add organization switch endpoint and shared prop`

---

### T7: Seção "Equipe" em `Organization.vue` [P]

**What**: Lista de membros (troca de role, remoção) + convite por e-mail + lista de convites
pendentes (cancelar), como nova seção empilhada na página `/empresa`.
**Where**: `resources/js/Pages/Organization.vue` (modifica)
**Depends on**: T3, T5
**Reuses**: padrão de seção empilhada já usado na própria página (Logo, Dados Gerais, Endereço);
padrão de formulário+lista+erro inline de `Reports.vue` (aba Transações/Conferência)
**Requirement**: ORGU-01, ORGU-03, ORGU-04, ORGU-05
**Status**: ✅ Complete — commit `9ab05bf4` (delegated to a parallel sub-agent, reviewed after)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] Lista de membros com nome, e-mail, role (select para trocar), botão remover (com confirm)
- [ ] Formulário de convite (e-mail + role) chamando `POST /organization/invitations`
- [ ] Lista de convites pendentes com botão cancelar (`DELETE /organization/invitations/{id}`)
- [ ] Erros de validação exibidos inline (mesmo padrão `Object.keys(errors).length` já usado no
      resto do app)
- [ ] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none (sem framework de teste JS neste projeto)
**Gate**: build

**Commit**: `feat(org-users): add Equipe section to Organization page`

---

### T8: `Pages/Invitations/Accept.vue` [P]

**What**: Página pública de aceite — cobre os 3 estados (form de conta nova / botão de aceite
direto / aviso de login necessário) e o estado de erro.
**Where**: `resources/js/Pages/Invitations/Accept.vue` (novo)
**Depends on**: T4
**Reuses**: estilo visual de `Pages/Auth/Register.vue`/`Login.vue` (páginas fora do `AppLayout`)
**Requirement**: ORGU-02
**Status**: ✅ Complete — commit `76c90e35` (delegated to a parallel sub-agent, reviewed after)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] Estado "conta nova": form nome+senha, submete pra `POST /invitations/{token}/accept`
- [ ] Estado "conta existente logada com o e-mail certo": botão "Aceitar" direto, sem form
- [ ] Estado "precisa logar": aviso + link pra `/login` (o backend já preparou o redirect via
      `url.intended`)
- [ ] Estado de erro (token inválido/expirado/revogado/aceito): mensagem genérica, sem detalhes
- [ ] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(org-users): add public invitation accept page`

---

### T9: Seletor de organização em `AppLayout.vue` [P]

**What**: Dropdown no header, visível só para usuários com mais de uma organização.
**Where**: `resources/js/Layouts/AppLayout.vue` (modifica)
**Depends on**: T6
**Reuses**: `auth.user.organizations` (shared prop de T6); posição ao lado do sino de notificações
já existente no header
**Requirement**: ORGU-06
**Status**: ✅ Complete — commit `c73aa9ab` (delegated to a parallel sub-agent, reviewed after)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] Seletor só aparece quando `auth.user.organizations.length > 1`
- [ ] Trocar organização chama `POST /organization/switch` e recarrega (nova requisição Inertia
      resolve o tenant novo)
- [ ] Gate check passa: `npm run check:imports && npm run build`

**Tests**: none
**Gate**: build

**Commit**: `feat(org-users): add organization switcher to header`

---

### T10: Gate final da feature

**What**: Regressão completa antes de considerar a feature pronta pra merge.
**Where**: N/A (verificação, sem arquivo novo)
**Depends on**: T7, T8, T9
**Reuses**: N/A
**Requirement**: ORGU-01 a ORGU-06 (todas)
**Status**: ✅ Complete

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [x] `composer run test` 100% verde — 1516 passed, 8 skipped, 0 failed
- [x] `npm run check:imports && npm run build` sem erro — 109 files checked, build 2.06s
- [x] Traceability da spec atualizada (`Pending` → `Verified` em cada ORGU-0X)

**Tests**: none (task de verificação, não de código)
**Gate**: build

**Commit**: `docs(specs): mark organization-user-management requirements verified`

---

## Parallel Execution Map

```
Phase 1 (Parallel):
  T1 [P] ─┐
  T2 [P] ─┴──→ Phase 2

Phase 2 (Sequential — routes/api.php + routes/web.php compartilhados):
  T3 → T4 → T5 → T6

Phase 3 (Parallel — arquivos .vue disjuntos):
  T7 [P] (needs T3, T5)
  T8 [P] (needs T4)
  T9 [P] (needs T6)

Phase 4 (Sequential):
  T7, T8, T9 → T10
```

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T1: Migration + model + factory | 1 tabela, 1 model, 1 factory (cohesivo) | ✅ Granular |
| T2: Mailable + view + teste | 1 classe + 1 view + 1 teste | ✅ Granular |
| T3: Controller de convite (3 endpoints) | 1 controller, 3 métodos da mesma história | ✅ Granular (cohesivo, mesma US) |
| T4: Controller de aceite (2 métodos, 3 cenários) | 1 controller, mesma história (ORGU-02) | ✅ Granular (cohesivo, mesma US) |
| T5: Controller existente + 2 métodos novos | 1 controller, mesma história (ORGU-03) | ✅ Granular (cohesivo, mesma US) |
| T6: Controller de troca + shared prop | 1 controller + 1 alteração pontual em middleware | ✅ Granular |
| T7: Seção Equipe (1 arquivo) | 1 arquivo `.vue`, 1 seção coesa | ✅ Granular |
| T8: Página de aceite (1 arquivo) | 1 arquivo `.vue` novo | ✅ Granular |
| T9: Seletor de organização (1 arquivo) | 1 alteração pontual em `AppLayout.vue` | ✅ Granular |
| T10: Gate final | Verificação, sem código novo | ✅ Granular |

---

## Diagram-Definition Cross-Check

| Task | Depends On (task body) | Diagram Shows | Status |
| --- | --- | --- | --- |
| T1 | None | Nenhuma seta de entrada | ✅ Match |
| T2 | None | Nenhuma seta de entrada | ✅ Match |
| T3 | T1, T2 | T1→T3, T2→T3 (via Phase 1→2) | ✅ Match |
| T4 | T1 (+ sequenciado após T3 por arquivo) | Phase 1→2, T3→T4 | ✅ Match |
| T5 | Nenhuma funcional (+ sequenciado após T4) | T4→T5 | ✅ Match |
| T6 | Nenhuma funcional (+ sequenciado após T5) | T5→T6 | ✅ Match |
| T7 | T3, T5 | Phase 2→3, `needs T3, T5` anotado | ✅ Match |
| T8 | T4 | Phase 2→3, `needs T4` anotado | ✅ Match |
| T9 | T6 | Phase 2→3, `needs T6` anotado | ✅ Match |
| T10 | T7, T8, T9 | T7,T8,T9 → T10 | ✅ Match |

---

## Test Co-location Validation

| Task | Code Layer Created/Modified | Matrix Requires (convenção do projeto) | Task Says | Status |
| --- | --- | --- | --- | --- |
| T1: migration/model/factory | Camada de dados pura | Nenhum teste dedicado (precedente: `CashReconciliation` model+migration não teve teste próprio, coberto pelos testes de controller) | none | ✅ OK |
| T2: Mailable | Mailable isolado — testável sem controller (precedente `ImpersonationMagicLinkTest`) | unit (Mailable é testável isoladamente, não é dependência de compilação — não pode ser adiado pra T3) | unit | ✅ OK |
| T3: Controller (Feature/API) | Endpoint HTTP tenant-scoped | feature (mesmo padrão de `CashReconciliationTest`) | feature | ✅ OK |
| T4: Controller (Feature/API, público) | Endpoint HTTP público | feature | feature | ✅ OK |
| T5: Controller (Feature/API) | Endpoint HTTP tenant-scoped | feature | feature | ✅ OK |
| T6: Controller (Feature/API) + middleware | Endpoint HTTP tenant-scoped | feature | feature | ✅ OK |
| T7: Vue page (seção) | Sem framework de teste JS neste projeto (confirmado: só PHPUnit) | none | none | ✅ OK |
| T8: Vue page (nova) | Sem framework de teste JS | none | none | ✅ OK |
| T9: Vue layout (alteração pontual) | Sem framework de teste JS | none | none | ✅ OK |
| T10: Gate final | Verificação, não produz código | none | none | ✅ OK |

Todas as três validações passam — nenhuma restruturação necessária antes de apresentar.

---

## Sobre ferramentas (MCPs/Skills)

Nenhuma task desta feature precisa de MCP ou skill externa — tudo reaproveita padrões já
estabelecidos no próprio código (Mailables, Form Requests, controllers enxutos, `abort_if` inline,
`lockForUpdate()`), sem biblioteca nova nem API externa desconhecida. Se durante a execução surgir
algo que precise de doc externa (ex: comportamento específico do Sanctum/Fortify que eu não tenha
certeza), sigo a Knowledge Verification Chain (código → docs do projeto → Context7 → web) antes de
assumir.
