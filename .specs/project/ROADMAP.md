# Roadmap

> Features planejadas, priorizadas e com status. Roadmap macro; o plano detalhado de cada feature vive em `.specs/features/<feature>/tasks.md`.

## Status legend
- 🔵 **Planned** — spec escrita, ainda não implementada
- 🟡 **In Progress** — implementação em curso
- 🟢 **Shipped** — mergeada e em produção
- ⚫ **Cancelled** — substituída por outra abordagem

---

## v0.3.0 — Multi-tenancy & Super-admin 🟢

Já em produção. Detalhes em `docs/technical/SUPER_ADMIN_SETUP.md`.

## v0.4.0 — Multi-Session Appointments 🟡 (em curso)

Refatoração do módulo de Pacotes. Ver spec em `.specs/features/multi-session-appointments/spec.md`.

- Remover `ServicePackage*` (3 models, 3 controllers, 4 requests, 2 policies, 1 service, 1 page Vue)
- Sessões múltiplas nativas em `appointments.series_id`
- Pré-agendamento a 7 dias de diferença
- Indicador `2/4` na agenda
- Apenas 1ª sessão gera lançamento, com valor total

## v0.5.0 — Asaas Billing (Pix Automático) 🟢

Shipped em 2026-07-01. Provider Asaas, webhooks, reconciliação, console super-admin. Ver `docs/technical/CHANGELOG.md` [0.5.0].

## v0.5.1 — Asaas payment methods (Cartão + Boleto) 🔵

Especificado, não implementado. Ver `.specs/features/asaas-payment-methods/{spec,design,tasks}.md`.

- Estende `BillingProvider::subscribe` com enum `PaymentMethod` (`pix_automatico|cartao|boleto`)
- Cartão recorrente tokenizado via Asaas JS SDK (PCI-lean)
- Boleto recorrente com vencimento
- Compat 100% com Pix Automático (v0.5.0); Manual tenant continua 422
- Branch: `feature/asaas-payment-methods` a partir de `develop`

## v0.5.2 — Asaas integration hardening 🟢

Shipped em 2026-07-20. Fechou 8 gaps encontrados em revisão da integração Asaas: cobertura de
sandbox para fluxos de escrita, drift de preço em `changePlan()`, `resume()` com cartão, matriz de
idempotência do webhook, teste de rate-limit, confirmação do mecanismo de auth do webhook, e
remoção do SDK JS de cartão fictício (a Asaas nunca teve tokenização client-side — ver
`.specs/project/STATE.md` B-001). Ver `.specs/features/asaas-integration-hardening/{spec,tasks}.md`
e `docs/technical/CHANGELOG.md` [0.5.2].

## Backlog

### v0.5.3+ — Cash flow polish
- Sangria/Suprimento no caixa (já existe, melhorar UX)
- Relatórios PDF
- Dashboard de performance por profissional

### v0.6.0 — Customer engagement
- Notificações WhatsApp (lembrete 24h antes)
- Programa de fidelidade (pontos)
- Histórico do cliente consolidado

### v1.0.0 — Polish & scale
- Real-time (Laravel Reverb) para agenda partilhada
- E-mails transacionais (Resend)
- API pública para integrações

## Cross-cutting

- **Segurança**: Hardening contínuo (CSP, rate limiting, audit log)
- **Performance**: N+1 queries, índices, cache
- **Acessibilidade**: A11y nas UIs Vue (ARIA, focus management)
- **LGPD**: Consentimento, export de dados, anonimização
