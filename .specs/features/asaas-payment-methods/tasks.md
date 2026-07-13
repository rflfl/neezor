# Asaas Payment Methods — Tasks

> Atômicas, com gate de teste. Seq minimiza risco: enum/schema → provider → Asaas client → request/controller → webhooks → testes → front.
> **Branch**: criar `git checkout -b feature/asaas-payment-methods develop` antes de PAY-T01.
> **Registros**: cada task = 1 commit (formato `<scope>: <descrição>`). Nunca remover testes fora do escopo.

## Conventions

- `[P]` = paralelizável dentro do mesmo grupo.
- Gate check deve passar antes de marcar done.

## Dependency Graph

```
T01 (enum)
 ├─ T02 (migration)        ─┐
 │   └─ T03 (Subscription model) ─┐
 └─ T04 (AsaasClient::createSubscription) ─┤
                                            ├─ T06 (AsaasBillingProvider subscribe card/boleto)
                                            ├─ T05 (interface + Manual guard)
                                            ├─ T07 (SubscribeRequest)
                                            │     └─ T08 (BillingController)
T09 (webhooks new events) [P com T04-T08]  ─┤
T10 (unit tests card/boleto)  ── T06       ─┤
T11 (feature tests)           ── T08       ─┤
T12 (webhook tests)           ── T09       ─┤
T13 (useBilling.ts types)     ── T08 contract
│    └─ T14 (SubscribeModal seletor)         ─┤
│         └─ T15 (Asaas JS SDK tokenização) ─┤
T16 (final verify)            ── TODAS
```

---

## T01 — Enum `PaymentMethod`

**What**: Criar enum com 3 cases + helper `asaasBillingType()`.
**Where**: `app/Enums/Billing/PaymentMethod.php`
**Depends on**: —
**Reuses**: padrão de `app/Enums/Billing/SubscriptionStatus.php`
**Done when**: `PaymentMethod::from('cartao')->asaasBillingType()` === `'CREDIT_CARD'`; cases `pix_automatico`, `cartao`, `boleto`.
**Tests**: n/a (coberto por T06/T10).
**Gate**: `php -l app/Enums/Billing/PaymentMethod.php && php artisan tinker --execute="echo App\\Enums\\Billing\\PaymentMethod::Boleto->asaasBillingType();"` → `BOLETO`
**Commit**: `feat(billing): add PaymentMethod enum`

---

## T02 — Migration: coluna `subscriptions.payment_method`   [P com T04]

**What**: Adicionar coluna nullable string(16); downgrade dropColumn.
**Where**: `database/migrations/2026_07_13_120000_add_payment_method_to_subscriptions_table.php`
**Depends on**: T01 (referencia enum no teste downstream).
**Reuses**: estilo da migration `2026_06_22_120100_add_asaas_fields_to_subscriptions_and_organizations.php`.
**Done when**: `php artisan migrate` e `migrate:fresh` OK; `payment_method` nullable.
**Tests**: nenhuma escrita aqui.
**Gate**: `php artisan migrate:fresh && php artisan test --filter=Subscription` → 0 falhas
**Commit**: `db(subscriptions): add payment_method column`

---

## T03 — Subscription model: fillable/cast + helper

**What**: Adicionar `payment_method` ao `$fillable` e cast `string`; helper `subscriptionMethod(): PaymentMethod` (default `PixAutomatico` quando null).
**Where**: `app/Models/Subscription.php`
**Depends on**: T01, T02
**Reuses**: padrão do cast existente `status`.
**Done when**: factory aceita `payment_method='cartao'`; `subscriptionMethod()` default Pix quando null.
**Tests**: smoke em T10/T11.
**Gate**: `php -l app/Models/Subscription.php && php artisan test --filter=SubscriptionModel`
**Files**: MODIFY `app/Models/Subscription.php`
**Commit**: `feat(subscription): expose payment_method`

---

