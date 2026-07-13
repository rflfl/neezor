# Asaas Payment Methods — Design

## 1. Arquitetura

```
                        ┌───────────────┐
  POST /billing/subscribe  │  BillingController ─► AsaasBillingProvider.subscribe()
  { payment_method,        │                       ├─ pix → AsaasClient::createPixAutomaticAuthorization()
    document, email,       │                       └─ cartao|boleto → AsaasClient::createSubscription()
    credit_card?, holder?} └───────────────┘                           └─ POST /subscriptions (billingType)
```

Mantém-se `BillingProvider` interface; adiciona-se **parâmetros opcionais** (BC break zero):

```php
public function subscribe(
    Organization $organization,
    string $document,
    string $email,
    ?User $actor = null,
    ?PaymentMethod $method = null,           // default PaymentMethod::PixAutomatico
    ?array $creditCard = null,               // ou tokenizado array
    ?array $creditCardHolderInfo = null,
): array;
```

- `ManualBillingProvider::subscribe` ignora novos params (mantém throw — nenhuma mudança).
- Payload de retorno é Union: shape depende do método. Front decide rendering pela chave `method`.

## 2. Mudanças de Schema (coluna, não tabela nova)

Migration: `database/migrations/2026_07_13_120000_add_payment_method_to_subscriptions_table.php`

```php
Schema::table('subscriptions', fn (Blueprint $t) => $t->string('payment_method', 16)->nullable()->after('provider_subscription_id'));
// downgrade dropColumn('payment_method')
```

- `Subscription::$fillable` += `payment_method`; cast `'payment_method' => 'string'`.
- Nullable preserva assinaturas Pix legadas (`null` ≡ `pix_automatico` para display).

## 3. Enum

`app/Enums/Billing/PaymentMethod.php`

```php
enum PaymentMethod: string {
  case PixAutomatico = 'pix_automatico';
  case Cartao = 'cartao';
  case Boleto = 'boleto';
  public function asaasBillingType(): string { return match($this){ Cartao=>'CREDIT_CARD', Boleto=>'BOLETO', PixAutomatico=>'PIX' }; }
}
```

## 4. AsaasClient (extender — não reescrever)

Novo método (uso interno: `AsaasBillingProvider`):

```php
public function createSubscription(
  string $customerId, string $planSlug, int $valueCents, PaymentMethod $method,
  ?array $creditCard = null, ?array $holderInfo = null,
): AsaasSubscription
{
  $body = [ 'customer'=>$customerId, 'billingType'=>$method->asaasBillingType(),
            'value'=>$valueCents/100, 'cycle'=>'MONTHLY', 'externalReference'=>$planSlug ];
  if ($method === PaymentMethod::Cartao) { $body['creditCard']=$creditCard; $body['creditCardHolderInfo']=$handlerInfo; }
  return AsaasSubscription::fromArray($this->request('POST','/subscriptions',$body));
}
```

Compat: método Pix atual (`createPixAutomaticAuthorization`) continua — tem vida própria.

`AsaasSubscription` DTO já existe; não muda.

## 5. Fluxos (sequence diagrams)

### Pix Automático (existente — referência, sem mudança)

```mermaid
sequenceDiagram
  participant U as Front
  participant C as BillingController
  participant P as AsaasBillingProvider
  participant A as AsaasClient
  participant S as Asaas API
  participant W as WebhookController
  U->>C: POST /billing/subscribe { method:pix }
  C->>P: subscribe(method=PixAutomatico)
  P->>A: createCustomer (se novo)
  P->>A: createPixAutomaticAuthorization
  A->>S: POST /pix/automatic/authorizations
  S-->>A: qr_code_payload, qr_code_image
  P->>P: persist asaas_pix_authorization_id
  P-->>C: { id, qr_code_payload, qr_code_image, expires_at }
  C-->>U: 200 { authorization }
  U->>C: polling /billing/subscribe/status
  Note over W: PIX_RECURRING_AUTHORIZATION_ACTIVATED → active
```

### Cartão de Crédito (novo)

