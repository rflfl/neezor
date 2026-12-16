# Histórico Técnico — Neezor

> Controle interno de atualizações, alterações e decisões arquiteturais do projeto.
> **Lido por agentes de IA:** este documento resume o estado atual do projeto para facilitar o contexto.

---

## Preço contratado e contrato do checkout — 2026-12-16

Assinaturas guardam `price_cents` e trocas de plano agendadas guardam
`scheduled_price_cents`. A edição do catálogo vale para novas assinaturas;
contratos existentes mantêm o valor registrado. Checkout, reativação, portal,
reconciliação e MRR usam o preço contratado. Uma troca de plano solicitada pelo
cliente registra o preço do plano escolhido e o mantém até sua aplicação.

A migração `2026_12_16_000002` preenche os contratos existentes com os preços
locais do catálogo no momento da migração. Não altera valores no Asaas nem
reconstrói reajustes históricos; divergências remotas anteriores continuam
sendo auditadas pela reconciliação. Novas assinaturas capturam o preço vigente.

O checkout exige um plano ativo, não arquivado e correspondente ao plano atual
da empresa. O provedor também verifica o ID recebido antes de criar o pagamento.
O DTO remoto mantém os centavos e a reconciliação converte o valor para centavos
com arredondamento, evitando alertas falsos para valores como R$ 59,90.

O formulário de catálogo explica a preservação dos contratos e deixa de bloquear
alterações pelo antigo limite de impacto em MRR, pois a edição não altera o
valor das assinaturas existentes.

Validação: 220 testes focados aprovados (722 assertions); 23 testes de integração
do guard, contrato e checkout aprovados. No navegador, edição de catálogo,
preservação do valor no portal e rejeição de outro plano passaram sem erros de
JavaScript. Imports, build e verificação de whitespace também passaram.
Na suíte geral (sem o grupo de sandbox Asaas), 1.809 testes passaram, 7 foram
ignorados e persistiu somente a falha externa a billing em
`PublicCustomerGuardTest:47`, já registrada antes desta continuação.

---

## Desativação do billing manual — 2026-12-16

O provedor manual deixa de estar disponível no catálogo de drivers. Asaas é o
padrão para novos cadastros; configurações antigas com `manual` e caches legados
são resolvidos para Asaas. A migração `2026_12_16_000001` muda o default do banco e
atualiza assinaturas manuais existentes, com auditoria `billing.manual_disabled`.
Ela preserva status, acesso, datas e referências externas e não cria cobranças.

Contas sem assinatura/autorização remota recebem `payment_method.status = none`
no portal, com ativação de Pix, cartão ou boleto pelo checkout. O histórico passa
a usar `pending_setup` para pagamento ainda não configurado. A implementação
manual antiga permanece apenas para desserializar caches legados e testes.

Validação: 159 testes de billing aprovados, incluindo migração sem criação de
cobranças, descarte de cache manual e ativação pendente no portal; imports e build
aprovados. Na suíte geral, 1.799 testes passaram, 7 foram ignorados e houve uma
falha fora de billing em `PublicCustomerGuardTest`, na comparação de atributos
brutos do cliente (`false`/`0`, ordem de chaves e `deleted_at`).

Para aplicar em um ambiente existente: executar `php artisan migrate --force` e
reconstruir o cache de configuração conforme o processo de deploy. O rollback
da migração restaura apenas o default da coluna; não converte contas Asaas para
manual nem desfaz autorizações externas.

---

## Manutenção de billing — 2026-12-15

Corrigidos o envio de ações JSON no console super-admin, o cálculo cumulativo de
extensão do trial e a retomada de trials suspensos por expiração comprovada na
auditoria. Extensão e expiração agora preservam a atomicidade com o audit log; o
scheduler relê o prazo sob lock antes de suspender. As implementações manual e
Asaas compartilham `TrialExtension`.

Também corrigidos o discriminante `method` na resposta Pix, encerramento do
polling por expiração/fechamento, estados de envio e erros no cadastro de planos,
e salvamento de alteração exclusiva de sandbox nas configurações Asaas.

Achados adicionais sobre resolução de provedor, reajustes, seleção de plano no
checkout e precisão de centavos estão documentados em
[Revisão de billing](BILLING_REVIEW_2026_12_15.md).

---

## [0.6.2] — 2026-08-14

### Commit principal
Exposição do link de agendamento online (`/agendar/{slug}`) na tela **Empresa**, com botão de
copiar. O recurso de agendamento público em si (`PublicBookingController`, rota `/agendar/{slug}`,
`resources/js/Pages/PublicBooking/Show.vue`) já existia desde 01/08/2026 mas nunca foi registrado
neste changelog; até esta versão, o único jeito de obter o link era o usuário montá-lo manualmente
a partir do nome do salão (documentado no FAQ de `support.md`), sem nenhuma superfície na UI
autenticada.

### Status do Projeto
**Fase:** Manutenção pós-v0.6.1
**Branch:** `develop`
**Testes:** suíte completa passando, incluindo novo teste `test_get_returns_public_booking_url`

### Funcionalidades Implementadas Nesta Versão

| Mudança | Ação |
|---|---|
| API retorna `booking_url` | `OrganizationController::present()` (`app/Http/Controllers/Api/OrganizationController.php`) inclui `booking_url` (via `route('public-booking.show', $organization->slug)`) no payload de `GET /api/organization`. Campo somente leitura — não presente em `UpdateOrganizationRequest::rules()`, então não pode ser alterado via `POST /api/organization`. |
| Card "Link de Agendamento Online" | `resources/js/Pages/Organization.vue` — novo card entre "Dados Gerais" e "Endereço" com o link em campo somente-leitura e botão "Copiar link" (`navigator.clipboard`), visível para admin e atendente. |
| Documentação de suporte atualizada | `resources/markdown/support.md`, seções "Agendamento Online" e FAQ correspondente, para refletir que o link agora é copiável na tela Empresa em vez de precisar ser montado manualmente. |

---

## [0.6.1] — 2026-07-21

### Commit principal
Remoção do multi-tenancy por subdomínio: a aplicação passa a rodar em domínio único, resolvendo a
organização do tenant exclusivamente via `current_organization_id` do usuário autenticado
(`UserCurrentOrganizationFinder`), em vez de `salao-x.neezor.com.br`. Motivado por custo de infra
(DNS/TLS wildcard por tenant) e por UX (usuário podia ficar sem saber qual subdomínio usar para
logar). Ver `.specs/features/remove-subdomain-tenancy/{spec,design,tasks}.md` e
`.specs/project/STATE.md` (AD-008).

