# Asaas Integration Hardening — Tasks

**Spec**: `.specs/features/asaas-integration-hardening/spec.md`
**Design**: skipped — nenhuma decisão de arquitetura nova; cada task reutiliza padrões já existentes
no código (audit log de drift, reconcile job, testes de sandbox gated, testes de rate-limit).
**Status**: Done. All 8 requirements Verified (see spec.md traceability). T1/T2/T3 investigations
led to a scope change on T4/T5 vs. the original plan (see below) — both landed, along with
T6/T7/T8/T9/T9b, across 7 commits on `develop`.

**Deviation from plan:** T1 (research the SDK URL) found the SDK itself doesn't exist, which
changed T4 from "fix a URL" to "delete the fake SDK, submit card data via backend pass-through"
(user decision, 2026-07-20). T2 (investigate resume() for expired card) found resume() for Cartão
never sent card data at all — T5 became "fail fast with a clear exception" rather than "handle
token refresh," since there was no token flow to begin with. See STATE.md B-001 and L-001 for the
full account.

**Gate check command**: `php artisan test` (full suite). Não há `TESTING.md` formal em
`.specs/codebase/`; convenção observada no repo (`AGENTS.md`, `composer.json`) é PHPUnit via
`php artisan test`, com `--filter=` para escopo e `--group=asaas-sandbox` para os testes gated de
sandbox.

---

## Execution Plan

### Phase 1: Investigação (paralelo, sem código)

Tasks de pesquisa que informam decisões de código nas fases seguintes. Nenhuma depende de código
existente além de leitura.

```
T1 [P] ── (informa T4)
T2 [P] ── (informa T5)
T3 [P] ── (informa STATE.md, sem task de código dependente)
```

### Phase 2: Correções de código (paralelo entre si, sequenciais internamente onde indicado)

```
T1 ──→ T4
T2 ──→ T5
T6 (independente)
T7 (independente)
T8 (independente)
```

### Phase 3: Documentação / fechamento

```
T4, T5, T6, T7, T8, T3 completos ──→ T9
```

---

## Task Breakdown

### T1: Pesquisar URL e requisitos do Asaas JS SDK [P]

**What**: Confirmar contra a documentação oficial da Asaas (ou, na ausência de acesso, contra o
código-fonte do SDK se publicamente inspecionável) se `https://cdn.asaas.com/asaas.js` é a URL de
produção correta, e se o SDK exige uma chave pública (`ASAAS_JS_PUBLIC_KEY` ou nome equivalente)
para inicializar a tokenização de cartão.
**Where**: Nenhum arquivo modificado — output é um achado documentado (nesta task, no chat, ou em
`.specs/project/STATE.md`).
**Depends on**: None
**Reuses**: Cadeia de verificação de conhecimento do skill (Step 3 Context7 MCP → Step 4 web search)
**Requirement**: ASAAS-HARD-02, ASAAS-HARD-03

**Tools**:
- MCP: Context7 (se disponível) para docs da Asaas; senão WebSearch/WebFetch
- Skill: NONE

**Done when**:
- [ ] URL de produção do SDK confirmada ou corrigida (com link/fonte da doc oficial)
- [ ] Confirmado se chave pública é exigida; se sim, qual env var/nome de config usar
- [ ] Achado registrado para uso em T4

**Tests**: none (pesquisa)
**Gate**: N/A

---

### T2: Investigar fluxo `resume()` para cartão com token expirado [P]

**What**: Rastrear o fluxo completo de reativação de assinatura por cartão — do endpoint/controller
de resume, passando pelo front (se existe coleta de novo cartão antes do resume), até
`AsaasBillingProvider::resume()` → `recreateSubscriptionOnAsaas()` (linhas ~963-993 de
`app/Services/Billing/AsaasBillingProvider.php`) — e documentar exatamente o que acontece hoje
quando o cartão salvo está expirado: sucesso indevido, 422, ou falha silenciosa.
**Where**: Leitura de `app/Services/Billing/AsaasBillingProvider.php`, controller de billing
correspondente (`app/Http/Controllers/Api/` — localizar via rota de resume), e componente Vue do
fluxo de reativação em `resources/js/Pages/`.
**Depends on**: None
**Reuses**: N/A (investigação)
**Requirement**: ASAAS-HARD-05

**Tools**:
- MCP: NONE
- Skill: NONE (usar Explore/grep diretamente)

