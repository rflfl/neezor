# Asaas Integration Hardening — Spec

> Fecha os gaps identificados na revisão da integração Asaas (2026-07-20). Não adiciona
> funcionalidade nova de billing — endurece a integração v0.5.0/v0.5.1 já em produção/especificada.
> Refs: `docs/technical/CHANGELOG.md` [0.5.0, 0.5.1], `.specs/features/asaas-payment-methods/`.

- **Branch sugerida**: `chore/asaas-integration-hardening` (de `develop`)
- **Versão-alvo**: `v0.5.2` (paralelo ao backlog de "Cash flow polish" no `ROADMAP.md`)

## Problem Statement

A revisão da integração Asaas (ver relatório salvo em `/home/rafael/.claude/plans/preciso-que-fa-a-uma-humble-treasure.md`)
confirmou que a arquitetura é sólida (retry+backoff, exceptions tipadas, segredos criptografados,
idempotência de webhook, transações), mas encontrou 8 gaps de robustez e cobertura de teste. Nenhum
é um incidente ativo, mas cada um é um ponto cego que pode gerar drift silencioso de dados
financeiros ou quebra em produção sem teste que capture a regressão.

## Goals

- [ ] **G1** — Cobrir os fluxos de escrita da Asaas (`createCustomer`, `createSubscription`,
      `createPixAutomaticAuthorization`, `cancel*`, `updateSubscriptionValue`) com teste de sandbox
      real, mantendo a política atual de nunca deixar resíduo (sempre cancelar/limpar o que foi criado).
- [ ] **G2** — Confirmar (ou corrigir) a URL de produção do Asaas JS SDK e remover o TODO.
- [ ] **G3** — Confirmar se `ASAAS_JS_PUBLIC_KEY` é necessário; se sim, adicionar ao `.env.example`
      e ao `config/billing.php` e conectar ao fluxo de tokenização.
- [ ] **G4** — Impedir drift silencioso de preço entre local e Asaas quando `changePlan()` falha ao
      atualizar o valor remoto.
- [ ] **G5** — Confirmar que `resume()` cobre corretamente cartão com token expirado (hoje delega
      para `recreateSubscriptionOnAsaas`, que cria uma subscription nova — mas o cliente não re-envia
      dados de cartão nesse fluxo).
- [ ] **G6** — Documentar explicitamente a matriz de SQLSTATE/driver usada na detecção de idempotência
      do webhook, para não quebrar silenciosamente se um novo driver de banco for adicionado.
- [ ] **G7** — Adicionar teste de rate-limit para a rota de webhook (`throttle:600,1`).
- [ ] **G8** — Confirmar que o mecanismo de autenticação de webhook (token estático + `hash_equals`)
      ainda é o recomendado pela documentação atual da Asaas.

## Out of Scope

| Item | Motivo |
| --- | --- |
| Novo método de pagamento | Fora do escopo; isto é hardening, não feature nova |
| Trocar biblioteca HTTP client / reescrever `AsaasClient` | Client funciona; gaps são pontuais |
| HMAC de payload no webhook | Só entra em escopo se G8 confirmar que a Asaas recomenda migrar — decisão condicional, não pré-decidida |
| Migrar reconciliação para cobrir todos os campos do subscription | G4 só cobre preço; reconciliação completa de payload é escopo maior, deferir |
| Stripe (`StripeBillingProvider`) | Stub não utilizado; fora do escopo desta revisão |

---

## User Stories

### P0: G4 — Preço não diverge silenciosamente entre local e Asaas

**User Story**: Como operador da plataforma, quando uma alteração de plano falha ao propagar para a
Asaas, quero que o sistema sinalize e/ou reconcilie isso automaticamente, para que o salão nunca
seja cobrado um valor diferente do que vê na tela.

**Why P0**: Drift de preço é um problema financeiro direto (cobrança errada), não apenas cosmético.

**Acceptance Criteria**:

1. WHEN `changePlan()` falha ao chamar `updateSubscriptionValue` na Asaas THEN o sistema SHALL
   registrar um `audit_logs` com uma ação identificável (ex.: `subscription.asaas_price_drift`),
   no mesmo padrão já usado por `subscription.asaas_cancel_drift`.
2. WHEN o job de reconciliação (`ReconcileAsaasRowJob`) roda THEN ele SHALL comparar o valor
   (`price_cents`/`value`) local vs remoto além do status, e corrigir ou sinalizar divergência.
3. WHEN a divergência de preço é detectada e corrigida THEN a correção SHALL passar pelo mesmo
   fluxo de auditoria usado para correções de status.

**Independent Test**: Mockar `updateSubscriptionValue` para lançar exceção, chamar `changePlan()`,
e verificar o `audit_logs` novo + que uma execução subsequente do reconcile job corrige o valor.

---

### P1: G1 — Cobertura de sandbox para operações de escrita