### Status do Projeto
**Fase:** Refactor pós-v0.6.0
**Branch:** `develop`
**Spec:** `.specs/features/remove-subdomain-tenancy/{spec,design,tasks}.md`
**Testes:** 1410 passando, 8 skipped, 0 falhas (5759 assertions)

### Funcionalidades Implementadas Nesta Versão

| Mudança | Ação |
|---|---|
| Resolução de tenant unificada | `TenantMiddleware` e `HandleInertiaRequests` colapsaram para uma única implementação (`UserCurrentOrganizationFinder`), corrigindo de brinde um bug de drift: `HandleInertiaRequests` filtrava só `status = 'active'`, agora inclui `'trial'` como todo o resto do app. |
| Login/registro em domínio único | `LoginResponse`/`RegisterResponse` deixaram de redirecionar para um subdomínio; removida a resposta `409`/`X-Inertia-Location` que existia só para forçar navegação full-page na troca de host. |
| Código morto removido | `SubdomainTenantFinder`, `SubdomainUrlBuilder`, `config/multitenancy.php` e seus testes deletados. Rodapé "Seu endereço" (subdomínio) removido de `AppLayout.vue`. |
| Config simplificada | `SESSION_DOMAIN` e o padrão wildcard de CORS (`https://*.{parent}`) não dependem mais de `APP_PARENT_DOMAIN`; a env var foi removida. |

### Correção de escopo durante a execução (ver AD-008 em `.specs/project/STATE.md`)

O plano original incluía remover `organizations.slug` (migration destrutiva) por assumir que seu
único uso era o roteamento por subdomínio. Ao implementar essa etapa, descobriu-se que `slug` é
usado ativamente no console de super-admin (busca em `TenantController::index()`, payloads de
`PlatformMetricsService`, e 3 páginas Vue em `Admin/`) — uma pesquisa de blast-radius incompleta
não havia cruzado com a árvore de rotas do super-admin. A coluna e `OrganizationSlugService` foram
mantidas; apenas seu papel em roteamento de tenant foi removido (já feito nos itens acima).

---

## [0.5.2] — 2026-07-20

### Commit principal
Hardening da integração Asaas: fecha os 8 gaps encontrados em revisão (drift de preço, resume()
com cartão, cobertura de sandbox de escrita, rate-limit de webhook, matriz de idempotência,
confirmação do mecanismo de auth de webhook, e um redesenho do checkout por Cartão depois de
descobrir que o SDK JS client-side da Asaas nunca existiu — ver "Bloqueio Descoberto e Resolvido"
abaixo).

### Status do Projeto
**Fase:** Hardening pós-v0.5.1
**Branch:** `develop`
**Spec:** `.specs/features/asaas-integration-hardening/{spec,tasks}.md`
**Testes:** 1459 passando, 8 skipped, 0 falhas (5883 assertions), incluindo 3 novos testes de
sandbox contra a API real (write-path: createCustomer, Pix authorization, Boleto subscription)

### Funcionalidades Implementadas Nesta Versão

| Gap | Ação |
|---|---|
| **ASAAS-HARD-04** (P0) — drift de preço | `changePlan()` grava audit log `subscription.asaas_price_drift` quando `updateSubscriptionValue` falha; `ReconcileAsaasRowJob` agora também compara preço local (plano atual ou agendado) vs remoto, não só status. |
| **ASAAS-HARD-05** (P1) — `resume()` com cartão | Confirmado bug real: `resume()` para assinaturas Cartão chamava `createSubscription` sem dados de cartão (não há PAN/token salvo para reenviar), o que falharia com erro opaco da Asaas. Agora lança `CardResumeNotSupportedException` (422 claro) antes de tentar. |
| **ASAAS-HARD-01** (P1) — sandbox write-path | `AsaasSandboxTest` ganhou testes reais de `createCustomer`, `createPixAutomaticAuthorization` e `createSubscription` (Boleto), cada um limpando seu próprio recurso. Achado: a conta sandbox atual não tem Pix Automático habilitado (permissão da conta, não bug — teste pula graciosamente). |
| **ASAAS-HARD-07** (P2) — rate-limit | Novo teste prova que `throttle:600,1` em `POST /api/webhooks/asaas` retorna 429. |
| **ASAAS-HARD-06** (P3) — idempotência | Comentário inline documenta a matriz driver→SQLSTATE em `isUniqueViolation()`; confirmado que PostgreSQL (`23505`, driver de produção) já estava coberto. |
| **ASAAS-HARD-08** (P2) — auth de webhook | Confirmado contra a documentação oficial da Asaas que token estático + header `asaas-access-token` é o mecanismo recomendado por eles — nenhuma mudança necessária. Registrado em `.specs/project/STATE.md` (AD-001). |

### Bloqueio Descoberto e Resolvido (B-001 em `.specs/project/STATE.md`)

**A Asaas não possui SDK JS client-side de tokenização de cartão.** Confirmado contra a
documentação oficial (docs.asaas.com/docs/pci-dss-1): "Asaas does not provide the 'Client-Side
Tokenization' option via front-end". `resources/js/composables/useAsaasSdk.ts` carregava um script
(`https://cdn.asaas.com/asaas.js`) e uma API global (`window.Asaas.card.tokenize`) que não existiam
— o fluxo de checkout por Cartão em `SubscribeModal.vue` muito provavelmente falhava em
produção/sandbox no passo de tokenização.

**Correção aplicada:** `useAsaasSdk.ts` removido; `SubscribeModal.vue::submitCartao()` agora envia
os campos do cartão diretamente para `POST /api/billing/subscribe`, que já aceitava esse formato
(`SubscribeRequest`/`AsaasClient::createSubscription` não mudaram — é o padrão real e suportado
pela Asaas). Texto da UI corrigido para descrever o caminho real dos dados (HTTPS até nosso
backend, não persistido, nunca enviado a terceiros pelo navegador). Removida a allowlist CSP
`https://*.asaas.com` (script-src/connect-src) em `SecurityHeaders`, agora morta já que o navegador
não carrega mais nenhum script da Asaas nem conecta diretamente a ela.

