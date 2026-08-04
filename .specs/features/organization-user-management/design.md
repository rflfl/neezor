# Convite e Gestão de Usuários da Organização — Design

**Spec**: `.specs/features/organization-user-management/spec.md`
**Status**: Draft

---

## Architecture Overview

O convite é um token opaco (mesmo padrão de `ImpersonationToken`): hash SHA-256 em banco, expira em
7 dias, marcado como aceito/revogado em vez de apagado. A página de aceite é pública (fora dos
grupos `auth:sanctum + TenantMiddleware`), porque quem abre o link ainda não tem sessão nem tenant.
A criação de usuário no fluxo "conta nova" é deliberadamente **não** reaproveita
`Actions\Fortify\CreateNewUser` — essa action cria uma organização nova + trial de billing para
quem se cadastra sozinho, o que é o comportamento errado para alguém entrando numa organização já
existente por convite.

```mermaid
graph TD
    A[Admin: POST /api/organization/invitations] --> B[OrganizationInvitation criado + token hash]
    B --> C[Mail::queue OrganizationInvitationMail]
    C --> D[Convidado abre GET /convite/token signed]
    D --> E{E-mail já tem conta?}
    E -->|Não| F[Formulário nome+senha]
    E -->|Sim, logado com esse e-mail| G[Botão Aceitar direto]
    E -->|Sim, não logado / e-mail diferente| H[session url.intended = accept page + redirect /login]
    H --> I[Login normal via Fortify]
    I -->|LoginResponse le url.intended| D
    F --> J[POST /api/invitations/token/accept]
    G --> J
    J --> K[DB transaction: lock invitation, valida, cria/vincula User]
    K --> L[organization_user attach + current_organization_id = org do convite]
    L --> M[Auth::login]

    N[Usuario multi-org] --> O[Seletor no AppLayout header]
    O --> P[POST /api/organization/switch]
    P --> Q[valida belongsToOrganization + atualiza current_organization_id]
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `ImpersonationToken` (token_hash + expires_at + revoked_at/used_at, consumo via transação com lock) | `app/Models/ImpersonationToken.php`, `ImpersonationController::consume()` | Mesmo esqueleto para `OrganizationInvitation` — token opaco de 64 chars, hash SHA-256, `DB::transaction` + `lockForUpdate()` na consumição |
| `URL::temporarySignedRoute()` + Mail com link | `ImpersonationController::start()`, `app/Mail/ImpersonationMagicLink.php` | Mesmo padrão para gerar o link de `GET /convite/{token}` e para `OrganizationInvitationMail` |
| `User::isAdmin($organizationId)` / `belongsToOrganization($organizationId)` | `app/Models/User.php` | Toda checagem de permissão admin-only desta feature reusa esses dois métodos, sem nova infra |
| `abort_if(!$user->isAdmin($organization->id), 403)` — guarda inline, sem Policy dedicada | `app/Http/Controllers/Api/OrganizationController.php::update()` | `OrganizationUserController`/`OrganizationInvitationController` seguem o mesmo padrão do controller-irmão (gestão de organização), em vez de criar `OrganizationUserPolicy`/`OrganizationInvitationPolicy` novas — é sub-recurso de "organização", não um resource tenant-scoped com Policy própria como `CashTransaction` |
| `LoginResponse::intendedPath()` (lê `session('url.intended')`) | `app/Http/Responses/LoginResponse.php` | Reusado **sem alteração** — quando o e-mail do convite já tem conta e o visitante não está logado, `show()` seta `session(['url.intended' => $request->fullUrl()])` manualmente antes de indicar "precisa logar" (mesmo efeito que o middleware `auth` teria, mas aplicado à mão porque a rota de aceite não é protegida) |
| `BelongsToOrganization` trait (global scope condicional: só filtra se houver tenant) | `app/Models/Concerns/BelongsToOrganization.php` | `OrganizationInvitation` usa o trait — nas rotas admin (tenant-scoped) o scope filtra normalmente; nas rotas públicas de aceite (sem tenant setado) o scope vira no-op, permitindo achar o convite de qualquer organização pelo token |
| Padrão de controller enxuto sem service layer (`CashReconciliationController`) | `app/Http/Controllers/Api/CashReconciliationController.php` | Mesmo nível de abstração — lógica de cálculo/validação direto no controller, sem introduzir uma camada de serviço nova |
| `StoreCashReconciliationRequest`/`StoreCashTransactionRequest` (Form Request simples) | `app/Http/Requests/` | Mesmo padrão para `StoreOrganizationInvitationRequest`/`UpdateOrganizationUserRoleRequest` |

### Integration Points

| System | Integration Method |
| --- | --- |
| `routes/api.php` | Rotas admin (`/organization/invitations*`, `/organization/users/{user}` PUT/DELETE, `/organization/switch`) entram dentro do grupo tenant-scoped já existente; `POST /invitations/{token}/accept` entra **fora** do grupo, com `throttle:20,1` próprio |
| `routes/web.php` | `GET /convite/{token}` entra fora do grupo `auth:sanctum + TenantMiddleware`, com `middleware('signed')` |
| `HandleInertiaRequests::share()` | Adiciona `auth.user.organizations` (lista `{id, name}` de todas as organizações do usuário) — só assim o seletor no header sabe o que mostrar, sem round-trip extra |
| `Mail` (Resend, já configurado) | Novo `App\Mail\OrganizationInvitationMail`, despachado via `Mail::to($email)->queue(...)`, mesmo padrão de `AppointmentConfirmation`/`MonthlyReport` |

---

## Components

### `OrganizationInvitation` (model) + migration + factory

- **Purpose**: Registro de um convite pendente/aceito/revogado — não um usuário, não um vínculo,
  um estado transitório entre os dois.
- **Location**: `app/Models/OrganizationInvitation.php`, `database/migrations/..._create_organization_invitations_table.php`, `database/factories/OrganizationInvitationFactory.php`
- **Interfaces**: `organization()`, `invitedBy(): BelongsTo`, scope implícito via `BelongsToOrganization`
- **Dependencies**: `BelongsToOrganization` trait
- **Reuses**: mesmo shape de campos de `ImpersonationToken` (token_hash/expires_at/revoked_at), mas com timestamps normais (precisa de `created_at` visível na UI — ORGU-05 mostra "convidado há X dias")

### `OrganizationInvitationController` (tenant-scoped)

- **Purpose**: CRUD de convites (criar, listar pendentes, cancelar) — admin-only.
- **Location**: `app/Http/Controllers/Api/OrganizationInvitationController.php`
- **Interfaces**:
  - `index()` — lista convites pendentes (não aceitos, não revogados, não expirados) da organização atual
  - `store(StoreOrganizationInvitationRequest)` — cria/reenvia convite, enfileira e-mail
  - `destroy(OrganizationInvitation $invitation)` — cancela (seta `revoked_at`)
- **Dependencies**: `App\Mail\OrganizationInvitationMail`, `TenantManager`
- **Reuses**: guarda inline `abort_if(!$user->isAdmin(...), 403)`, `Str::random(64)` + `hash('sha256', ...)` (mesmo de `ImpersonationController::start()`)

### `OrganizationInvitationAcceptController` (público, sem tenant)

- **Purpose**: Mostrar a página de aceite e processar o aceite nos 3 cenários da ORGU-02.
- **Location**: `app/Http/Controllers/OrganizationInvitationAcceptController.php` (fora de `Api/` —
  mistura Inertia `show()` + JSON `accept()`, não é um resource tenant-scoped)
- **Interfaces**:
  - `show(string $token)` — Inertia `render('Invitations/Accept', [...])`; calcula `email_has_account`
    (`User::where('email', $invitation->email)->exists()`) e `viewer_matches` (usuário autenticado
    com o mesmo e-mail do convite); se `email_has_account && !viewer_matches`, seta
    `session(['url.intended' => $request->fullUrl()])`
  - `accept(Request $request, string $token)` — `DB::transaction` com `lockForUpdate()` no convite;
    valida `expires_at`/`revoked_at`/`accepted_at`; resolve os 3 casos (ver Error Handling); no
    sucesso, `organization()->attach($orgId, ['role' => $invitation->role])`,
    `update(['current_organization_id' => $orgId])`, `Auth::login($user)`, marca `accepted_at`
- **Dependencies**: `Hash`, `Auth`, `DB`
- **Reuses**: transação com lock idêntica à `ImpersonationController::consume()` (fase 1: consumir
  atomicamente; fase 2: side-effects de auth/tenant fora da transação)

### `OrganizationUserController` (extensão)

- **Purpose**: Adiciona `update`/`destroy` ao controller hoje só-leitura.
- **Location**: `app/Http/Controllers/Api/OrganizationUserController.php`
- **Interfaces**:
  - `update(UpdateOrganizationUserRoleRequest $request, User $user)` — troca role no pivot da
    organização atual; guarda de último-admin antes de aplicar
  - `destroy(User $user)` — `detach` do pivot da organização atual; guarda de último-admin; se
    `$user->current_organization_id === $tenant->id`, recalcula para outra organização do usuário
    (`$user->organizations()->where('organizations.id', '!=', $tenant->id)->first()?->id`) ou `null`
- **Dependencies**: `TenantManager`
- **Reuses**: guarda inline `abort_if(...isAdmin...)`, mesmo padrão do `OrganizationController`

### `OrganizationSwitchController` (novo, tenant-scoped mas sem depender do tenant atual estar "certo")

- **Purpose**: Troca `current_organization_id` para outra organização à qual o usuário já pertence.
- **Location**: `app/Http/Controllers/Api/OrganizationSwitchController.php`
- **Interfaces**: `__invoke(Request $request)` — body `{organization_id}`; `abort_if(!$user->belongsToOrganization($id), 403)`; `$user->update(['current_organization_id' => $id])`
- **Dependencies**: nenhuma nova
- **Reuses**: `belongsToOrganization()`, mesmo estilo single-action controller de `DashboardController`/`ReportsController`

### `App\Mail\OrganizationInvitationMail`

- **Purpose**: E-mail com o link assinado de convite.
- **Location**: `app/Mail/OrganizationInvitationMail.php`
- **Reuses**: mesma estrutura de `ImpersonationMagicLink`/`AppointmentConfirmation` (Markdown mailable, `Mail::to()->queue()`)

### Frontend: `Pages/Invitations/Accept.vue` (novo, página pública)

- **Purpose**: Renderiza os 3 estados (form de conta nova / botão de aceite direto / aviso de
  login necessário) e o estado de erro (token inválido/expirado/revogado/aceito).
- **Location**: `resources/js/Pages/Invitations/Accept.vue`
- **Reuses**: estilo visual de `Pages/Auth/Register.vue`/`Login.vue` (mesma família de páginas
  "fora do app", sem `AppLayout`)

### Frontend: seção "Equipe" em `Organization.vue`

- **Purpose**: Lista de membros (com troca de role / remoção) + lista de convites pendentes (com
  cancelar) + formulário de convite.
- **Location**: `resources/js/Pages/Organization.vue`
- **Tech Decision**: `Organization.vue` **não é uma página em abas** hoje (é seções empilhadas:
  Logo, Dados Gerais, Endereço) — diferente de `Reports.vue`. A spec original (G6) citava o padrão
  de abas do `Reports.vue`, mas o padrão real desta página é seção empilhada; adicionar "Equipe"
  como mais uma seção (não uma aba) é a mudança mais cirúrgica e consistente com o arquivo que
  estou tocando, em vez de retrofitar a página inteira para abas por causa de uma seção nova.

### Frontend: seletor de organização em `AppLayout.vue`

- **Purpose**: Dropdown no header, visível só quando `$page.props.auth.user.organizations.length > 1`.
- **Location**: `resources/js/Layouts/AppLayout.vue` (dentro do `<header>`, ao lado do sino de
  notificações já existente)
- **Reuses**: `auth.user.organizations` (novo shared prop), `router.post` do Inertia para
  `/api/organization/switch` seguido de reload (Inertia refetch já resolve o novo tenant no próximo
  request)

---

## Data Models

### `organization_invitations`

```
id                 bigint PK
organization_id    bigint FK -> organizations, cascadeOnDelete
email              string(255)
role               enum(admin, attendant)
invited_by         bigint FK -> users, restrictOnDelete
token_hash         string(64) unique
expires_at         datetime
accepted_at        datetime nullable
revoked_at         datetime nullable
created_at/updated_at