**Done when**:
- [ ] Comportamento atual documentado com precisão (qual exceção/resposta o usuário recebe hoje)
- [ ] Classificado como: (a) já correto, sem ação necessária, ou (b) bug real a corrigir em T5
- [ ] Se (b): esboço da correção necessária (ex.: exigir novo token antes de chamar
      `recreateSubscriptionOnAsaas` para `PaymentMethod::Cartao`)

**Tests**: none (investigação)
**Gate**: N/A

---

### T3: Confirmar mecanismo de autenticação de webhook recomendado pela Asaas [P]

**What**: Verificar na documentação atual da Asaas se token estático em header
(`asaas-access-token`, comparado via `hash_equals` em `app/Http/Middleware/AsaasWebhookAuth.php`)
continua sendo o mecanismo recomendado, ou se a Asaas passou a recomendar assinatura HMAC do payload.
**Where**: Nenhum arquivo de código — output vai para `.specs/project/STATE.md` (nova entrada em
Decisions/Blockers) via [state-management.md](../../.claude/skills/tlc-spec-driven/references/state-management.md) do skill.
**Depends on**: None
**Reuses**: `.specs/project/STATE.md` (criar se não existir)
**Requirement**: ASAAS-HARD-08

**Tools**:
- MCP: Context7 (se disponível) ou WebSearch
- Skill: NONE

**Done when**:
- [ ] Mecanismo atual confirmado como válido, OU gap documentado com decisão de quando revisitar
- [ ] Entrada adicionada a `.specs/project/STATE.md` (criar o arquivo seguindo o template do skill
      se ainda não existir)

**Tests**: none (pesquisa)
**Gate**: N/A

---

### T4: Confirmar/corrigir URL do SDK e remover TODO

**What**: Aplicar o achado de T1: atualizar `SDK_URL` em `resources/js/composables/useAsaasSdk.ts`
se necessário, remover o comentário `TODO` (linha ~5), e — se T1 confirmar que uma chave pública é
exigida — adicionar `ASAAS_JS_PUBLIC_KEY` a `.env.example`, `config/billing.php`, e conectar ao
composable/fluxo de tokenização (provavelmente exposto ao front via Inertia shared props, seguindo
o padrão já usado para outras configs de billing).
**Where**: `resources/js/composables/useAsaasSdk.ts`, `.env.example`, `config/billing.php` (+
arquivo de shared props Inertia, se aplicável)
**Depends on**: T1
**Reuses**: Padrão existente de outras envs `ASAAS_*` em `config/billing.php` e `.env.example`

**Requirement**: ASAAS-HARD-02, ASAAS-HARD-03

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Nenhum `TODO` restante relacionado à URL do SDK
- [ ] Se chave pública exigida: env var documentada, config exposta, composable atualizado
- [ ] Smoke manual: carregar a tela de ativação de cartão em sandbox, confirmar SDK carrega sem
      erro de console
- [ ] Gate check passa: `php artisan test`

**Tests**: none (mudança de config/frontend; sem lógica testável isoladamente — cobertura é o
smoke manual + os testes de cartão já existentes em `AsaasBillingProviderSubscribeCardTest.php`
continuando verdes)
**Gate**: full (`php artisan test`)

**Commit**: `fix(billing): confirm Asaas JS SDK URL and public key wiring`

---

### T5: Corrigir `resume()` para cartão expirado (condicional a T2)

**What**: Se T2 classificar o comportamento atual como bug (b), implementar a correção esboçada:
garantir que `resume()` para `PaymentMethod::Cartao` exija/receba um novo token de cartão antes de
chamar `recreateSubscriptionOnAsaas`, e que uma rejeição da Asaas (cartão inválido) resulte em erro
acionável (422 com `errors[]`, seguindo o padrão de `AsaasValidationException`) em vez de 500
genérico. Se T2 classificar como (a) já correto, esta task apenas adiciona o teste de regressão
que comprova isso (nenhuma mudança de código).
**Where**: `app/Services/Billing/AsaasBillingProvider.php` (`resume()`,
`recreateSubscriptionOnAsaas()`), controller/request correspondente se a assinatura do endpoint
precisar aceitar dados de cartão no resume.
**Depends on**: T2
**Reuses**: Padrão de tratamento de erro já usado em `subscribe()` para `Cartao`
(`AsaasBillingProviderSubscribeCardTest.php` como referência de shape de teste)

**Requirement**: ASAAS-HARD-05

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Comportamento correto implementado (ou confirmado já correto) para resume com cartão expirado
- [ ] Teste cobrindo o cenário (mock de rejeição da Asaas por cartão inválido durante resume)
- [ ] Gate check passa: `php artisan test`
- [ ] Contagem de testes aumenta em pelo menos 1 (sem exclusão silenciosa de testes existentes)