**Pendência de negócio (não-código):** dados de cartão agora transitam visivelmente pelo backend
Laravel a cada assinatura por Cartão (não persistidos, mas presentes na requisição) — isso já era
efetivamente verdade antes (o SDK fictício nunca protegeu nada), mas uma revisão de compliance
SAQ-D é uma decisão do negócio, registrada em Deferred Ideas de `.specs/project/STATE.md`.

---

## [0.5.1] — 2026-07-13

### Commit principal
Extensão da integração Asaas — Cartão de Crédito + Boleto Bancário como métodos alternativos de assinatura recorrente (mantém compat 100% com Pix Automático v0.5.0).

### Status do Projeto
**Fase:** MVP Operacional + Asaas Billing multi-método
**Branch:** `feature/asaas-payment-methods` (a partir de `develop`)
**Testes:** 1443 passando (+22 vs v0.5.0), 7 skipped, 0 falhas (5245 assertions)

### Funcionalidades Implementadas Nesta Versão

#### 1. Asaas Payment Methods (Cartão + Boleto)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | v0.5.0 só tinha Pix Automático; salões queriam pagar via cartão ou boleto. |
| **Solução** | `PaymentMethod` enum (`pix_automatico`\|`cartao`\|`boleto`) + `subscribe()` aceita método + dados condicionais. Front com seletor 3 opções. Tokenização cartão via Asaas JS SDK (PCI-lean). |
| **Backend** | `AsaasClient::createSubscription()` (POST /subscriptions com `billingType`); `AsaasBillingProvider::subscribeCartao()` e `subscribeBoleto()`. |
| **Schema** | Nova coluna `subscriptions.payment_method` (nullable, 16 chars). Default null = assinatura Pix legado. |
| **Validação** | `SubscribeRequest` valida `payment_method` ∈ {pix_automatico, cartao, boleto}; cartao exige `credit_card.*` + `credit_card_holder_info.*`. |
| **Auditoria** | `subscription.payment_method_activated` com `payment_method`, `provider`, `customer_id`, `subscription_id` (e `payment_id` para boleto). |
| **Webhooks** | 4 novos eventos log-only: `PAYMENT_BOLETO_VIEWED`, `PAYMENT_DUNNING_REQUESTED`, `PAYMENT_DUNNING_RECEIVED`, `PAYMENT_DUNNING_DONE`. |
| **Front** | `useBilling.subscribe(SubscribeArgs)` retorna `SubscribeAuthorization` union (Pix\|Card\|Boleto). `SubscribeModal` com step `method-select` (3 cards). |
| **Asaas JS SDK** | `useAsaasSdk.ts` (lazy load) + CSP allowlist `https://*.asaas.com`. Tokeniza PAN/CVV no browser. |

#### 2. Compatibilidade 100% com Pix Automático (v0.5.0)
- Request sem `payment_method` → default `pix_automatico` (preserva callers legados)
- Subscription Pix ativo de salão em produção continua `active` após deploy
- `AsaasBillingProviderSubscribeTest` (16 testes) continua 100% verde
- 6 testes `SubscribeCardFlowTest` + 5 testes `SubscribeBoletoFlowTest` adicionados

#### 3. Documentação
- `.specs/features/asaas-payment-methods/spec.md` (6 user stories, AC verificáveis)
- `.specs/features/asaas-payment-methods/design.md` (arquitetura, 3 sequence diagrams)
- `.specs/features/asaas-payment-methods/tasks.md` (16 tasks atômicas, gates por task)
- `.specs/features/asaas-payment-methods/context.md` (6 decisões locked)
- `.specs/features/asaas-payment-methods/success.md` (relatório de execução)

### Pendências conhecidas
- [ ] Confirmar URL exata do Asaas JS SDK em `useAsaasSdk.ts` (atualmente `https://cdn.asaas.com/asaas.js` com TODO)
- [ ] Definir `ASAAS_JS_PUBLIC_KEY` em `.env` (sandbox + prod)
- [ ] Smoke test E2E contra sandbox Asaas com cartão real
- [ ] `tsconfig.json` foi criado (projeto não tinha); considerar unificar com `tsconfig.app.json` se Vite sugerir
- [ ] Adicionar flag de feature (`config('billing.enable_cartao')`) se quiser rollout gradual (YAGNI por enquanto)

### Commits
12 commits atômicos:
- `feat(billing): add PaymentMethod enum`
- `docs(specs): add Asaas payment methods feature spec + ROADMAP`
- `feat(asaas): createSubscription for credit card and boleto`
- `feat(subscription): expose payment_method`
- `refactor(billing): extend subscribe signature with method + card data`
- `feat(asaas-billing): support credit card and boleto subscribe`
- `feat(requests): validate payment_method + credit card fields`
- `feat(billing): wire controller to multi-method subscribe`
- `fix(billing): test infra needed for cartao/boleto tests`
- `test(asaas-billing): unit tests for credit card and boleto subscribe`
- `test(billing): feature tests for card and boleto subscribe flows`
- `test(webhooks): cover boleto viewed and dunning events`
- `feat(billing): multi-method payment UI (Pix + Cartão + Boleto)`

---

## [0.5.0] — 2026-07-01

### Commit principal
Integração Asaas — Pix Automático, webhooks, reconciliação e console de billing.

### Status do Projeto
**Fase:** MVP Operacional + Asaas Billing
**Branch:** `develop`
**Testes:** ~800 passando (~2.500 assertions)

---

### Funcionalidades Implementadas Nesta Versão

#### 1. Integração Asaas (Pix Automático)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Só existia billing manual; sem cobrança automática, sem recorrência. |
| **Solução** | `AsaasBillingProvider` com fluxo Pix Automático completo: criação de customer, autorização QR code, polling de status, webhooks, reconciliação. |
| **Backend** | `AsaasClient` (8 métodos HTTP), `AsaasBillingProvider` (16 métodos), DTOs (`AsaasCustomer`, `AsaasPayment`, `AsaasSubscription`, `AsaasPixAuthorization`). |
| **Webhooks** | 16 eventos tratados (`PAYMENT_RECEIVED/CONFIRMED/OVERDUE/DELETED`, `PIX_AUTOMATIC_RECURRING_AUTHORIZATION_*`, `PAYMENT_INSTRUCTION_*`). Idempotência via `asaas_webhook_events`. |
| **Reconciliação** | Comando `subscriptions:reconcile-asaas` com `ReconcileAsaasRowJob` — detecta drift de status e cosmetic drift. |

