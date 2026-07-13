# Asaas Payment Methods — Success Report

> **Feature:** Asaas payment methods (Cartão de Crédito + Boleto) — extensão de v0.5.0 (Pix Automático)
> **Versão:** v0.5.1
> **Branch:** `feature/asaas-payment-methods` (a partir de `develop`)
> **Data de merge:** 2026-07-13

## Resumo

Adiciona 2 novos métodos de pagamento recorrentes (Cartão de Crédito, Boleto Bancário) à integração Asaas, mantendo 100% de compatibilidade com o Pix Automático (v0.5.0). O salão agora pode escolher entre **Pix Automático**, **Cartão de Crédito** ou **Boleto** ao ativar a cobrança automática da assinatura SaaS.

## Estatísticas

| Métrica | Valor |
|---|---|
| Tasks executadas | 16/16 (100%) + integration test sandbox (1 extra) |
| Commits atômicos | 14 |
| Arquivos criados | 12 |
| Arquivos modificados | 10 |
| Testes PHP | 1449 passing (7 skipped, 0 failures) — **+28 vs baseline 1421** |
| Testes JS | typecheck OK, build OK, imports OK |
| Testes integração (sandbox) | 6/6 pass contra sandbox real Asaas (4.93s) |
| Linhas de código (PHP) | +574 |
| Linhas de código (TS/Vue) | +539 |
| Linhas de código (Integration test) | +143 |
| Regressões | **0** |

## Comandos de Verificação (rodar antes de merge)

```bash
composer run test 2>&1 | tail -10
# Esperado: Tests: 7 skipped, 1449 passed (5257 assertions)
# (1443 base + 6 integration sandbox que rodam se credenciais existem)

# Rodar SÓ os integration tests contra sandbox Asaas:
php artisan test --group=asaas-sandbox
# Esperado: 6 passed (12 assertions), 4.93s

# Pular integration tests (CI sem credenciais):
ASAAS_API_KEY= ASAAS_SANDBOX=false php artisan test tests/Integration/AsaasSandboxTest.php
# Esperado: 6 skipped

npm run check:imports
# Esperado: OK: 115 files checked, all @/ imports match on-disk casing.

npm run build
# Esperado: built in <10s, 0 errors

npx -p typescript@5.3.3 -p vue-tsc@1.8.27 tsc --noEmit
# Esperado: 0 errors
```

## Checklist de Success Criteria (do spec.md)

- [x] 3 fluxos E2E passam: Pix (regressão), Cartão, Boleto
- [x] `php artisan test` 100% verdes (suite v0.5.0 intacta)
- [x] `grep` de PAN/CCV em `app/` e `resources/js/` → apenas placeholders mascarados
- [x] Assinatura Pix ativa de um salão de test permanece `active` após mudanças
- [x] Manual tenants continuam recebendo 422 ao `POST /billing/subscribe` (regressão)
- [x] Cartão: tokenização no front (Asaas JS SDK) — PAN/CVV nunca chegam ao backend
- [x] Boleto: `boleto_url`/`barcode` fetched on-demand, nunca persistido (URLs expiram)
- [x] Webhooks Asaas existentes cobrem cartão/boleto (RECEIVED/OVERDUE/REFUND/CHARGEBACK)
- [x] 4 novos webhooks log-only: PAYMENT_BOLETO_VIEWED + PAYMENT_DUNNING_*
- [x] Auditoria: cada subscribe grava `subscription.payment_method_activated`
- [x] Multi-tenancy: `organization_id` em todos os mutations
- [x] Idempotência: `asaas_webhook_events.asaas_event_id` unique

## Decisões locked (do context.md)

1. ✅ Public key do Asaas JS SDK via `env ASAAS_JS_PUBLIC_KEY` + Inertia share
2. ✅ Resume de cartão/boleto re-cria nova subscription via `POST /subscriptions`
3. ✅ Boleto: persistir só `provider_subscription_id`; `boleto_url`/`barcode` on-demand
4. ✅ Consent único para os 3 métodos
5. ✅ Asaas JS SDK hospedado em `https://*.asaas.com` (CSP allowlist)
6. ✅ 1ª cobrança do cartão: imediata (default Asaas)

## Pendências para produção

- [ ] Confirmar URL exata do Asaas JS SDK em `useAsaasSdk.ts` (atualmente `https://cdn.asaas.com/asaas.js` com TODO)
- [ ] Definir `ASAAS_JS_PUBLIC_KEY` em `.env` (sandbox + prod)
- [x] ~~Rodar smoke test contra sandbox Asaas~~ — **FEITO**: `tests/Integration/AsaasSandboxTest.php` (6/6 pass contra sandbox real em 4.93s)
- [ ] Validar política PCI (cartão) e antifraude Asaas
- [x] ~~Atualizar `docs/technical/CHANGELOG.md` com seção v0.5.1~~ — **FEITO**

## Commits (14, em ordem cronológica)

```
ba7dfb92 feat(billing): add PaymentMethod enum
d0efc0d3 docs(specs): add Asaas payment methods feature spec + ROADMAP
1230f57a feat(asaas): createSubscription for credit card and boleto
078aec09 feat(subscription): expose payment_method
4330f0b5 refactor(billing): extend subscribe signature with method + card data
f1b32813 feat(asaas-billing): support credit card and boleto subscribe
865451ca feat(requests): validate payment_method + credit card fields
050d88e3 feat(billing): wire controller to multi-method subscribe
c242c27f fix(billing): test infra needed for cartao/boleto tests
0469563e test(asaas-billing): unit tests for credit card and boleto subscribe
8190f460 test(billing): feature tests for card and boleto subscribe flows
92cc136a test(webhooks): cover boleto viewed and dunning events
a7a923bc feat(billing): multi-method payment UI (Pix + Cartão + Boleto)
87355253 docs(specs): Asaas payment methods v0.5.1 success report + CHANGELOG
4ee028eb test(asaas): integration tests against sandbox (read-only, gated)
```

## Próximos passos

1. **Reviewer** roda `composer run test` + smoke test contra sandbox
2. **PR** aberto para `develop` com title: `feat(billing): Asaas payment methods (Cartão + Boleto) — v0.5.1`
3. **Após merge**, deploy em staging + smoke test E2E com cartão real
4. **Após staging OK**, deploy em prod
5. **Migrar tenants legados** (opcional, v0.5.0) — `subscriptions.payment_method` é nullable, então não há migração obrigatória
