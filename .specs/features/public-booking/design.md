# Agendamento Público — Design

**Spec**: `.specs/features/public-booking/spec.md`
**Status**: Draft

---

## Architecture Overview

Um único controller público (`PublicBookingController`) resolve a organização pelo `slug` e chama
`TenantManager::setCurrentTenant($organization)` manualmente no início de cada ação — diferente do
`OrganizationInvitationAcceptController` (que evita setar tenant de propósito, pois busca por
token entre organizações). Aqui a organização já é conhecida pelo slug, então setar o tenant é o
padrão certo: toda query subsequente em `Service`/`Professional`/`Appointment`/`BusinessHour`/
`ProfessionalTimeBlock` (todos `BelongsToOrganization`) fica automaticamente escopada, sem
`withoutGlobalScope` em lugar nenhum.

```mermaid
graph TD
    A[GET /agendar/slug] --> B[PublicBookingController::show]
    B --> C[Organization::where slug, resolve tenant]
    C --> D[Inertia: org + services ativos + professionals ativos]

    E[GET /api/public/slug/availability] --> F[PublicBookingController::availability]
    F --> C
    F --> G[AvailableSlotFinder]
    G --> H[gera candidatos: opens_at + n * duration_minutes]
    G --> I[AvailabilityChecker::isAvailable por candidato]
    G --> J[retorna só os disponíveis]

    K[POST /api/public/slug/appointments] --> L[PublicBookingController::store]
    L --> C
    L --> M[AvailabilityChecker::isAvailable — revalida, bloqueio rígido]
    M -->|indisponível| N[422]
    M -->|disponível| O[Customer: busca por telefone ou cria]
    O --> P[BuildsAppointmentSnapshot trait — mesma lógica de AppointmentController]
    P --> Q[Appointment::create status=scheduled]
    Q --> R[CustomerConsent::create]
    Q --> S[event AppointmentCreated]
    S --> T[listeners já existentes: e-mail + notificação admin]
```

---

## Code Reuse Analysis

### Existing Components to Leverage

| Component | Location | How to Use |
| --- | --- | --- |
| `AvailabilityChecker::isAvailable()` | `app/Services/AvailabilityChecker.php` | Reusado sem alteração — mesma assinatura, mesma lógica. Aqui o resultado vira bloqueio rígido (422 se indisponível), não só um campo informativo |
| `OrganizationSlugService` | `app/Multitenancy/OrganizationSlugService.php` | Não precisa de mudança — `slug` já é gerado/normalizado na criação da organização; esta feature só faz `Organization::where('slug', $slug)->first()` |
| `TenantManager::setCurrentTenant()` | `app/Services/TenantManager.php` | Chamado manualmente no início de cada ação do controller público (mesmo padrão de `EnsureSuperAdmin`/fluxo de registro — setar tenant fora do `TenantMiddleware` normal) |
| `AppointmentCreated` event + `SendAppointmentConfirmation`/`NotifyAdminsOfNewAppointment` listeners | `app/Events/AppointmentCreated.php`, `app/Listeners/` | Reusados sem nenhuma alteração — disparar o evento na criação já aciona os dois |
| `throttle:20,1` (mesmo nível já usado em `/invitations/{token}/accept`) | `routes/api.php` | Mesmo middleware aplicado às rotas públicas novas — superfície anônima, mesma preocupação de abuso |
| Padrão de resolução de tenant fora do grupo padrão | `app/Http/Controllers/OrganizationInvitationAcceptController.php` | Mesma família de "controller público fora do `auth + TenantMiddleware`", mesmo estilo de código |

### Integration Points

| System | Integration Method |
| --- | --- |
| `routes/web.php` | `GET /agendar/{slug}` fora do grupo `auth:sanctum + TenantMiddleware`, Inertia |
| `routes/api.php` | `GET /public/{slug}/availability`, `POST /public/{slug}/appointments` fora do grupo tenant-scoped, com `throttle` |
| `app/Http/Controllers/Api/AppointmentController.php` | `buildServiceSnapshot()` (privado) extraído para uma trait nova, reusada por este controller também — ver Tech Decisions |

