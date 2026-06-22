# Project: Neezor

> Contexto de alto nível para o projeto Neezor (SaaS de gestão para salões de beleza).
> Stack e convenções detalhadas estão em `AGENTS.md` na raiz. Este documento captura
> apenas visão, objetivos e roadmap macro.

## Vision

Plataforma SaaS multi-tenant para salões de beleza (cabeleireiros, manicures, estéticas,
barbearias). Substitui cadernos + Excel + WhatsApp por uma agenda + lançamentos + caixa +
relatórios centralizados, com isolamento por organização.

## Goals (com outcomes mensuráveis)

- **Adoção**: Salão consegue registar um atendimento em < 60s (cliente → serviço → profissional → valor)
- **Caixa fechado ao fim do dia**: Salão fecha o caixa com `expected_amount` correto
- **Multi-tenant isolado**: Salão A nunca vê dados do Salão B (verificado por testes + ADR-002)
- **Refatoração incremental**: Módulos podem ser substituídos sem migração de dados do utilizador (ver MSESS-ADR-005)

## Architectural Pillars

1. **Multi-tenancy first**: `organization_id` em todas as tabelas de negócio (NÃO `user_id`).
2. **Snapshot de preço no agendamento**: `appointments.service_price` guarda o preço no momento da criação.
3. **Comissão persistida**: `appointments.professional_amount` e `salon_amount` calculados no momento da criação.
4. **Caixa como gate**: Lançamentos pagos exigem caixa aberto; lançamentos pendentes não.
5. **Soft delete**: Entidades de negócio usam `SoftDeletes` para auditoria.

## Out of Scope (decidido em ADRs anteriores)

- Real-time (Laravel Reverb) — pendente
- E-mails transacionais (Resend) — pendente
- Relatórios em PDF — pendente
- Multi-currency — R$ apenas

## Active Refactors

- **MSESS — Multi-Session Appointments (em curso)**: Substituir módulo "Pacotes" por sessões múltiplas nativas em Appointments. Branch `refactor/pacotes-de-servicos`.

## Deferred Ideas

- Programa de fidelidade (pontos por cliente)
- Notificações WhatsApp (confirmação de agendamento)
- App mobile
- Integração com sistemas fiscais (NF-e)