#### 2. Billing Settings (Console Super-Admin)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Credenciais Asaas só podiam vir de `.env`, sem override por ambiente. |
| **Solução** | Tabela `billing_settings` com colunas criptografadas, CRUD em `/admin/billing/settings`, validação de conexão. |
| **Backend** | `BillingSettingsRepository` (singleton, cache 60s), `BillingSettingsController`, `AsaasWebhookAuth` middleware. |

#### 3. BillingProvider Architecture
| Aspecto | Detalhe |
|---------|---------|
| **Interface** | `BillingProvider` com 16 métodos (subscribe, changePlan, cancel, resume, etc.) |
| **Resolução** | `BillingProviderResolver` — roteamento por org, cache 60s, fallback para `default_signup_provider`. |
| **Drivers** | `ManualBillingProvider` (completo), `AsaasBillingProvider` (completo), `StripeBillingProvider` (stub). |

#### 4. Security Hardening
| Aspecto | Detalhe |
|---------|---------|
| **Webhook auth** | Constant-time `hash_equals` via `AsaasWebhookAuth` middleware. |
| **Idempotência** | `asaas_event_id` único — rejeita duplicatas. |
| **Tenant guard** | Tentativa de acesso sem tenant válido → 403. |
| **Audit log** | Toda ação state-changing grava `audit_logs` com `reason` obrigatória. |

---

### Pendências conhecidas
- StripeBillingProvider: stub apenas (planejado Phase 4+)
- Real-time (Laravel Reverb) para updates ao vivo no modal de billing
- Relatórios em PDF

---

## [0.4.0] — 2026-06-16

### Commit principal
Sessão de desenvolvimento — `appointment-scheduling-enhancements`: appointment series, session badges, category-grouped picker, responsive cards.

### Status do Projeto
**Fase:** MVP Operacional em Produção
**Branch:** `refactor/exibir-pacotes-no-agendamento`
**Testes:** 784 passando / 14 falhando (2432 assertions) — ver "Pendências conhecidas" abaixo

---

### Funcionalidades Implementadas Nesta Versão

#### 1. Appointment Series (Pacotes com Múltiplas Sessões)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Recepcionista precisava criar 4+ agendamentos manualmente para um pacote; sem numeração de sessão, sem detecção de conflito entre sessões. |
| **Solução** | Toggle "Usar sessão de pacote" no formulário de novo agendamento; endpoint `POST /api/appointments` estendido com `package_purchase_id` + `auto_schedule: true`; criação atômica de N sessões em transação única; flag `has_conflict` por sessão. |
| **Backend** | `StoreAppointmentSeriesRequest`, branch em `AppointmentController::store`, método `storeSeries` privado, `loadHasConflict` Collection macro, accessor `getHasConflictAttribute`. |
| **Atomicidade** | `DB::transaction` envolve todo o loop; `PackageService::useSession` chamado 1× por série; falha no meio não persiste nenhuma sessão. |
| **Detecção de conflito** | `whereExists` com self-join em `(professional_id, appointment_date, starts_at)`, ignorando `cancelled` / `no_show`. Carregado em batch via macro `loadHasConflict` (1 query). |

#### 2. Session-Number Badge ("N/M")
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Recepcionista não sabia qual sessão do pacote estava visualizando na agenda. |
| **Solução** | Badge "2/4" ao lado do status badge, com cor teal. Computado on-the-fly via accessor `sessionNumber` + macro `loadSessionNumbers` (2 queries para N agendamentos). |
| **Reagendamento** | Badge renumera automaticamente após reschedule (sem write-amplification). |
| **Multi-tenant** | Accessor respeita `BelongsToOrganization` global scope; testes de isolamento entre orgs passam. |

#### 3. Conflict Badge (Vermelho)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Sessão auto-agendada podia cair em slot já ocupado; nada sinalizava visualmente. |
| **Solução** | Badge vermelha com `PhWarningCircle` aparece em `AppointmentCard` quando `has_conflict === true`. `aria-live="polite"` para acessibilidade. |

#### 4. Category-Grouped Service Picker
| Aspecto | Detalhe | 
|---------|---------|
| **Problema** | `<select>` plano com 50+ serviços era difícil de navegar. |
| **Solução** | Picker agrupado por categoria (`groupedSelect` component) usando `GET /api/service-categories/list/all` + `GET /api/services` filtrado client-side. |

#### 5. Responsive Appointment Cards
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Card cheio de 6 status actions não cabia em mobile (375px). |
| **Solução** | `AppointmentCard.vue` extraído com prop `isCompact: boolean`; chip variant (<768px) e full variant (≥768px); `xl:grid-cols-2` no day view para telas ≥1280px. |
| **Detecção de viewport** | `computed` em `Appointments.vue` observando `window.innerWidth`; `resize` listener adicionado/removido em `onMounted`/`onUnmounted`. |

#### 6. Service Package Purchase Filters
| Aspecto | Detalhe |
|---------|---------|
| **Endpoint** | `GET /api/service-package-purchases?customer_id=X&active=true` |
| **Filtros** | `customer_id` (exists), `active` (sessions_remaining > 0). Coexiste com filtros existentes. |
| **Reuso** | Habilita o toggle "Usar sessão de pacote" sem chamada extra de `GET /customers/{id}/packages`. |

---

### Arquivos Criados / Modificados

**Backend:**
- `app/Http/Controllers/Api/AppointmentController.php` — branch `auto_schedule: true` + `loadHasConflict` em `index`/`show`
- `app/Http/Controllers/Api/ServicePackagePurchaseController.php` — filtros `customer_id` + `active`
- `app/Http/Requests/StoreAppointmentSeriesRequest.php` (novo) — validação cross-field da série
- `app/Models/Appointment.php` — accessor `hasConflict`, `$appends` registra
- `app/Providers/AppServiceProvider.php` — macros `loadSessionNumbers` (existente) + `loadHasConflict` (novo)