**Tests**: unit (mock `AsaasClient`) + feature se o endpoint mudar de contrato
**Gate**: full (`php artisan test`)

**Commit**: `fix(billing): handle expired card on subscription resume` (ou
`test(billing): verify resume behavior for expired card` se nenhuma mudança de código for necessária)

---

### T6: Impedir drift silencioso de preço em `changePlan()`

**What**: Quando `updateSubscriptionValue` falha dentro de `changePlan()`
(`app/Services/Billing/AsaasBillingProvider.php`, bloco `catch (Throwable $e)` por volta da linha
115), gravar um registro em `audit_logs` com ação `subscription.asaas_price_drift` (mesmo padrão de
`subscription.asaas_cancel_drift` já usado em `cancelOnAsaas()`), incluindo `organization_id`,
`subscription_id`, `plan_id` antigo/novo, e a mensagem da exceção.
**Where**: `app/Services/Billing/AsaasBillingProvider.php`
**Depends on**: None
**Reuses**: Padrão de audit log de `cancelOnAsaas()` (mesmo arquivo) para `asaas_cancel_drift`

**Requirement**: ASAAS-HARD-04

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Audit log `subscription.asaas_price_drift` gravado quando `updateSubscriptionValue` falha
- [ ] Teste unit mockando falha de `updateSubscriptionValue` e verificando a linha de audit log
- [ ] Gate check passa: `php artisan test`
- [ ] Contagem de testes aumenta em pelo menos 1

**Tests**: unit
**Gate**: quick (`php artisan test --filter=AsaasBillingProvider`)

**Commit**: `feat(billing): audit log on changePlan remote value drift`

---

### T7: Reconciliação de preço no `ReconcileAsaasRowJob`

**What**: Estender `app/Jobs/ReconcileAsaasRowJob.php` para comparar `price_cents`/`value` local vs
o valor retornado pela Asaas (`AsaasSubscription`), além da comparação de status já existente.
Corrigir o valor local para o remoto quando divergente (Asaas é fonte de verdade para cobrança), e
gravar `audit_logs` (`subscription.asaas_price_reconciled`) quando uma correção acontecer.
**Where**: `app/Jobs/ReconcileAsaasRowJob.php`
**Depends on**: T6 (reutiliza a convenção de nome de ação de audit log estabelecida em T6)
**Reuses**: Estrutura de comparação status local vs remoto já implementada no mesmo arquivo
(linhas ~228-411)

**Requirement**: ASAAS-HARD-04

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Job compara e corrige divergência de preço, não só status
- [ ] Correção gravada em `audit_logs`
- [ ] Teste feature em `tests/Feature/Jobs/ReconcileAsaasRowJobTest.php` cobrindo o novo caso
- [ ] Gate check passa: `php artisan test --filter=ReconcileAsaasRowJobTest`
- [ ] Contagem de testes aumenta em pelo menos 1

**Tests**: integration (job + DB real via `RefreshDatabase`, já é o padrão do arquivo de teste)
**Gate**: full (`php artisan test`)

**Commit**: `feat(billing): reconcile subscription price drift, not just status`

---

### T8: Testes de sandbox para fluxos de escrita [P]

**What**: Adicionar métodos de teste a `tests/Integration/AsaasSandboxTest.php` cobrindo
`createCustomer`, `createSubscription` (um teste por `PaymentMethod`: Pix, Cartão com token de
teste da Asaas, Boleto), com cleanup garantido via `cancelSubscription`/exclusão do customer de
teste em bloco `finally` (ou `tearDown`), mantendo o padrão `#[Group('asaas-sandbox')]` e o
auto-skip existente quando credenciais não configuradas.
**Where**: `tests/Integration/AsaasSandboxTest.php`
**Depends on**: None
**Reuses**: Estrutura/`setUp()`/`shouldRun()` já existentes no mesmo arquivo; cartão de teste
documentado pela Asaas para sandbox (confirmar número em docs oficiais, não inventar)

**Requirement**: ASAAS-HARD-01

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Testes de escrita adicionados, cada um limpando seu próprio recurso mesmo em falha de asserção
- [ ] Rodar `php artisan test --group=asaas-sandbox` duas vezes seguidas não deixa resíduo
      (validado manualmente contra o dashboard/API do sandbox)
- [ ] Testes continuam pulando automaticamente sem credenciais configuradas
- [ ] Gate check passa: `php artisan test --group=asaas-sandbox` (localmente, com credenciais)

**Tests**: integration (sandbox real, gated)
**Gate**: full, gated (`php artisan test --group=asaas-sandbox`)