## T04 — AsaasClient::createSubscription (+ get/listPayments já existe)   [P com T02]

**What**: Adicionar método `createSubscription(customerId, planSlug, valueCents, PaymentMethod, ?creditCard, ?holderInfo)` POST `/subscriptions`.
**Where**: `app/Services/Asaas/AsaasClient.php`
**Depends on**: T01
**Reuses**: método privado `request()` existente; `AsaasSubscription::fromArray`.
**Done when**: chamada monta `billingType` mapeado (cartao→CREDIT_CARD, boleto→BOLETO); inclui `creditCard` + `creditCardHolderInfo` só quando cartao; `cycle=MONTHLY`, `externalReference=planSlug`.
**Tests**: unit em `AsaasClientTest::test_create_subscription_credit_card_body_shaped` (Http::fake, valida body enviado).
**Gate**: `php artisan test --filter=AsaasClient`
**Files**: MODIFY `app/Services/Asaas/AsaasClient.php`; MODIFY `tests/Unit/Services/Asaas/AsaasClientTest.php`
**Commit**: `feat(asaas): createSubscription for credit card and boleto`

---

## T05 — `BillingProvider::subscribe` signature + Manual guard

**What**: Mudar assinatura de `subscribe()` adicionando `?PaymentMethod $method = null`, `?array $creditCard = null`, `?array $creditCardHolderInfo = null`. `ManualBillingProvider::subscribe` ignora novos args (mantém throw).
**Where**: `app/Services/Billing/BillingProvider.php`, `app/Services/Billing/ManualBillingProvider.php`
**Depends on**: T01
**Reuses**: PHP optional params no interface = BC break zero.
**Done when**: `AsaasBillingProvider` compila (a implementação em T06); Manual mantém 422.
**Tests**: regressão `ManualBillingProviderTest::test_subscribe_throws`.
**Gate**: `php artisan test --filter=ManualBillingProvider`
**Commit**: `refactor(billing): extend subscribe signature with method + card data`

---

## T06 — AsaasBillingProvider: branch cartão/boleto + resume re-cria

**What**: Em `subscribe()`, quando method != Pix → chama `createSubscription`, persiste `provider_subscription_id` + `payment_method`, audit `subscription.payment_method_activated`. NOVO helper `recreateSubscriptionOnAsaas()` usado por `resume()` para cartão/boleto.
**Where**: `app/Services/Billing/AsaasBillingProvider.php`
**Depends on**: T03, T04, T05
**Reuses**: `ensureAsaasCustomer`, `findSubscription`, `BillingProviderResolver::forget`, padrão do `subscribe()` atual.
**Done when**:
- `subscribe(method=Cartao, creditCard, holderInfo)` chama `createSubscription(CREDIT_CARD)` e persiste ids.
- `subscribe(method=Boleto)` chama `createSubscription(BOLETO)` + `listPayments` p/ boleto.
- Resposta shape: `{ id, method, subscription_id, due_date, next_charge_at, qr_code_payload?, qr_code_image?, expires_at?, boleto_url?, boleto_barcode? }`.
- `resume()` para cartão/boleto re-cria subscription via `recreateSubscriptionOnAsaas` quando `asaas_pix_authorization_id` é null.
- Falha Asaas 422 → re-throws `AsaasValidationException` (controller converte 422) e NÃO persiste.
- `cancelOnAsaas` continua funcionando (já cancela `provider_subscription_id`).
**Tests**: T10 (unit).
**Gate**: `php artisan test --filter=AsaasBillingProvider` deve passar pós T10.
**Files**: MODIFY `app/Services/Billing/AsaasBillingProvider.php`
**Commit**: `feat(asaas-billing): support credit card and boleto subscribe`

---

## T07 — `SubscribeRequest`: valida método + dados condicionais