---

## Components

### `CustomerConsent` (model) + migration + factory

- **Purpose**: Registro de consentimento LGPD de um `Customer` (não `User` — `ConsentLog` existente
  não serve, é atrelado a `user_id NOT NULL`).
- **Location**: `app/Models/CustomerConsent.php`, `database/migrations/..._create_customer_consents_table.php`, `database/factories/CustomerConsentFactory.php`
- **Interfaces**: `customer(): BelongsTo`
- **Dependencies**: `BelongsToOrganization`, `SoftDeletes` (mirrora `ConsentLog`, o análogo mais
  próximo — não os ledgers mais recentes como `OrganizationInvitation`/`CashReconciliation`, que
  são conceitualmente diferentes: token/snapshot descartável vs. prova legal de consentimento)
- **Reuses**: nada de `LegalService`/`ConsentLog` — registro independente, mesmo `Requirement`
  (LGPD) mas ator diferente

### `BuildsAppointmentSnapshot` (trait, extraído)

- **Purpose**: Extrai `AppointmentController::buildServiceSnapshot()` (hoje privado) para ser
  reusado também pelo controller público — mesma lógica de calcular `ends_at`,
  `professional_amount`/`salon_amount` a partir de um `Service`.
- **Location**: `app/Http/Controllers/Concerns/BuildsAppointmentSnapshot.php`
- **Interfaces**: `buildServiceSnapshot(Appointment $appointment, Service $service, bool $setStatus = false): array` (assinatura idêntica à atual)
- **Reuses**: é literalmente o método existente, só movido — `AppointmentController` passa a `use`
  a trait em vez de ter o método próprio; nenhuma mudança de comportamento

### `AvailableSlotFinder` (novo serviço)

- **Purpose**: Gera a lista de horários candidatos dentro do horário de funcionamento e filtra
  pelos realmente disponíveis via `AvailabilityChecker`.
- **Location**: `app/Services/AvailableSlotFinder.php`
- **Interfaces**: `forDate(Professional $professional, Service $service, string $date): array<string>`
  — retorna array de strings `'H:i'`
- **Dependencies**: `AvailabilityChecker`, `BusinessHour`
- **Reuses**: `AvailabilityChecker::isAvailable()` por candidato (não reimplementa nenhuma regra de
  disponibilidade, só gera os candidatos e filtra)

### `PublicBookingController`

- **Purpose**: As 3 ações do fluxo público — mostrar a página, listar horários, confirmar.
- **Location**: `app/Http/Controllers/PublicBookingController.php` (fora de `Api/`, mesma pasta de
  `OrganizationInvitationAcceptController.php` — mistura Inertia + JSON, não é um resource
  tenant-scoped)
- **Interfaces**:
  - `show(string $slug)` — resolve organização (404 se não existir ou não `active`/`trial`),
    seta tenant, `Inertia::render('PublicBooking/Show', [...])` com organização + serviços ativos +
    profissionais ativos
  - `availability(Request $request, string $slug)` — resolve organização, valida
    `professional_id`/`service_id`/`date` (data não pode ser passado), chama
    `AvailableSlotFinder::forDate()`, retorna JSON `{slots: string[]}`
  - `store(Request $request, string $slug)` — resolve organização, valida campos (inline
    `$request->validate([...])`, mesmo padrão de `AppointmentController::update()`/
    `OrganizationSwitchController`), revalida disponibilidade (`AvailabilityChecker`, 422 se
    indisponível), busca/cria `Customer` por telefone, cria `Appointment` (via
    `BuildsAppointmentSnapshot`), cria `CustomerConsent`, dispara `AppointmentCreated`
- **Dependencies**: `AvailableSlotFinder`, `AvailabilityChecker`, `BuildsAppointmentSnapshot`
- **Reuses**: tudo listado acima — este controller não introduz nenhuma regra de disponibilidade
  nova, só orquestra o que já existe

### Frontend: `Pages/PublicBooking/Show.vue` (novo, página pública)