```mermaid
sequenceDiagram
  participant U as Front (Asaas JS SDK)
  participant C as BillingController
  participant P as AsaasBillingProvider
  participant A as AsaasClient
  participant S as Asaas API
  participant W as WebhookController
  U->>U: tokenize cartão via SDK (PAN fica no client)
  U->>C: POST /billing/subscribe { method:cartao, credit_card:{token}, credit_card_holder_info }
  C->>P: subscribe(method=Cartao, creditCard, holderInfo)
  P->>A: ensureAsaasCustomer
  P->>A: createSubscription(billingType=CREDIT_CARD, creditCard, holderInfo)
  A->>S: POST /subscriptions
  S-->>A: { id, status:ACTIVE, nextDueDate }
  P->>P: persist provider_subscription_id + payment_method='cartao'
  P-->>C: { id, method:'cartao', subscription_id, due_date, next_charge_at }
  C-->>U: 200 { authorization }
  Note over W: PAYMENT_RECEIVED (cartão) → active // já tratado
```

### Boleto (novo)

```mermaid
sequenceDiagram
  participant U as Front
  participant C as BillingController
  participant P as AsaasBillingProvider
  participant A as AsaasClient
  participant S as Asaas API
  participant W as WebhookController
  U->>C: POST /billing/subscribe { method:boleto, document, email }
  C->>P: subscribe(method=Boleto)
  P->>A: ensureAsaasCustomer
  P->>A: createSubscription(billingType=BOLETO)
  A->>S: POST /subscriptions
  S-->>A: { id, ... }
  P->>A: listPayments(subscription) → primeiro boleto
  A->>S: GET /payments?subscription=...
  S-->>A: { bankSlipUrl, identificationField, dueDate }
  P->>P: persist provider_subscription_id + payment_method='boleto'
  P-->>C: { id, method:'boleto', subscription_id, boleto_url, boleto_barcode, due_date }
  C-->>U: 200 { authorization }
  Note over W: PAYMENT_BOLETO_VIEWED → log only; PAYMENT_RECEIVED → active; PAYMENT_OVERDUE → past_due
```

## 6. Webhooks Asaas — novo match em `AsaasWebhookController::dispatchEvent`

Eventos RELATIVOS a cartão/boleto já suportados (sem mudança):
`PAYMENT_RECEIVED/CONFIRMED/RECEIVED_IN_CASH/OVERDUE/DELETED/REFUNDED/REFUND_IN_PROGRESS/CHARGEBACK_REQUESTED/CHARGEBACK_DISPUTE`.

**Novo (log-only)** — adicionado ao `match` no webhook controller:
- `PAYMENT_BOLETO_VIEWED` → audit "subscription.boleto_viewed" (não muda status)
- `PAYMENT_DUNNING_REQUESTED`, `PAYMENT_DUNNING_RECEIVED`, `PAYMENT_DUNNING_DONE` → audit "subscription.dunning_*" (PAYMENT_OVERDUE que dispara past_due já tratado; dunning é informativo)

## 7. Mudanças no Front (Vue 3 + Inertia + Tailwind)

### `composables/useBilling.ts`

Adicionar método e card-holder à `subscribe`:

```ts
type PaymentMethodLiteral = 'pix_automatico' | 'cartao' | 'boleto';
interface CreditCardPayload { holder_name:string; number:string; expiry_month:string; expiry_year:string; ccv:string; }
interface CreditCardHolderInfo { name:string; cpf_cnpj:string; postal_code:string; address_number:string; phone:string; email:string; }
async function subscribe(args: { document:string; planId:number; email?:string; method?:PaymentMethodLiteral;
  creditCard?:CreditCardPayload; creditCardHolderInfo?:CreditCardHolderInfo }): Promise<SubscribeAuthorization> { /* post */ }
```

`PixAuthorization` fica; adiciona `type SubscribeAuthorization = PixAuthPayload | CardAuthPayload | BoletoAuthPayload` (union com `method` discriminant).

### `Components/Billing/SubscribeModal.vue`

- Novo `step = 'method-select'` antes de `'form'` quando modal abre. 3 cards radio: Pix | Cartão | Boleto.
- Cartão: monta iframe/inputs do **Asaas JS SDK**; payload PAN jamais entra em state serializável logado. Em submit chama `billing.subscribe({method:'cartao', creditCard, creditCardHolderInfo})`. Em sucesso → `success`.
- Boleto: submit simples → exibe painel com `{ boleto_url, boleto_barcode, due_date }` e botões Copiar/Abrir. Sem polling; webhook confirma assinatura posteriormente (snapshot refletirá `active`).
- Pix: fluxo atual (QR + polling) preservado — apenas gated por `method === 'pix'`.
- Importante (Linux case-sensitive): `import SubscribeModal from '@/Components/Billing/SubscribeModal.vue'` mantém.

