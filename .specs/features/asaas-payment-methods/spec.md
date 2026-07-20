# Asaas Payment Methods — Spec

> Extende a integração Asaas v0.5.0 (Pix Automático) com **Cartão de Crédito** e **Boleto**
> recorrentes, alternativos à mesma subscription recorrente. **NÃO substitui** Pix — mantém
> 100% de compatibilidade. Refs: `docs/technical/CHANGELOG.md` [0.5.0].

- **Branch**: `feature/asaas-payment-methods` (de `develop`)
- **Versão-alvo**: `v0.5.1` (v0.5.0 já é Asaas Pix Automático, shipped)
- **Status**: 🟢 Shipped — verificado 2026-07-20 (ver ROADMAP.md). **Correção pós-implementação**:
  PAY-002 abaixo assumia tokenização client-side via "Asaas JS SDK" — essa API não existe (Asaas
  não oferece tokenização client-side, confirmado contra docs oficiais). A implementação real
  envia os dados de cartão diretamente ao backend Laravel via HTTPS (nunca persistidos). Ver
  `B-001` e `L-001` em `.specs/project/STATE.md` para o histórico completo dessa correção.

## Out of Scope

| Item | Motivo |
| --- | --- |
| Stripe/Manual cobrança cartão/boleto | `ManualBillingProvider` é referência; continua throw |
| Trocar método no meio do ciclo | TI+UX complexo; só na criação subscribe |
| Persistir dados de cartão | PCI: token via Asaas JS SDK; nunca gravar no DB |
| Reconciliação específica de cartão/boleto | O job existente já compara status Asaas vs local |
| Wallet/cartão salvo multi-cartões | YAGNI; 1 cartão ativo por assinatura |
| Reembolso manual via console | Continua via dashboard Asaas + webhooks `PAYMENT_REFUNDED` |

## Goals

- [x] **G1** — Salão pode escolher, ao ativar cobrança, um de 3 métodos: Pix Automático, Cartão, Boleto.
- [x] **G2** — Cartão: dados enviados diretamente ao backend (sem tokenização client-side — Asaas
      não oferece essa opção, ver nota de Status acima) → backend cria subscription com
      `billingType: CREDIT_CARD` + `creditCard` + `creditCardHolderInfo`; 1ª cobrança imediata.
- [x] **G3** — Boleto: backend cria subscription com `billingType: BOLETO`; Asaas gera boleto; UI exibe URL + barcode + vencimento.
- [x] **G4** — Pix Automático: fluxo atual inalterado (regressão: nenhum teste quebrado).
- [x] **G5** — Webhooks existentes (PAYMENT_RECEIVED/OVERDUE/DELETED/REFUND/CHARGEBACK) cobrem cartão e boleto; novos eventos apenas log-only.
- [x] **G6** — Auditoria: cada subscribe (qualquer método) grava `subscription.payment_method_activated` com `payment_method` em `audit_logs`.
- [x] **G7** — Isolamento tenant: `organization_id` em todo mutation; `BelongsToOrganization` respeitado.

## User Stories

### PAY-001 — Escolher método de pagamento na ativação (P0)

**Como** admin do salão, **quando** abro "Ativar cobrança automática" **quero** escolher Pix/Cartão/Boleto **para** usar o meio que melhor atende meu caixa.

**AC**:
1. Modal de subscribe expõe 3 opções (radio/cards) **antes** do formulário.
2. Selecionar Cartão revela formulário de cartão; Boleto revela apenas document + email; Pix revela fluxo QR atual.
3. `payment_method` é enviado em `POST /api/billing/subscribe`; default `pix_automatico` quando omitido (compat).

**Registro**: `subs.payment_method` persistido (nullable; null = assinaturas legadas Pix).

### PAY-002 — Cartão recorrente (P0)

**Como** salão, **quando** submeto cartão **quero** que o backend crie a subscription recorrente
**para** ativar a cobrança automática por cartão.

**Correção (2026-07-20)**: esta AC original assumia tokenização client-side via "Asaas JS SDK".
Confirmado contra docs oficiais da Asaas que essa API não existe — Asaas não oferece tokenização
client-side, recomendando certificação SAQ-D para quem trafega dados de cartão. `useAsaasSdk.ts`
(que chamava esse SDK fictício) foi removido; `SubscribeModal.vue::submitCartao()` envia os campos
de cartão diretamente para `POST /api/billing/subscribe` via HTTPS (dado não persistido). Ver
`B-001`/`L-001` em `.specs/project/STATE.md`.

**AC**:
1. Dados do cartão trafegam via HTTPS do client ao backend Laravel (não há tokenização
   client-side disponível na Asaas); não são persistidos em nenhuma tabela.