**What**: Adicionar `payment_method` (in: pix_automatico,cartao,boleto; default pix_automatico quando ausente); `credit_card` required_if method=cartao; `credit_card.token` + campos de card-holder; `credit_card_holder_info` required_if cartao. Mensagens PT-BR.
**Where**: `app/Http/Requests/SubscribeRequest.php`
**Depends on**: T01
**Reuses**: padrão `after()` para validação CPF/CNPJ já existente.
**Done when**:
- `POST` sem `payment_method` → default Pix (aceito).
- `payment_method: cartao` sem `credit_card` → 422 "O cartão é obrigatório para pagamento via cartão".
- `payment_method: boleto` não exige card.
- Holder info fields exigidos quando cartao.
**Tests**: T11 (feature).
**Gate**: `php -l app/Http/Requests/SubscribeRequest.php && php artisan test --filter=SubscribeRequest` (se não existir, criar em T11).
**Files**: MODIFY `app/Http/Requests/SubscribeRequest.php`
**Commit**: `feat(requests): validate payment_method + credit card fields`

---

## T08 — `BillingController::subscribe`: passa novo args e normaliza response

**What**: Controller extrai `payment_method`, `credit_card`, `credit_card_holder_info`; instancia `PaymentMethod`; chama `$provider->subscribe(...)`; serializa payload union (campo `method` no topo).
**Where**: `app/Http/Controllers/Api/BillingController.php`
**Depends on**: T06, T07
**Reuses**: `resolveAsaasProvider()`, catch `AsaasValidationException` → 422 já existente.
**Done when**:
- Pix retorna `authorization: { method:'pix_automatico', id, qr_code_payload, qr_code_image, expires_at }`.
- Cartão: `authorization: { method:'cartao', subscription_id, status, due_date, next_charge_at }`.
- Boleto: `authorization: { method:'boleto', subscription_id, boleto_url, boleto_barcode, due_date }`.
**Tests**: T11.
**Gate**: `php artisan test --filter=BillingController`
**Files**: MODIFY `app/Http/Controllers/Api/BillingController.php`
**Commit**: `feat(billing): wire controller to multi-method subscribe`

---

## T09 — Webhooks: PAYMENT_BOLETO_VIEWED + PAYMENT_DUNNING_* (log-only)   [P com T04-T08]

**What**: Adicionar ao `match` de `AsaasWebhookController::dispatchEvent` 4 novos eventos → audit apenas (`subscription.boleto_viewed`, `subscription.dunning_requested/received/done`); status subscription inalterado.
**Where**: `app/Http/Controllers/Webhooks/AsaasWebhookController.php`
**Depends on**: — (independente)
**Reuses**: padrão `handleUnhandled` e `recordForensicSkip` para audit.
**Done when**:
- Evento novo chega → `AsaasWebhookEvent.processed_at` preenchido com `processing_error=null`.
- `subscription.status` NÃO muda.
- `audit_logs` recebe a action correspondente.
**Tests**: T12.
**Gate**: `php artisan test --filter=AsaasWebhookController`
**Files**: MODIFY `app/Http/Controllers/Webhooks/AsaasWebhookController.php`
**Commit**: `feat(webhooks): handle boleto viewed and dunning events (log-only)`

---

## T10 — Tests: unit AsaasBillingProvider card/boleto + resume