**Frontend:**
- `resources/js/Components/Agenda/AppointmentCard.vue` (novo) — chip + full variants, session + conflict badges
- `resources/js/Pages/Appointments.vue` — category-grouped picker, package toggle, auto-schedule preview, 2-column day view
- `resources/js/Components/Select/GroupedSelect.vue` (helper existente, reusado)

**Testes:**
- `tests/Feature/Api/AppointmentSeriesTest.php` (novo) — 13 testes: criação atômica, accessor de session number, conflict flag, multi-tenant, N+1
- `tests/Feature/Api/AppointmentSessionNumberTest.php` (novo) — 17 testes: loadSessionNumbers, isolamento entre orgs
- `tests/Feature/Api/AppointmentHasConflictTest.php` (novo) — 15 testes: loadHasConflict, index/show incluem flag
- `tests/Feature/Api/ServicePackagePurchaseControllerTest.php` (estendido) — 14 testes: novos filtros `customer_id` + `active`

---

### API Endpoints

**Modificados:**
- `POST /api/appointments` — aceita `package_purchase_id` + `auto_schedule: true`; retorna `{ data: [...], conflicts: [...] }` nesse caso
- `GET /api/appointments` — resposta inclui `session_number`, `sessions_total`, `has_conflict` em cada item
- `GET /api/appointments/{id}` — mesmo
- `GET /api/service-package-purchases` — aceita `?customer_id=...&active=true`

---

### Decisões Técnicas da Versão 0.4.0

1. **Estender `POST /api/appointments` em vez de criar endpoint novo** (ADR-004)
   Reaproveita validação existente, autorização, commission-snapshot. Branch condicional via `Form Request` dedicada para a série.

2. **Session-number como accessor, não coluna** (ADR-005)
   Sem migration; sem write-amplification; renumera após reschedule automaticamente. `loadSessionNumbers` macro evita N+1 (2 queries).

3. **Conflict = mesmo profissional + mesma data + mesmo horário** (ADR-006)
   Não flagra colisão de cliente (raro e produz falso positivo) nem working-hours (código não tem). Recepção reschedule manualmente.

4. **`PackageService::useSession` chamado 1× por série, não por sessão**
   Match com semântica existente "1 crédito para reservar a série". Demais sessões são agendadas, mas só consumidas no `FinalizeAndChargeModal`.

5. **`has_conflict` no `$appends`**
   Permite `appointment.has_conflict` no JSON; setter explícito em `storeSeries` para marcar conflitos; macro em `loadHasConflict` para batch.

---

### Pendências conhecidas

- **14 testes falhando em `composer run test` (não regressões)**: `CashRegisterStatusTest` (4), `CashRegisterApiTest` (6), `DailyServiceEntryPackageSuggestionTest` (1), `DashboardApiTest` (2), `ReportsTest` (1). Todos dependem de `CashRegisterStatus::current()` que compara `open_date` com `today()` ao invés de `currentBusinessDay()`. **Origem:** work-in-progress arquivado (`fix-status-caixa`); **Escopo:** não relacionado a agendamentos. **Recomendação:** criar PRD dedicada (ex: `cash-register-stale-tests`).

- **Smoke test visual (375/768/1024/1280px)** pendente de execução manual por humano. AI agent não tem acesso a browser headless. Cobertura substituta: `npm run check:imports` (passa) + `npm run build` (passa) + testes automatizados do `AppointmentCard` props.

---

## [0.3.0] — 2025-04-30

### Commit principal
Sessão de desenvolvimento — implementação de multi-tenancy por organização (organization_id).

### Status do Projeto
**Fase:** MVP Operacional em Produção
**Branch:** `develop` (trabalho atual)  
**Testes:** 97 passando (231 assertions)

---

### Funcionalidades Implementadas Nesta Versão

#### 1. Multi-tenancy por Organização (v0.3.0)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Sistema usava `user_id` para isolar dados, impossibilitando múltiplos usuários no mesmo salão |
| **Solução** | Todas as tabelas de negócio migradas para `organization_id` com Global Scope automático |
| **Backend** | `Organization` model, `organization_user` pivot com `role`, `TenantManager`, `TenantMiddleware`, 2 TenantFinders |
| **Trait** | `BelongsToOrganization` aplica Global Scope + auto-preenche `organization_id` no evento `creating` |
| **Policies** | Todas as policies verificam `$user->belongsToOrganization($model->organization_id)` |
| **Testes** | `TestCase::setUp()` cria org padrão e seta tenant; `UserFactory` auto-anexa usuário à org atual |

#### 2. Infraestrutura de Tenant
| Componente | Função |
|------------|--------|
| `TenantManager` | Singleton para armazenar tenant atual da requisição |
| `SubdomainTenantFinder` | Extrai tenant do subdomain (`salao.neezor.com.br`) |
| `UserCurrentOrganizationFinder` | Fallback: usa `users.current_organization_id` |
| `TenantMiddleware` | Aplica tenant na requisição (tenta subdomain → fallback usuário) |
| `config/multitenancy.php` | Lista de subdomínios reservados (`www`, `admin`, `api`, etc.) |

#### 3. Ajustes no Banco de Dados
- **8 tabelas de negócio** alteradas: `customers`, `services`, `professionals`, `appointments`, `cash_registers`, `daily_service_entries`, `cash_transactions`, `monthly_expenses`
- **Coluna removida:** `user_id` (tenant isolation antiga)
- **Coluna adicionada:** `organization_id` (NOT NULL, foreign key → `organizations`)
- **Colunas de ação preservadas:** `opened_by`, `closed_by`, `created_by` (user_id que registrou a ação, não tenant)

---

### Arquivos Criados

**Backend (10 arquivos):**
- `database/migrations/2026_04_24_023815_create_organizations_table.php`
- `database/migrations/2026_04_24_023815a_create_organization_user_table.php`
- `database/migrations/2026_04_24_023815b_add_current_organization_to_users_table.php`
- `app/Models/Organization.php`
- `app/Models/OrganizationUser.php`
- `app/Services/TenantManager.php`
- `app/Multitenancy/SubdomainTenantFinder.php`
- `app/Multitenancy/UserCurrentOrganizationFinder.php`
- `app/Multitenancy/TenantFinder.php`
- `app/Http/Middleware/TenantMiddleware.php`
- `app/Models/Concerns/BelongsToOrganization.php`
- `app/Policies/OrganizationPolicy.php`
- `config/multitenancy.php`
- `database/factories/OrganizationFactory.php`