2. Request: `payment_method: cartao`, `credit_card: { holder_name, number, expiry_month, expiry_year, ccv }`, `credit_card_holder_info: { name, cpf_cnpj, postal_code, address_number, phone, email }`.
3. Backend chama `AsaasClient::createSubscription(billingType=CREDIT_CARD, creditCard, creditCardHolderInfo)`; persiste `provider_subscription_id` + `payment_method=cartao`.
4. Resposta: `{ id, method: 'cartao', subscription_id, status, due_date, next_charge_at }`.
5. Falha de tokenização/criação → 422 com `errors[]` Asaas; UI mostra mensagem + permite retry.

**PCI**: verificar via grep que nenhum log/test guarda PAN/CVV (mascarar em fakes: `**** **** **** 4111`, `***`).

### PAY-003 — Boleto recorrente (P0)

**Como** salão, **quando** escolho boleto **quero** gerar boleto imediato com vencimento **para** pagar no banco/app.

**AC**:
1. Request: `payment_method: boleto`, `document`, `email` (+ holder info quando aplicável).
2. Backend chama `AsaasClient::createSubscription(billingType=BOLETO)`; persiste `provider_subscription_id` + `payment_method=boleto`.
3. Resposta: `{ id, method:'boleto', subscription_id, boleto_url, boleto_barcode, due_date, next_charge_at }`.
4. `AsaasClient::listPayments` recuperável sob demanda (não persistir URL — expira).

### PAY-004 — Webhooks de pagamento cobrem cartão/boleto (P0)

**AC**:
1. `PAYMENT_RECEIVED/CONFIRMED/RECEIVED_IN_CASH` já transicionam `trialing/past_due → active` — validar para boleto e cartão.
2. `PAYMENT_OVERDUE/DELETED` já transicionam `→ past_due` — validar para boleto e cartão.
3. `PAYMENT_REFUNDED`, `PAYMENT_CHARGEBACK_*` já tratados.
4. NOVIDADE: `PAYMENT_BOLETO_VIEWED`, `PAYMENT_DUNNING_*` → apenas `audit_logs` (log-only), sem mudança de status de subscription.
5. Idempotência (`asaas_webhook_events.asaas_event_id` unique) cobre todos.

### PAY-005 — Resumo/snapshot informa método + próximo vencimento (P1)

**AC**:
1. `GET /api/billing/snapshot` inclui `payment_method` (string velha + `method` nova: `pix_automatico|cartao|boleto|null`).
2. Boleto/cartão: `next_charge_at` derivado de `nextDueDate` (Asaas subscription) ou `current_period_end`.
3. Status 4 (`active/awaiting_authorization/failed/suspended`) já existe — manter.

### PAY-006 — Auditoria + multi-tenancy + idempotência (NFR, P0)

**AC**:
1. Todo `subscribe` grava `audit_logs.action = 'subscription.payment_method_activated'` com `payment_method`, `provider`, `customer_id`, `subscription_id`.
2. `organization_id` é preenchido pelo trigger `BelongsToOrganization::creating`; nada fora do escopo global scope.
3. Nenhum cartão PAN/CVV persistido/logado (`grep` de `number|ccv|cvv` em `app/` retorna apenas placeholders).

## Edge Cases

- `payment_method` ausente → default `pix_automatico` (mantém request Pix legado).
- `payment_method: cartao` sem `credit_card` ou `credit_card_holder_info` → 422.
- Asaas recusa cartão (saldo/antifraude) → 422 com `errors[]`; subscription **não** persiste.
- Boleto gerado mas nunca pago → `PAYMENT_OVERDUE` transiciona para `past_due` (igual Pix).
- Cartão expira entre cobranças → Asaas gera `PAYMENT_OVERDUE`; UI oferece reativação com novo cartão (via fluxo resume/re-criação).
- `resume` para cartão/boleto: re-cria subscription via `createSubscription` usando `provider_customer_id` existente; NÃO reutiliza `asaas_pix_authorization_id`.

## Requirement Traceability

| ID | Story | Fase | Status |
|----|-------|------|--------|
| PAY-001 | Seletor de método | Shipped | Done |
| PAY-002 | Cartão (via backend, sem SDK) | Shipped | Done |
| PAY-003 | Boleto recorrente | Shipped | Done |
| PAY-004 | Webhooks cobrem métodos | Shipped | Done |
| PAY-005 | Snapshot com método | Shipped | Done |
| PAY-006 | Auditoria + NFR | Shipped | Done |

## Success Criteria

- [x] 3 fluxos E2E passam: Pix (regressão), Cartão, Boleto.
- [x] `php artisan test` 100% verdes (incluindo suite v0.5.0 intacta).
- [x] `grep -rE "creditCard.*number|ccv|cvv" resources/js app/ --include=*.php --include=*.vue --include=*.ts | grep -vE "placeholder|fake|test"` → vazio (sem PAN real trafegado).
- [x] Assinatura Pix ativa de um salão de test permanece `active` após deploy das mudanças.
- [x] Manual tenants continuam recebendo 422 ao `POST /billing/subscribe` (regressão).
- [ ] Smoke test manual do fluxo Cartão em sandbox real (todo pendente — ver `STATE.md`).