index (organization_id, email)
index (token_hash)
```

**Relationships**: `belongsTo(Organization)`, `belongsTo(User, 'invited_by')`. Sem soft delete —
estado transitório resolvido por `accepted_at`/`revoked_at`, mesmo raciocínio de `ImpersonationToken`
(não é uma entidade de negócio, é um token de fluxo).

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
| --- | --- | --- |
| Convite para e-mail já membro da organização atual | 422 na `store()` | Admin vê mensagem "já é membro" no form |
| Convite duplicado pendente para o mesmo e-mail | Revoga o antigo, cria novo (não é erro) | Admin não percebe diferença — é reenvio |
| Token inválido/inexistente em `show()`/`accept()` | 404 (Inertia) / 404 (JSON) sem detalhes | Página de erro genérica, sem vazar quem convidou |
| Token expirado/revogado/já aceito | Mesma resposta de "inválido" acima — não diferencia o motivo ao público | Evita side-channel (não dá pra saber se um convite existiu e foi aceito vs nunca existiu) |
| Aceite tentando remover o último admin (via race: dois aceites simultâneos não se aplica aqui, mas troca de role/remoção sim) | 422 com mensagem "organização precisa de pelo menos um admin" | Admin vê erro claro no form de gestão de equipe |
| `accept()` concorrente (dois cliques na mesma aba/duas abas) | `lockForUpdate()` garante que só o primeiro marca `accepted_at`; o segundo recebe 403 "convite já utilizado" | Segunda tentativa falha com mensagem clara, sem duplicar vínculo |
| E-mail já tem conta, visitante logado com e-mail diferente | 409 explícito pedindo logout antes de aceitar (não redireciona para login automaticamente, porque logar como o convidado já apagaria a sessão errada de forma confusa) | Página mostra "Você está logado como X, mas o convite é para Y — saia e entre com a conta correta" |
| Troca de organização para id que o usuário não pertence | 403 | Nenhuma mudança de estado; front-end não deveria nem oferecer essa opção, mas o backend garante |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
| --- | --- | --- |
| Criar `User` no aceite (conta nova) | Lógica própria no `accept()`, **não** reusa `Actions\Fortify\CreateNewUser` | Essa action sempre cria uma organização nova + trial de billing — errado para quem está entrando numa organização já existente |
| Autorização de convite/gestão de equipe | Guarda inline `abort_if(!$user->isAdmin($tenantId), 403)`, sem Policy dedicada | Mesmo padrão já usado em `OrganizationController::update()` para o controller-irmão; criar `OrganizationUserPolicy`/`OrganizationInvitationPolicy` adicionaria uma camada sem ganho, já que não há resource com Route Model Binding tenant-ambíguo aqui (o alvo é sempre "usuário da organização atual") |
| "Equipe" como seção nova vs. aba | Seção empilhada, seguindo o padrão real de `Organization.vue` hoje | A spec original citava o padrão de abas do `Reports.vue`, mas essa não é a estrutura de `Organization.vue` — mudança cirúrgica > retrofit de página inteira |
| Lista de organizações do usuário para o seletor | Shared prop do Inertia (`auth.user.organizations`), sempre computada | Query trivial (join indexado), evita um round-trip extra só para popular um dropdown que abre com frequência baixa |
| `GET /convite/{token}` com `middleware('signed')`, `POST /invitations/{token}/accept` sem | Só o link emitido por e-mail carrega assinatura HMAC; o accept é chamado pelo próprio front depois, autenticado pelo hash do token em banco | Mesma divisão de responsabilidade de `ImpersonationController` (`consume()` é `signed`, mas a validação real de estado — usado/revogado/expirado — é manual no corpo do método) |
| Redirecionar para login preservando o convite | Seta `session(['url.intended' => ...])` manualmente em `show()` | Reusa `LoginResponse::intendedPath()` sem tocar nele — a rota de aceite não passa pelo middleware `auth` (que faria isso automaticamente), então replico o efeito à mão |
| Expiração do convite | 7 dias (vs. 15 min de `ImpersonationToken`) | Convite é para alguém de fora checar o e-mail com calma; impersonação é uma ação administrativa imediata — contextos diferentes, expiração diferente |