### Carregamento do SDK

`resources/js/app.ts` ou layout: injetar `<script>` somente na página de Billing (lazy); tem que ser `defer` e ler `window.Asaas`. Decisão no context.md Q1: origem da public key (env `ASAAS_JS_PUBLIC_KEY`).

## 8. Estratégia de Testes

### Unit (Mockery AsaasClient — padrão já usado em `AsaasBillingProviderSubscribeTest`)

`tests/Unit/Services/Billing/AsaasBillingProviderSubscribeCardTest.php`
- `subscribe(method=Cartao)` chama `createSubscription('CREDIT_CARD', creditCard, holderInfo)`; persiste `provider_subscription_id` + `payment_method='cartao'`; audit `subscription.payment_method_activated`.
- Falha Asaas 422 → provider repassa `AsaasValidationException`; subscription NÃO é persistida.
- `resume` re-cria subscription cartão quando há `provider_customer_id`.

`tests/Unit/Services/Billing/AsaasBillingProviderSubscribeBoletoTest.php`
- `subscribe(method=Boleto)` chama `createSubscription('BOLETO')`; persiste ids; lista payments p/ pegar boleto.
- Retorno contém `boleto_url, boleto_barcode, due_date`.

`AsaasBillingProviderSubscribeTest` (existente): **não edita** — só adiciona. Mantém 100% verde (compat Pix).

### Feature (`Http::fake` no Asaas) — novo ao lado do `AsaasHappyPathTest`

`tests/Feature/Api/SubscribeCardFlowTest.php`, `tests/Feature/Api/SubscribeBoletoFlowTest.php`:
- `Http::fake` em `*asaas*` → devolve subscription/payment JSON; valida status 200 + payload + colunas no DB + audit.
- Manual tenant 422 mantido (smoke regressão).

### Webhooks — extensão do `AsaasWebhookControllerTest`

- `test_payment_received_from_credit_card_subscription_activates()` (boleto e cartão).
- `test_payment_boleto_viewed_writes_audit_only()` (status subscription inalterado, `audit_logs` tem action `subscription.boleto_viewed`).
- `test_dunning_event_writes_audit_only()`.
- Não apaga nenhum teste existente (restrição do user).

### NFR/segurança

- `tests/Unit/Security/PciNoPanLoggedTest.php` (opcional): `Http::fake` captura body enviado ao Asaas; assert que o request NÃO contém `ccv` nem PAN em nenhum `Log::*` call (via spy_AUDITOR).

## 9. O QUE NÃO fazer (explícito)

- Criar nova tabela `payment_methods` ou `subscriptions_*` (coluna é suficiente).
- Mexer em `ManualBillingProvider`.
- Reescrever `AsaasClient` (somente adicionar 1 método + reusar `request`).
- Alterar `BillingProviderResolver` (per-org routing por `subscriptions.provider` continua).
- Tocar em webhooks Pix (`PIX_AUTOMATIC_RECURRING_*`) — são exclusivos do Pix.
- Persistir PAN/CVV em qualquer lugar (DB, log, audit).
- Remover `consent` (LGPD hardening).
- Apagar testes fora do escopo: proibido (restrição do user).

## 10. Riscos & Mitigações

| Risco | Mitigação |
| --- | --- |
| Tokenização SDK exige CSP | Adicionar `script-src` e `connect-src` Asaas em `config/csp.php` |
| Asaas sandbox não gera boleto real | `Http::fake` feature tests; sandbox fornece mockboleto |
| Assinatura cancelada mas cliente pagou (race) | `cancelOnAsaas` já cancela `provider_subscription_id`; webhooks `payment_received_after_*` já logam forensic skip |
| Cartão expira entre ciclos | UI oferece "reativar com novo cartão" = `subscribe(method=cartao)` reutilizando `provider_customer_id` |

## 11. CHANGELOG (sugestão)

Adicionar ao topo de `docs/technical/CHANGELOG.md`:

```
## [0.5.1] — YYYY-MM-DD
### Asaas payment methods (Cartão + Boleto)
- Extende `subscribe` via enum PaymentMethod; AsaasClient::createSubscription; SubscribeModal com seletor.
- Webhooks: PAYMENT_BOLETO_VIEWED + PAYMENT_DUNNING_* (log-only).
- Migration: subscriptions.payment_method (nullable).
- Compat total com Pix Automático (v0.5.0); Manual tenant continua 422.
```