### Arquivos Modificados

**Backend:**
- `app/Models/User.php` — adicionados `organizations()`, `currentOrganization()`, `belongsToOrganization()`, `isAdmin()`, `getCurrentOrganization()`
- `app/Models/Customer.php` — usa `BelongsToOrganization`
- `app/Models/Service.php` — usa `BelongsToOrganization`
- `app/Models/Professional.php` — usa `BelongsToOrganization`
- `app/Models/Appointment.php` — usa `BelongsToOrganization`
- `app/Models/CashRegister.php` — usa `BelongsToOrganization`
- `app/Models/DailyServiceEntry.php` — usa `BelongsToOrganization`
- `app/Models/CashTransaction.php` — usa `BelongsToOrganization`
- `app/Models/MonthlyExpense.php` — usa `BelongsToOrganization`
- `app/Policies/CustomerPolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/ServicePolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/ProfessionalPolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/AppointmentPolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/CashRegisterPolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/DailyServiceEntryPolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/CashTransactionPolicy.php` — verifica `belongsToOrganization()`
- `app/Policies/MonthlyExpensePolicy.php` — verifica `belongsToOrganization()`
- `app/Providers/AppServiceProvider.php` — registra `OrganizationPolicy`
- `app/Http/Controllers/Api/*Controller.php` — removidos filtros manuais por `user_id`
- `routes/api.php` — rotas envolvidas por `TenantMiddleware`
- `database/seeders/ProductionSeeder.php` — cria org padrão e vincula admin com role `admin`
- `tests/TestCase.php` — cria organização padrão e seta tenant no `setUp()`
- `database/factories/UserFactory.php` — auto-anexa usuário à org atual via `configure()`
- `database/factories/*Factory.php` — removido `organization_id` explícito (rely on auto-fill)

**Testes:**
- `tests/Feature/Api/CustomerApiTest.php` — atualizado para `organization_id`
- `tests/Feature/Api/ServiceApiTest.php` — atualizado para `organization_id`
- `tests/Feature/Api/CashRegisterApiTest.php` — atualizado para `organization_id`
- `tests/Feature/Api/DailyEntryApiTest.php` — atualizado para `organization_id`
- `tests/Feature/Api/AppointmentApiTest.php` — atualizado para `organization_id`
- `tests/Feature/Api/CashTransactionTest.php` — atualizado para `organization_id`
- `tests/Feature/Api/MonthlyExpenseTest.php` — atualizado para `organization_id`

---

### API Endpoints (Sem alterações de rota)

Nenhum endpoint novo ou removido. Todos os endpoints existentes agora automaticamente filtram por `organization_id` via Global Scope.

---

### Testes

| Suite | Testes | Status |
|-------|--------|--------|
| CashTransactionTest | 14 | ✅ Passando |
| MonthlyExpenseTest | 12 | ✅ Passando |
| CustomerApiTest | 10 | ✅ Passando |
| ServiceApiTest | 9 | ✅ Passando |
| CashRegisterApiTest | 9 | ✅ Passando |
| DailyEntryApiTest | 12 | ✅ Passando |
| AppointmentApiTest | 8 | ✅ Passando |
| Suites Jetstream | 23 | ✅ Passando |
| **Total** | **97** | **✅ 231 assertions** |

---

### Decisões Técnicas da Versão 0.3.0

1. **Single DB + `organization_id`**  
   Hostinger não permite criação programática de bancos de dados. Optou-se por isolamento lógico com `organization_id` em vez de multi-database.

2. **Global Scope em trait (`BelongsToOrganization`)**  
   Em vez de manualmente adicionar `where('organization_id', ...)` em cada controller, o Global Scope aplica o filtro automaticamente em todas as queries. O evento `creating` auto-preenche o campo, eliminando repetição.

3. **Fresh migration ao invés de migration aditiva**  
   Como a produção ainda tem poucos dados e permite re-seed, alterou-se as migrations existentes para trocar `user_id` por `organization_id` diretamente. Isso evita migrations complexas de migração de dados.

4. **Política de acesso retorna 404 para outros tenants**  
   Com o Global Scope, registros de outras organizações são invisíveis. Tentar acessar um registro de outro tenant retorna 404 (não 403), o que é mais seguro pois não revela a existência do registro.

5. **`opened_by`/`closed_by`/`created_by` preservados como `user_id`**  
   Esses campos indicam QUEM realizou a ação, não qual tenant o registro pertence. Foram mantidos para auditoria.

6. **Testes com TenantManager setado no setUp**  
   `TestCase::setUp()` cria uma organização e seta como tenant atual. `UserFactory::configure()` auto-anexa usuários criados a essa organização. Isso permite que os testes continuem simples (`User::factory()->create()`) enquanto respeitam o isolamento por tenant.

---

## [0.2.0] — 2025-04-29

### Commit principal
Sessão de desenvolvimento — implementação das funcionalidades de alta prioridade pós-deploy MVP.

### Status do Projeto
**Fase:** MVP Operacional em Produção
**Branch:** `develop` (trabalho atual)
**Testes:** 97 passando (231 assertions)

---

### Funcionalidades Implementadas Nesta Versão

#### 1. CashTransactions (Transações de Caixa)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Caixa só registrava recebimentos de atendimentos. Não havia como registrar saídas, sangrias ou suprimentos |
| **Solução** | Sistema completo de transações de caixa com 4 tipos |
| **Backend** | Model, Migration, Controller, Policy, 2 Form Requests, 14 testes |
| **Frontend** | Submenu no sidebar (desktop), botões mobile, página de listagem por tipo |
| **Regra de negócio** | `expected_amount` do caixa é atualizado automaticamente: income/supply (+), expense/withdrawal (-) |
| **Validação** | Transações só com caixa aberto |

#### 2. MonthlyExpenses (Despesas Mensais)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Relatórios não consideravam despesas; lucro estava inflado |
| **Solução** | Cadastro de despesas com 12 categorias + cálculo real do lucro |
| **Backend** | Model, Migration, Controller, Policy, 2 Form Requests, 12 testes |
| **Frontend** | Aba "Despesas" dentro da página Relatórios com CRUD completo |
| **Regra de negócio** | `Lucro = Faturamento - Comissões - Despesas` |
| **Categorias** | Água, Luz, Aluguel, Internet, Produtos, Materiais, Salário, Pró-labore, Marketing, Manutenção, Impostos, Outros |