**User Story**: Como desenvolvedor mantendo a integração, quero testes de sandbox (gated) que
exercitem os fluxos de escrita reais, para detectar mudanças de contrato da API da Asaas antes de
produção.

**Why P1**: Hoje só GET é testado contra o sandbox real; toda escrita é só mock. Mudança de shape
da API não seria detectada até um erro em produção.

**Acceptance Criteria**:

1. WHEN os testes de sandbox rodam com `--group=asaas-sandbox` THEN eles SHALL exercitar
   `createCustomer` seguido de limpeza (o teste deve deixar o sandbox no estado em que encontrou —
   sem clientes/assinaturas órfãos).
2. WHEN `createSubscription` (Pix, Cartão com token de teste, Boleto) é testado contra o sandbox
   THEN o teste SHALL cancelar a subscription criada ao final (via `cancelSubscription`), mesmo em
   caso de falha da asserção (usar `try/finally` ou equivalente).
3. WHEN as credenciais de sandbox não estão configuradas THEN estes novos testes SHALL ser pulados
   automaticamente, igual ao comportamento atual.
4. WHEN um teste de escrita falha ao limpar (ex.: `cancelSubscription` também falha) THEN o teste
   SHALL logar o ID do recurso órfão de forma clara no output, para limpeza manual.

**Independent Test**: Rodar `php artisan test --group=asaas-sandbox` duas vezes seguidas; o segundo
run não deve encontrar resíduo do primeiro (validado manualmente via dashboard do sandbox ou
`listCustomers`/`listPayments`).

---

### P1: G2 + G3 — SDK JS do Asaas confirmado e configurável

**User Story**: Como salão ativando cobrança por cartão, quero que a tokenização do cartão sempre
carregue o SDK correto, para que o checkout de cartão nunca quebre silenciosamente por uma URL
errada.

**Why P1**: Card checkout é um fluxo P0 do produto (v0.5.1); uma URL de SDK errada quebra
silenciosamente sem teste que capture isso hoje.

**Acceptance Criteria**:

1. WHEN a documentação oficial da Asaas é consultada THEN a URL em `SDK_URL`
   (`resources/js/composables/useAsaasSdk.ts`) SHALL ser confirmada como correta, ou corrigida.
2. WHEN a URL é confirmada/corrigida THEN o comentário `TODO` SHALL ser removido.
3. IF a documentação da Asaas exigir uma chave pública (`ASAAS_JS_PUBLIC_KEY` ou equivalente) para
   inicializar o SDK THEN ela SHALL ser adicionada a `.env.example`, `config/billing.php`, e
   conectada ao composable/fluxo de tokenização.
4. IF nenhuma chave pública for exigida (SDK carrega só com a URL) THEN a pendência do CHANGELOG
   referente a `ASAAS_JS_PUBLIC_KEY` SHALL ser marcada como resolvida/não aplicável, documentando o
   porquê.

**Independent Test**: Smoke manual do fluxo de ativação por cartão em sandbox, confirmando que o
SDK carrega sem erro de console e o token é gerado.

---

### P1: G5 — `resume()` cobre cartão com token expirado

**User Story**: Como salão com assinatura suspensa por cartão vencido, quero reativar minha
assinatura informando um novo cartão, para não precisar cancelar e recriar a conta.

**Why P1**: Hoje `resume()` para cartão/boleto chama `recreateSubscriptionOnAsaas`, que cria uma
nova subscription na Asaas — mas não está claro se o front coleta um novo cartão antes dessa
chamada, ou se ela reusa um token/cartão potencialmente expirado.

**Acceptance Criteria**:

1. WHEN o fluxo de `resume()` é investigado end-to-end (controller → front → `AsaasBillingProvider`)
   THEN o comportamento atual para cartão expirado SHALL ser documentado explicitamente (o que
   acontece hoje: sucesso, erro 422, ou falha silenciosa).
2. IF o comportamento atual falha silenciosamente ou usa um cartão stale THEN o fluxo SHALL ser
   corrigido para exigir novo cartão/token antes de chamar `recreateSubscriptionOnAsaas` para o
   método `Cartao`.
3. WHEN a Asaas rejeita a recriação por cartão inválido THEN o usuário SHALL receber um erro
   acionável (não um 500 genérico).

**Independent Test**: Teste unit/feature simulando `resume()` para uma subscription `Cartao`
suspensa, mockando rejeição da Asaas por cartão expirado, e validando a resposta ao usuário.

---

### P2: G7 — Rate limit do webhook coberto por teste

**User Story**: Como mantenedor, quero um teste que comprove que o rate limit do endpoint de
webhook (`throttle:600,1`) está ativo, para não perder essa proteção numa refatoração futura de rotas.

**Acceptance Criteria**:

1. WHEN mais de 600 requisições são enviadas para `POST /webhooks/asaas` na mesma janela de 1 minuto
   THEN a requisição excedente SHALL retornar 429.

**Independent Test**: Teste de feature disparando N+1 requisições e checando o status da última.

---

### P2: G8 — Confirmação do mecanismo de autenticação do webhook

