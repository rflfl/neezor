# Asaas Payment Methods — Context (decisões pendentes)

Apenas ambiguidades reais — respostas recomendadas marcadas com ★.

> **Status: TODAS AS 6 DECISÕES FORAM CONFIRMADAS PELO USUÁRIO EM 2026-07-13** ✅

## 1. Origem da public key do Asaas JS SDK no front

Opções:
- **A) `config('billing.asaas.js_public_key')` via `.env` `ASAAS_JS_PUBLIC_KEY`, exposta em Inertia shared data (`HandleInertiaRequests`).** ★
- B) Coluna `billing_settings.js_public_key` no console super-admin (igual ao `api_key`).

★ A: mais simples, alinhado a "mais direto possível", mantém segredo só em prod/sandbox via env.

## 2. Resume de assinatura cancelada (cartão/boleto)

Opções:
- **A) Re-criar subscription via `POST /subscriptions` com `provider_customer_id` + mesmo `payment_method` (gera nova id).** ★
- B) Reativar a subscription Asaas cancelada via endpoint update.

★ A: Asaas não garante reativação limpa; re-criar é idempotente e consistente com o caminho Pix (`recreateAuthorizationOnAsaas`).

## 3. Persistir qual identificador para a 1ª payment (boleto/card)?

Opções:
- **A) Persistir só `provider_subscription_id`; `boleto_url/barcode` buscados on-demand via `AsaasClient::listPayments`.** ★
- B) Persistir `last_payment_id` + coluna `boleto_url` (expira — problema).

★ A: URLs de boleto expiram; on-demand evita stale.

## 4. `consent` para cartão/boleto ainda obrigatório?

★ **Sim** — LGPD mantém; uma única checkbox "autorizo cobrança automática pela <método>" servindo aos 3.
Se discordar → resposta (A/N).

## 5. Cartão: Hospedar SDK localmente (self-host) vs script externo Asaas?

- **A) `<script src="https://...asaas.com/.../v3/asaas.js">` (CSP `script-src` adiciona domínio).** ★
- B) Baixar + servir de `/public/vendor/asaas.js` (precisa de versionamento manual).

★ A: padrão da doc Asaas; CSP-allowlist é o trade-off.

## 6. Cobrança imediata do 1º ciclo do cartão vs sincronizar com `trial_ends_at`?

★ **Cobrança imediata na criação da subscription (default Asaas).** Se o salão está em trial, optar por só criar ao final do trial (decisão de produto) → sem ação: o endpoint `subscribe` continua sendo chamado em `trialing`.