#### 3. ReportsController (Relatórios com Date Range)
| Aspecto | Detalhe |
|---------|---------|
| **Problema** | Dashboard fixo em "mês atual", não permitia análise por período |
| **Solução** | Endpoint `/api/reports` com filtros `start_date` e `end_date` |
| **Dados retornados** | KPIs (revenue, commission, expenses, profit), rankings, gráfico de tendência, breakdown de despesas |
| **Frontend** | Date picker funcional na página Reports + abas Resumo/Despesas |

#### 4. Ajustes no Caixa
| Aspecto | Detalhe |
|---------|---------|
| **Relação** | `CashRegister` agora carrega `cashTransactions` no endpoint show |
| **Resumo** | Página do caixa mostra total por tipo de transação |
| **Mobile** | 4 botões de ação rápida: +Entrada, +Saída, +Sangria, +Suprimento |

---

### Arquivos Criados

**Backend (17 arquivos):**
- `database/migrations/2026_04_29_203909_create_cash_transactions_table.php`
- `database/migrations/2026_04_29_204000_create_monthly_expenses_table.php`
- `app/Models/CashTransaction.php`
- `app/Models/MonthlyExpense.php`
- `app/Http/Controllers/Api/CashTransactionController.php`
- `app/Http/Controllers/Api/MonthlyExpenseController.php`
- `app/Http/Controllers/Api/ReportsController.php`
- `app/Policies/CashTransactionPolicy.php`
- `app/Policies/MonthlyExpensePolicy.php`
- `app/Http/Requests/StoreCashTransactionRequest.php`
- `app/Http/Requests/UpdateCashTransactionRequest.php`
- `app/Http/Requests/StoreMonthlyExpenseRequest.php`
- `app/Http/Requests/UpdateMonthlyExpenseRequest.php`
- `database/factories/CashTransactionFactory.php`
- `database/factories/MonthlyExpenseFactory.php`
- `tests/Feature/Api/CashTransactionTest.php` (14 testes)
- `tests/Feature/Api/MonthlyExpenseTest.php` (12 testes)

**Frontend (1 arquivo novo, 3 modificados):**
- `resources/js/Pages/CashTransactions.vue` (novo)
- `resources/js/Layouts/AppLayout.vue` (submenu caixa)
- `resources/js/Pages/CashRegister.vue` (botões mobile + transactions)
- `resources/js/Pages/Reports.vue` (abas + despesas + date range)

**Documentação:**
- `resources/markdown/support.md` (atualizado com transações e despesas)

---

### Arquivos Modificados

- `app/Providers/AppServiceProvider.php` — registro das novas policies
- `app/Models/CashRegister.php` — relação `cashTransactions()`
- `app/Http/Controllers/Api/CashRegisterController.php` — show carrega transactions
- `routes/api.php` — 6 novas rotas
- `routes/web.php` — rota `/caixa/transacoes/{type}`

---

### API Endpoints (Novos)

```
GET    /api/cash-transactions           # Listar transações (filtros: type, cash_register_id)
POST   /api/cash-transactions           # Criar transação
GET    /api/cash-transactions/{id}      # Mostrar transação
PUT    /api/cash-transactions/{id}      # Atualizar transação
DELETE /api/cash-transactions/{id}      # Excluir transação

GET    /api/monthly-expenses            # Listar despesas (filtros: start_date, end_date, category)
POST   /api/monthly-expenses            # Criar despesa
GET    /api/monthly-expenses/{id}       # Mostrar despesa
PUT    /api/monthly-expenses/{id}       # Atualizar despesa
DELETE /api/monthly-expenses/{id}       # Excluir despesa
GET    /api/monthly-expenses/categories/list  # Listar categorias únicas
GET    /api/monthly-expenses/summary/totals   # Resumo por categoria

GET    /api/reports                     # Relatório completo (filtros: start_date, end_date)
```

---

### Testes

| Suite | Testes | Status |
|-------|--------|--------|
| CashTransactionTest | 14 | ✅ Passando |
| MonthlyExpenseTest | 12 | ✅ Passando |
| Suites existentes | 71 | ✅ Passando |
| **Total** | **97** | **✅ 231 assertions** |

---

### Decisões Técnicas da Versão 0.2.0

1. **CashTransactions vinculadas ao CashRegister**  
   Em vez de criar transações genéricas, optou-se por vincular ao `cash_register_id` para manter o histórico por dia de caixa e facilitar auditoria futura.

2. **MonthlyExpenses separado de CashTransactions**  
   Despesas operacionais (aluguel, luz) não são transações de caixa — são custos fixos/recorrentes. Manter separado permite análise financeira mais rica (despesa vs. fluxo de caixa).

3. **Aba de despesas dentro de Reports**  
   Em vez de nova página no menu, despesas ficam na aba "Despesas" da tela de Relatórios. Isso reduz complexidade de navegação e contextualiza despesas com os números financeiros.

4. **Submenu no sidebar para desktop, botões na página para mobile**  
   Desktop ganha navegação rápida via submenu. Mobile mantém UX simples com botões de ação na página do caixa.

5. **ReportsController em vez de modificar DashboardController**  
   Criado novo controller para não quebrar compatibilidade com o dashboard existente. O dashboard continua mostrando o mês atual; reports permite períodos customizados.

---

## [0.1.0] — 2025-04-25

### Commit principal
`ad1d1959` — feat: first commit  
`d5c422e1` — chore: remove workflows from codebase

### Resumo
Primeira versão funcional do sistema Neezor com base no Laravel 13 + Vue 3, migrada do template padrão `laravel/laravel` para a estrutura de negócio do salão de beleza.

### Infraestrutura & Configuração

| Alteração | Descrição |
|-----------|-----------|
| Laravel Jetstream (Livewire/Inertia) | Adicionado para autenticação, organizações (multi-tenancy) e gerenciamento de tokens de API. |
| Laravel Fortify | Provider de autenticação backend com suporte a 2FA, recuperação de senha e verificação de e-mail. |
| Sanctum | Instalado para autenticação de SPA e tokens de API. |
| Tailwind CSS + PostCSS | Configurado com paleta de cores customizada conforme design system (primary `#01696F`, accent `#D19900`, etc.). |
| Vite | Build tool mantido; aliases `@` e `ziggy` configurados. |