- **Purpose**: Wizard de 4 passos — serviço → profissional → data/horário → dados do cliente +
  consentimento → confirmação.
- **Location**: `resources/js/Pages/PublicBooking/Show.vue`
- **Reuses**: estilo visual "página fora do `AppLayout`" já estabelecido em
  `Pages/Invitations/Accept.vue`/`Pages/Auth/*`, mas sem usar `AuthenticationCard` (esse componente
  é pensado pra um card pequeno de login/cadastro, não pra um wizard com grade de serviços +
  calendário) — layout próprio mantendo a mesma paleta/tipografia. Chama
  `GET /api/public/{slug}/availability` via `useApi()` (que já usa `baseURL: '/api'`, funciona
  igual sem autenticação) e `POST /api/public/{slug}/appointments` na confirmação.

---

## Data Models

### `customer_consents`

```
id                 bigint PK
organization_id    bigint FK -> organizations, cascadeOnDelete
customer_id        bigint FK -> customers, cascadeOnDelete
ip_address         string(45) nullable
user_agent         text nullable
accepted_at        datetime
created_at/updated_at
deleted_at (soft delete, mirrora ConsentLog)

index (customer_id)
```

**Relationships**: `belongsTo(Customer)`.

---

## Error Handling Strategy

| Error Scenario | Handling | User Impact |
| --- | --- | --- |
| Slug inexistente ou organização suspensa | 404 sem detalhes | Página de erro genérica (mesma decisão de não vazar info do aceite de convite) |
| `date` no passado em `availability` | 422 | Front não deveria nem permitir escolher, mas o backend garante |
| Dia fechado na grade de funcionamento | Lista vazia (`{slots: []}`), não erro | UI mostra "nenhum horário disponível nesse dia" |
| `consent` ausente/false em `store` | 422 | Form não deixa avançar sem marcar o checkbox, backend garante de novo |
| Horário escolhido ficou indisponível entre a consulta e o envio (corrida) | 422 com mensagem clara, nenhuma escrita acontece | UI pede pra escolher outro horário e atualiza a lista |
| Telefone duplicado entre `Customer`s | Usa o mais recente (`orderByDesc('created_at')->first()`), sem erro | Transparente pro cliente — decisão de produto já tomada |

---

## Tech Decisions (only non-obvious ones)

| Decision | Choice | Rationale |
| --- | --- | --- |
| `buildServiceSnapshot()` vira trait compartilhada | `BuildsAppointmentSnapshot`, movida de `AppointmentController` (privado) pra `app/Http/Controllers/Concerns/` | Mesma lógica de cálculo de `ends_at`/comissão precisa ser idêntica nos dois controllers — extrair evita duplicar a fórmula (e divergir por acidente depois) |
| Consentimento do `Customer` é um registro novo, não uma extensão do `ConsentLog` existente | Nova tabela `customer_consents` | `ConsentLog.user_id` é `NOT NULL` — tornar nullable e adicionar `customer_id` mexeria numa tabela legalmente sensível já em produção; mais seguro manter os dois ledgers separados (User = termos da plataforma, Customer = consentimento pontual de uma coleta de dado) |
| `services()`/`professionals()` não são endpoints separados | Vêm como props do `Inertia::render` em `show()` | Nenhum dos dois depende de escolha dinâmica do usuário (profissionais não são filtrados por serviço, não existe essa associação no banco) — só `availability` precisa ser uma chamada dinâmica de verdade |
| Validação de `store()`/`availability()` é inline no controller (`$request->validate([...])`), não uma `FormRequest` dedicada | Mesmo padrão de `AppointmentController::update()`/`OrganizationSwitchController` | Uma `FormRequest` rodaria `rules()` antes do controller resolver a organização pelo slug — as regras `exists:services,id,organization_id,X` precisariam resolver o `slug` de novo, duplicando a lógica de resolução; mais simples manter tudo no controller, que já resolve o tenant primeiro |
| Slot inicial sempre em `opens_at`, passo = `duration_minutes` do serviço | Sem configuração de granularidade separada | Mais simples e previsível; evita inventar mais um campo de configuração sem pedido explícito |