**What**: 2 novos arquivos unit. Mock AsaasClient (Mockery) já padronizado em `AsaasBillingProviderSubscribeTest`.
**Where**: `tests/Unit/Services/Billing/`
**Depends on**: T06
**Reuses**: `newProvider($asaasClient)`, `authorizationDto`, `customerDto` patterns do teste existente.
**Done when**:
- `AsaasBillingProviderSubscribeCardTest`: subscribe cartão chama `createSubscription(CREDIT_CARD,...)`; persiste `provider_subscription_id` + `payment_method='cartao'`; audit `subscription.payment_method_activated`; resume re-cria subscription (não usa pix auth); Asaas 422 re-throws sem persistir.
- `AsaasBillingProviderSubscribeBoletoTest`: subscribe boleto chama `createSubscription(BOLETO)` + `listPayments`; resposta contém boleto_url/barcode/due_date.
- `AsaasBillingProviderSubscribeTest` (existente) continua 100% verde (regressão).
**Gate**: `php artisan test --filter=AsaasBillingProviderSubscribe` → all green
**Files**: CREATE `tests/Unit/Services/Billing/AsaasBillingProviderSubscribeCardTest.php`; CREATE `tests/Unit/Services/Billing/AsaasBillingProviderSubscribeBoletoTest.php`
**Commit**: `test(asaas-billing): unit tests for credit card and boleto subscribe`

---

## T11 — Tests: feature BillingController card/boleto (Http::fake Asaas)

**What**: 2 arquivos feature usando `Http::fake` para asaas endpoints; manual tenant 422 regression.
**Where**: `tests/Feature/Api/`
**Depends on**: T08
**Reuses**: padrão de `AsaasHappyPathTest::provisionOrgWithTrialSubscription`.
**Done when**:
- `SubscribeCardFlowTest`: POST `/billing/subscribe` com `payment_method=cartao` + card token → 200 com `method='cartao'`; subscription DB tem `payment_method='cartao'` + `provider_subscription_id`. AsaasValidation 422 → client 422.
- `SubscribeBoletoFlowTest`: POST com `payment_method=boleto` → 200 {boleto_url, boleto_barcode, due_date}; subscription persistido.
- Manual tenant continua 422 (regressão protegida).
**Gate**: `php artisan test --filter=Subscribe( Card|Boleto)FlowTest`
**Files**: CREATE `tests/Feature/Api/SubscribeCardFlowTest.php`; CREATE `tests/Feature/Api/SubscribeBoletoFlowTest.php`
**Commit**: `test(billing): feature tests for card and boleto subscribe flows`

---

## T12 — Tests: webhooks novos eventos (T09)

**What**: Extender `AsaasWebhookControllerTest` com 3 testes: `PAYMENT_BOLETO_VIEWED` (log only), `PAYMENT_DUNNING_REQUESTED`, `PAYMENT_DUNNING_DONE`, valida `processed_at` set + audit action.
**Where**: `tests/Feature/Webhooks/AsaasWebhookControllerTest.php`
**Depends on**: T09
**Reuses**: estrutura de `handle()` já testada.
**Done when**: status subscription inalterado; `audit_logs` tem action correspondente; row processed.
**Gate**: `php artisan test --filter=AsaasWebhookControllerTest`
**Files**: MODIFY `tests/Feature/Webhooks/AsaasWebhookControllerTest.php`
**Commit**: `test(webhooks): cover boleto viewed and dunning events`

---

## T13 — Frontend: `useBilling.ts` novo contrato + tipos union

**What**: Refatorar `subscribe(document, planId, email)` para `subscribe(args)` (method default pix, card opcional, holder opcional); tipar `SubscribeAuthorization` union com `method` discriminant; manter `PixAuthorization` alias.
**Where**: `resources/js/composables/useBilling.ts`, `resources/js/composables/types/billing.ts`
**Depends on**: T08 (payload shape definido)
**Reuses**: `useApi()`.
**Done when**: `subscribe(...)` envia `{ document, plan_id, consent, payment_method, credit_card?, credit_card_holder_info? }`; resposta tipada.
**Gate**: `npx tsc --noEmit && npm run check:imports`
**Files**: MODIFY `resources/js/composables/useBilling.ts`; MODIFY `resources/js/composables/types/billing.ts`
**Commit**: `refactor(ui): extend useBilling.subscribe contract`

---

## T14 — Frontend: `SubscribeModal.vue` seletor de método (não inclui SDK ainda)