### Banco de Dados

| Tabela | Objetivo |
|--------|----------|
| `organizations` | Tenant raiz; cada salão é uma organização. |
| `users` | Usuários do sistema com `current_organization_id` e campos de 2FA. |
| `organization_user` | Relação N:N entre usuários e organizações com papel (`role`). |
| `professionals` | Profissionais do salão com percentual padrão de comissão. |
| `customers` | Clientes com telefone único por organização. |
| `services` | Catálogo de serviços com preço e percentuais de divisão (profissional/salão). |
| `appointments` | Agendamentos com status (`scheduled`, `confirmed`, `in_progress`, `completed`, `cancelled`, `no_show`). |
| `cash_registers` | Caixa diário com abertura, fechamento e cálculo de diferença. |
| `daily_service_entries` | Lançamentos rápidos de atendimentos do dia (encaixes e walk-ins). |

**Nota:** as tabelas `cash_transactions` e `monthly_expenses` foram adicionadas na versão 0.2.0.

### Backend — API & Regras

| Controller | Responsabilidade |
|------------|------------------|
| `Api\DashboardController` | Consolidado de indicadores: faturamento do dia, faturamento do mês, comissões, lucro mensal e caixa aberto. |
| `Api\CustomerController` | CRUD de clientes com paginação e busca por nome/telefone. |
| `Api\ServiceController` | CRUD de serviços com validação customizada (soma dos percentuais deve ser 100%). |
| `Api\ProfessionalController` | CRUD de profissionais. |
| `Api\AppointmentController` | CRUD de agendamentos com cálculo automático de comissão por atendimento. |
| `Api\DailyServiceEntryController` | Lançamentos diários com vínculo opcional a caixa e agendamento. |
| `Api\CashRegisterController` | Abertura, fechamento e transações de caixa. |

**Nota:** os controllers `CashTransactionController`, `MonthlyExpenseController` e `ReportsController` foram adicionados na versão 0.2.0.

### Frontend — Vue 3 + Inertia

| Página/Componente | Função |
|-------------------|--------|
| `Dashboard.vue` | Cards de KPI (atendimentos do dia, caixa, faturamento, comissões, lucro estimado). |
| `Appointments.vue` | Calendário interativo com CRUD de agendamentos. |
| `Customers.vue` | Listagem e cadastro rápido de clientes. |
| `Services.vue` | Catálogo de serviços com cálculo de percentuais. |
| `Professionals.vue` | Gestão de profissionais e comissões padrão. |
| `DailyEntries.vue` | Lançamentos rápidos de atendimentos do dia. |
| `CashRegister.vue` | Controle de caixa (abertura, fechamento, transações). |
| `Reports.vue` | Relatórios financeiros por período com gráficos. |

**Nota:** a página `CashTransactions.vue` foi adicionada na versão 0.2.0.

### Testes (versão 0.1.0)

| Suite | Cobertura |
|-------|-----------|
| `tests/Feature/AuthenticationTest.php` | Login, registro, logout, 2FA. |
| `tests/Feature/EmailVerificationTest.php` | Verificação de e-mail. |
| `tests/Feature/PasswordResetTest.php` | Recuperação de senha. |
| `tests/Feature/ProfileInformationTest.php` | Atualização de perfil. |
| `tests/Feature/ApiTokenPermissionsTest.php` | Permissões de tokens Sanctum. |
| `tests/Feature/BrowserSessionsTest.php` | Encerramento de sessões ativas. |

### Decisões Técnicas da Versão 0.1.0

1. **Multi-tenancy por Scoped Queries**  
   Optou-se por Global Scope manual (`TenantScope`) + trait `BelongsToTenant` em vez de packages de terceiros.

2. **Daily Service Entries separado de Appointments**  
   Criou-se a tabela `daily_service_entries` além de `appointments` para atender o fluxo operacional real do balcão.

3. **Cálculo de comissão duplicado no banco**  
   Os campos `professional_amount` e `salon_amount` são persistidos (não calculados on-the-fly) para garantir auditoria histórica.

---

## Próximos Passos Planejados

### Curto prazo (alta prioridade)
- [x] CashTransactions (entradas, saídas, sangrias, suprimentos)
- [x] MonthlyExpenses (despesas operacionais)
- [x] Reports com date range e cálculo real de lucro
- [x] Multi-tenancy por organização (v0.3.0)
- [x] Appointment scheduling enhancements: series, session badges, conflict flags, responsive cards (v0.4.0)
- [ ] Resolver 14 testes falhando de `CashRegisterStatus` (ver "Pendências conhecidas" em v0.4.0)
- [ ] Deploy das migrations v0.3.0 em produção
- [ ] Testes manuais pós-deploy no ambiente de produção

### Médio prazo
- [ ] Configurar CI/CD real com GitHub Actions
- [ ] Implementar broadcasting real-time (Laravel Reverb) para agenda e caixa
- [ ] Adicionar envio de e-mails transacionais (Resend + Vue Email)
- [ ] Relatório detalhado por profissional (PDF)
- [ ] Gráfico de despesas por categoria

### Longo prazo
- [ ] Programa de fidelidade e cashback
- [ ] Controle de estoque de produtos
- [ ] Emissão fiscal (NFS-e)
- [ ] App mobile nativo

---

## Convenções do Projeto

### Nomenclatura de arquivos
- Controllers: `PascalCase` + `Controller` suffix (`CustomerController.php`)
- Models: `PascalCase` singular (`Customer.php`)
- Migrations: `YYYY_MM_DD_HHMMSS_create_table_name_table.php`
- Vue pages: `PascalCase.vue` (`Customers.vue`)
- Tests: `PascalCaseTest.php` (`CustomerApiTest.php`)

### Padrões de código
- **Backend:** PHP 8.3+, typed properties, return types, Laravel Pint
- **Frontend:** Vue 3 Composition API, TypeScript, Tailwind CSS
- **Testes:** PHPUnit, RefreshDatabase, factories, SQLite in-memory
- **API:** RESTful, JSON, HTTP status codes padrão

### Estrutura de branches
- `main` — produção
- `develop` — desenvolvimento ativo
- `feature/*` — funcionalidades isoladas

---

*Documento atualizado em 16/06/2026.*