**Commit**: `test(asaas): cover write-path operations against sandbox (gated, self-cleaning)`

---

### T9: Teste de rate-limit do webhook [P]

**What**: Adicionar um teste de feature que dispara mais de 600 requisições para
`POST /webhooks/asaas` na mesma janela e confirma que a requisição excedente retorna 429,
comprovando que o middleware `throttle:600,1` (`routes/webhooks.php`) está ativo.
**Where**: `tests/Feature/Webhooks/AsaasWebhookControllerTest.php` (ou novo arquivo
`AsaasWebhookRateLimitTest.php` se o arquivo existente já estiver muito grande — tem 2502 linhas)
**Depends on**: None
**Reuses**: Setup de request já usado nos outros testes de webhook do mesmo arquivo/pasta

**Requirement**: ASAAS-HARD-07

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Teste comprova 429 após exceder o limite configurado
- [ ] Teste roda em tempo aceitável (não precisa literalmente de 601 requests seriais lentas — usar
      `RateLimiter::hit()` diretamente ou reduzir o limite via config no teste, se o padrão do
      Laravel permitir, para manter o teste rápido)
- [ ] Gate check passa: `php artisan test --filter=AsaasWebhook`
- [ ] Contagem de testes aumenta em pelo menos 1

**Tests**: feature
**Gate**: quick (`php artisan test --filter=AsaasWebhook`)

**Commit**: `test(webhooks): verify Asaas webhook rate limit is enforced`

---

### T9b: Documentar matriz de SQLSTATE de idempotência [P]

**What**: Adicionar um comentário inline em `isUniqueViolation()`
(`app/Http/Controllers/Webhooks/AsaasWebhookController.php`, linha ~104) listando explicitamente
quais SQLSTATEs (`23000`, `23505`) cobrem quais drivers (SQLite/MySQL, PostgreSQL respectivamente),
e confirmar que `23505` (violação de unique do PostgreSQL — driver de produção segundo
`README.md`) está coberto. Se não estiver, é um bug real, não só documentação — corrigir.
**Where**: `app/Http/Controllers/Webhooks/AsaasWebhookController.php`
**Depends on**: None
**Reuses**: N/A

**Requirement**: ASAAS-HARD-06

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] Comentário inline documenta a matriz driver → SQLSTATE
- [ ] Confirmado que o SQLSTATE do driver de produção (PostgreSQL, `23505`) está na lista — já está
      segundo a revisão, mas validar antes de fechar
- [ ] Se algum driver usado em prod não estiver coberto: teste + fix adicionados
- [ ] Gate check passa: `php artisan test --filter=AsaasWebhookController`

**Tests**: none se só documentação; unit/feature se um gap real for corrigido
**Gate**: quick (`php artisan test --filter=AsaasWebhookController`)

**Commit**: `docs(webhooks): document idempotency SQLSTATE matrix` (ou `fix(webhooks): ...` se um
gap real for encontrado)

---

### T10: Fechar o loop — atualizar CHANGELOG e ROADMAP

**What**: Registrar a conclusão do hardening no `docs/technical/CHANGELOG.md` (novo item `v0.5.2`
ou seção correspondente) e atualizar `.specs/project/ROADMAP.md` marcando os itens relacionados.
Atualizar a tabela de Requirement Traceability em `spec.md` para `Status: Verified` em cada linha.
**Where**: `docs/technical/CHANGELOG.md`, `.specs/project/ROADMAP.md`,
`.specs/features/asaas-integration-hardening/spec.md`
**Depends on**: T3, T4, T5, T6, T7, T8, T9, T9b
**Reuses**: Formato existente de entradas de CHANGELOG (ver entrada v0.5.1 como referência)

**Requirement**: N/A (fechamento, não requirement individual)

**Tools**:
- MCP: NONE
- Skill: NONE

**Done when**:
- [ ] CHANGELOG tem entrada descrevendo os 8 gaps fechados (ou explicitamente adiados, se algum
      ficar para depois)
- [ ] `ROADMAP.md` atualizado
- [ ] `spec.md` com traceability 100% `Verified` (ou `Deferred` com justificativa, nunca deixado
      em `Pending`)

**Tests**: none (documentação)
**Gate**: N/A

**Commit**: `docs: close out Asaas integration hardening (v0.5.2)`

---

## Parallel Execution Map

```
Phase 1 (Investigação, paralelo):
  T1 [P] ── T2 [P] ── T3 [P]

Phase 2 (Código, paralelo entre grupos; sequencial dentro do grupo):
  T1 completo → T4
  T2 completo → T5
  T6 [P] (independente)
  T6 completo → T7
  T8 [P] (independente)
  T9 [P] (independente)
  T9b [P] (independente)

Phase 3 (Fechamento, sequencial):
  T3, T4, T5, T7, T8, T9, T9b completos → T10
```