**What**: Novo `step='method-select'` com 3 radios (Pix/Cartão/Boleto). Ao escolher, renderiza respectivo body. Cartão usa inputs nativos (tokenização em T15). Boleto exibe resultado. Pix preserva fluxo QR.
**Where**: `resources/js/Components/Billing/SubscribeModal.vue`
**Depends on**: T13
**Reuses**: focus trap, `useMask`, states existentes.
**Done when**:
- Estado inicial: `method-select`.
- `payment_method: 'pix'` (default) → QR polling (igual hoje).
- `cartao` → form cartão + holder info; submete via `billing.subscribe({method:'cartao', creditCard, creditCardHolderInfo})`; sucesso `success`.
- `boleto` → submit simples; exibe boleto_url/barcode/due_date + Copiar/Abrir.
- `npm run check:imports` OK; PascalCase imports intactos.
**Gate**: `npx tsc --noEmit && npm run check:imports`
**Files**: MODIFY `resources/js/Components/Billing/SubscribeModal.vue`
**Commit**: `feat(ui): payment method selector in subscribe modal`

---

## T15 — Frontend: Asaas JS SDK tokenização de cartão

**What**: Carregar SDK Asaas via `<script async>` na página `Billing/Index.vue`; em `SubscribeModal` cartão-step, chamar `window.Asaas.card.tokenize({...})` antes do POST; enviar apenas o token ao backend (sem PAN/CVV leave browser).
**Where**: `resources/js/Components/Billing/SubscribeModal.vue`, `resources/js/composables/useAsaasSdk.ts` (NOVO), `resources/js/Pages/Billing/Index.vue`, `config/csp.php` ou `app/Http/Middleware/` para CSP allowlist.
**Depends on**: T14
**Reuses**: `window.Asaas` SDK; public key via Inertia shared data (`HandleInertiaRequirements::share`).
**Done when**:
- Cartão PAN jamais persiste/loga backend (verificado no T11 Http::fake captura).
- Tokenização falha → estado `error` + mensagem.
- `script-src https://*.asaas.com` adicionado ao CSP (se CSP existir).
**Gate**: `npx tsc --noEmit && npm run check:imports && npm run build`
**Files**: CREATE `resources/js/composables/useAsaasSdk.ts`; MODIFY `resources/js/Components/Billing/SubscribeModal.vue`; MODIFY `resources/js/Pages/Billing/Index.vue`; (se CSP) MODIFY `config/csp.php`
**Commit**: `feat(ui): tokenize credit card via Asaas JS SDK`

---

## T16 — Verificação final

**What**: Suite completa + Import check + grep de PAN/CVV + smoke compat Pix.
**Depends on**: TODAS as anteriores.
**Done when**:
- `php artisan migrate:fresh && php artisan test` → 100%.
- `npm run check:imports && npx tsc --noEmit && npm run build` OK.
- `grep -rE "creditCard.*number|cvv|ccv" app/ resources/js/ tests/ --include=*.php --include=*.vue --include=*.ts | grep -vE "fake|placeholder|test|Dto|\\bsdk\\b"` → vazio.
- Assinatura Pix de um salão de prolific test permanece ativa (regressão de `AsaasBillingProviderSubscribeTest`).
- Registro: `.specs/features/asaas-payment-methods/success.md` com checklist.
**Gate**: `composer run test && npm run check:imports && npx tsc --noEmit`
**Files**: CHECKONLY
**Commit**: N/A.

---

## Summary

- **Total tasks**: 16
- **Sequential critical path**: T01 → T02/T04 → T03 → T06 → T08 → T11 → T13 → T14 → T15 → T16
- **Parallel groups**: {T02,T04}; {T09 com T06-T08}; {T10 // T11 // T12}
- **Estimated commits**: 15 (T16 não commita)
- **Retrocompat**: SIM — request Pix sem `payment_method` continua funcionando (default)
- **Rollback**: revert T01-T16; `down()` da migration T02 devolve schema; Pix path inalterado