**User Story**: Como mantenedor, quero confirmar que o modelo de autenticação atual do webhook
(token estático em header, comparado via `hash_equals`) continua sendo o recomendado pela Asaas,
para não estar exposto a uma mudança de política de segurança do provedor sem saber.

**Acceptance Criteria**:

1. WHEN a documentação atual da Asaas sobre autenticação de webhooks é consultada THEN o mecanismo
   em uso SHALL ser confirmado como válido, ou um gap SHALL ser documentado em `STATE.md`
   (`.specs/project/STATE.md`) como item a decidir futuramente.

**Independent Test**: N/A — tarefa de pesquisa/documentação, não de código.

---

### P3: G6 — Matriz de idempotência do webhook documentada

**User Story**: Como mantenedor, quero que a lógica de detecção de violação de unique constraint
(`isUniqueViolation`) tenha a matriz de SQLSTATE/driver documentada inline, para que adicionar um
novo driver de banco no futuro não quebre a idempotência silenciosamente.

**Acceptance Criteria**:

1. WHEN `isUniqueViolation` (ou equivalente) é lido THEN um comentário SHALL listar exatamente quais
   SQLSTATEs/códigos são tratados e para qual driver, e apontar que testes cobrem os drivers
   suportados hoje (SQLite via testes, verificar cobertura para MySQL/Postgres se usados em prod).
2. WHEN o driver de produção (`DB_CONNECTION`) é confirmado (ver `README.md`: PostgreSQL) THEN um
   teste ou verificação SHALL confirmar que o SQLSTATE do Postgres está na lista tratada.

**Independent Test**: Revisão de código + teste (se driver de prod não estiver coberto, é um bug
real a corrigir, não só documentação).

---

## Edge Cases

- Sandbox: falha de rede durante um teste de escrita não deve deixar o cleanup pulado — usar
  `finally`/`tearDown` para garantir cancelamento mesmo em falha de asserção.
- G4: se a Asaas rejeitar o `updateSubscriptionValue` permanentemente (ex.: plano incompatível), a
  reconciliação não deve tentar corrigir infinitamente — precisa de um limite/alerta.
- G5: cartão expirado durante `resume()` não deve deixar a organização em estado `active` local
  com a Asaas rejeitando cobranças (isso seria pior que o estado `suspended` atual).
- G6: driver de produção real é PostgreSQL (`README.md`) — a lista de SQLSTATE tratada precisa
  cobrir o código de unique violation do Postgres (`23505`), já presente no código segundo a
  revisão; confirmar que não há um caso de driver não coberto silenciosamente ignorado.

---

## Requirement Traceability

| Requirement ID | Story | Prioridade | Fase | Status |
| --- | --- | --- | --- | --- |
| ASAAS-HARD-01 | G1: Sandbox write-path | P1 | Tasks | Verified |
| ASAAS-HARD-02 | G2: SDK URL confirmada | P1 | Tasks | Verified (redesenhado — ver B-001) |
| ASAAS-HARD-03 | G3: ASAAS_JS_PUBLIC_KEY | P1 | Tasks | Verified (não aplicável — sem SDK client-side) |
| ASAAS-HARD-04 | G4: changePlan sem drift silencioso | P0 | Tasks | Verified |
| ASAAS-HARD-05 | G5: resume() cartão expirado | P1 | Tasks | Verified |
| ASAAS-HARD-06 | G6: matriz idempotência documentada | P3 | Tasks | Verified |
| ASAAS-HARD-07 | G7: teste de rate-limit webhook | P2 | Tasks | Verified |
| ASAAS-HARD-08 | G8: mecanismo de auth do webhook confirmado | P2 | Tasks | Verified |

**Coverage:** 8 total, 8 mapeados para tasks, 0 unmapped. 8 Verified.

**Nota sobre G2/G3:** a investigação revelou que a Asaas não possui SDK JS client-side de
tokenização (nenhuma URL a confirmar, nenhuma chave pública a configurar). `useAsaasSdk.ts` foi
removido e `SubscribeModal.vue` passou a enviar os dados do cartão diretamente ao backend (padrão
já suportado pelo `SubscribeRequest`/`AsaasClient`). Ver B-001 (resolvido) em
`.specs/project/STATE.md`.

---

## Success Criteria

- [ ] `php artisan test` 100% verde (suíte completa, sem regressão).
- [ ] `php artisan test --group=asaas-sandbox` cobre leitura E escrita, sem deixar resíduo no
      sandbox após duas execuções consecutivas.
- [ ] Nenhum TODO restante em `useAsaasSdk.ts` relacionado à URL do SDK.
- [ ] `changePlan()` nunca mais falha silenciosamente sem deixar rastro auditável.
- [ ] Comportamento de `resume()` para cartão expirado documentado e, se necessário, corrigido.
- [ ] `.specs/project/STATE.md` atualizado com a decisão sobre G8 (mecanismo de auth do webhook).