---

## Task Granularity Check

| Task | Scope | Status |
| --- | --- | --- |
| T1: Pesquisar URL/chave do SDK | 1 investigação | ✅ Granular |
| T2: Investigar resume() cartão expirado | 1 investigação | ✅ Granular |
| T3: Confirmar mecanismo de auth do webhook | 1 investigação | ✅ Granular |
| T4: Corrigir URL/chave do SDK | 2-3 arquivos relacionados (config+env+composable) | ✅ OK, coeso (mesma mudança) |
| T5: Corrigir resume() cartão expirado | 1 função + teste | ✅ Granular |
| T6: Audit log de drift em changePlan() | 1 função + teste | ✅ Granular |
| T7: Reconciliar preço no job | 1 arquivo (job) + teste | ✅ Granular |
| T8: Testes de sandbox de escrita | 1 arquivo de teste | ✅ Granular |
| T9: Teste de rate-limit | 1 arquivo de teste | ✅ Granular |
| T9b: Documentar matriz SQLSTATE | 1 arquivo, comentário + validação | ✅ Granular |
| T10: CHANGELOG/ROADMAP | 2-3 arquivos de documentação | ✅ OK, coeso (fechamento) |

---

## Diagram-Definition Cross-Check

| Task | Depends On (corpo) | Diagrama mostra | Status |
| --- | --- | --- | --- |
| T1 | None | Nenhuma seta de entrada | ✅ Match |
| T2 | None | Nenhuma seta de entrada | ✅ Match |
| T3 | None | Nenhuma seta de entrada | ✅ Match |
| T4 | T1 | T1 → T4 | ✅ Match |
| T5 | T2 | T2 → T5 | ✅ Match |
| T6 | None | Nenhuma seta de entrada | ✅ Match |
| T7 | T6 | T6 → T7 | ✅ Match |
| T8 | None | Nenhuma seta de entrada | ✅ Match |
| T9 | None | Nenhuma seta de entrada | ✅ Match |
| T9b | None | Nenhuma seta de entrada | ✅ Match |
| T10 | T3, T4, T5, T6, T7, T8, T9, T9b | Todas convergem em T10 | ✅ Match |

---

## Test Co-location Validation

Sem `TESTING.md` formal no repo — matriz inferida da convenção observada (`AGENTS.md`, testes
existentes): mudanças em `app/Services/Billing/*` e `app/Http/Controllers/Webhooks/*` sempre têm
teste unit ou feature co-localizado; mudanças de config/frontend puro (sem lógica de negócio) não
exigem teste automatizado dedicado, só smoke manual.

| Task | Camada modificada | Convenção do repo exige | Task diz | Status |
| --- | --- | --- | --- | --- |
| T4 | Config + frontend (sem lógica nova testável) | Smoke manual | Smoke manual | ✅ OK |
| T5 | `Services/Billing` | Unit/feature | Unit + feature condicional | ✅ OK |
| T6 | `Services/Billing` | Unit | Unit | ✅ OK |
| T7 | `Jobs/ReconcileAsaasRowJob` | Feature (padrão do arquivo de teste existente) | Integration/feature | ✅ OK |
| T8 | `tests/Integration` | Integration gated (já é o padrão do arquivo) | Integration gated | ✅ OK |
| T9 | `Http webhook route` | Feature | Feature | ✅ OK |
| T9b | `Http/Controllers/Webhooks` | Nenhum teste novo exigido se só documentação; teste se gap real | Condicional | ✅ OK |

Nenhuma violação (`Tests: none` só aparece onde a mudança é config/doc puro, sem lógica nova).

---

## Perguntas antes de executar

Antes de iniciar a Execução (Fase 4), confirmar com o usuário:

1. **MCPs disponíveis** para as tasks de pesquisa (T1, T3): há Context7 ou outro MCP de docs
   configurado neste ambiente, ou devo usar WebSearch/WebFetch padrão?
2. **T8 (sandbox de escrita)**: confirmar que está OK criar e cancelar recursos de teste reais no
   sandbox Asaas (não é destrutivo para produção, mas é uma ação em sistema externo) antes de rodar.
3. **Ordem de execução**: seguir as 3 fases em sequência, ou priorizar só P0/P1 (T1, T2, T4, T5, T6,
   T7, T8) agora e deixar P2/P3 (T3, T9, T9b) para depois?
