# PRD — Pacotes de Serviços (Service Packages)

## Overview

Pacotes de Serviços é um módulo que permite ao salão vender conjuntos de sessões pré-pagas aos clientes. O cliente compra N sessões por um valor fixo e usa ao longo do tempo, sem expiração. O sistema rastreia sessões restantes e sugere automaticamente o uso de créditos ao agendar ou lançar atendimentos. Apenas administradores podem vender pacotes.

## Goals

- Permitir que administradores vendam pacotes de sessões pré-pagas para fidelizar clientes e garantir receita antecipada.
- Rastrear sessões restantes por cliente de forma automatizada, eliminando planilhas.
- Reduzir friction no uso de pacotes na operação diária com sugestão automática na agenda e lançamentos.
- Fornecer relatório consolidado de pacotes vendidos e sessões em aberto.

## User Stories

### Proprietária do Salão (Admin)

- **As an admin**, I want to create package templates (name, number of sessions, price) so that I can offer predefined bundles to clients.
- **As an admin**, I want to sell a package to a client and record it in the system so that I have a digital record of the transaction.
- **As an admin**, I want to see a consolidated report of packages sold, revenue generated, and open sessions so that I can track the financial health of this product line.
- **As an admin**, I want to view a per-client ledger of all packages purchased and sessions consumed so that I can answer client questions quickly.

### Recepcionista

- **As a receptionist**, I want the system to suggest using a client's available package session when I schedule an appointment so that I do not forget to apply it.
- **As a receptionist**, I want to confirm or skip the package suggestion so that I retain control over how the client pays.
- **As a receptionist**, I want to see a client's remaining sessions when I look up their profile so that I can inform the client.

### Cliente

- **As a client**, I want to know how many sessions I have remaining on my packages so that I can plan my next visit.
- **As a client**, I want my sessions to not expire so that I can use them at my own pace.
- **As a client**, I want to use any service from the salon with my package sessions so that I have flexibility.

## Core Features

### Feature 1: Package Template Management

Administradores criam modelos de pacotes que definem o que está à venda. Cada pacote é definido por:

- **Nome do pacote** (ex: "Pacote Manicure", "Pacote Cabelo + Escova")
- **Quantidade de sessões** (ex: 4 sessões)
- **Preço total do pacote** (ex: R$ 120 — valor fixo, independente do serviço usado)
- **Serviços permitidos**: qualquer serviço do salão (sem restrição de categoria)

Pacotes podem ser ativados ou inativados. Apenas admins criam, editam e excluem modelos de pacote.

### Feature 2: Package Sale (Purchase)

Quando uma admins vende um pacote:

1. Seleciona o cliente existente ou cadastra novo.
2. Seleciona o modelo de pacote desejado.
3. Registra o pagamento (dinheiro, cartão, PIX).
4. Sistema cria um registro de **PackagePurchase** vinculado à cliente com:
   - Cliente, pacote, data da compra
   - Valor pago, sessões totais, sessões restantes (= total)
   - Identificador único para rastreamento

### Feature 3: Package Usage at Scheduling

Quando a recepcionista agenda ou lança um atendimento para uma cliente:

1. Sistema verifica se a cliente tem PackagePurchase com sessões restantes.
2. Se sim, o sistema exibe sugestão visual: "Cliente tem 2 sessões restantes do Pacote Manicure. Usar?"
3. A recepcionista confirma ou recusa.
4. Se confirmada: uma sessão é deduzida do PackagePurchase (sessões restantes - 1) e o lançamento é registrado como "pago via pacote" (sem valor monetário no caixa).
5. Se recusada: lançamento segue fluxo normal (dinheiro/cartão/PIX).

### Feature 4: Package Ledger per Client

Na tela de perfil do cliente, uma seção "Pacotes" exibe:

- Lista de pacotes comprados com data de compra
- Sessões totais, usadas e restantes
- Status: ativo, todas as sessões usadas

### Feature 5: Consolidated Package Report (Phase 2)

Relatório mensal/anual para admins:

- Total de pacotes vendidos por período
- Receita gerada por pacotes
- Sessões em aberto (remaining)
- Pacotes com todas as sessões utilizadas

## User Experience

### Admin Flow: Create and Sell a Package

1. Admin acessa o módulo de Pacotes.
2. Cria modelo de pacote (nome, sessões, preço).
3. Acessa tela de clientes, seleciona uma cliente.
4. Clica em "Vender Pacote", seleciona o modelo, confirma pagamento.
5. Sistema registra a venda e exibe sessão restante no perfil da cliente.

### Receptionist Flow: Daily Operation with Package

1. Recepcionista agenda atendimento para cliente (Appointments ou DailyEntries).
2. Ao selecionar a cliente, sistema detecta sessão disponível.
3. Modal sugere: "Usar 1 sessão do Pacote Manicure (2 restantes)?"
4. Se sim: atendimento registrado sem valor monetário, sessão deduzida.
5. Se não: fluxo normal de pagamento.

### Client Flow: Checking Package Status

1. Na agenda, recepcionista ou cliente consultam perfil.
2. Seção Pacotes mostra extrato simples.

## High-Level Technical Constraints

- Pacotes devem funcionar com a infraestrutura multi-tenant existente (organization_id).
- Uso de pacote deve ser compatível com abertura/fechamento de caixa: atendimentos pagos via pacote não afetam expected_amount do caixa (já foram "pagos" na venda do pacote).
- Sessões de pacote devem persistir indefinidamente (sem expiração automática).
- Sistema deve detectar e sugerir pacote na agenda e nos lançamentos diários.

## Non-Goals (Out of Scope)

- Expiração automática de pacotes
- Pacotes vinculados a serviço ou categoria específica (MVP: qualquer serviço)
- Transferência de sessões entre clientes
- Gift cards (créditos em R$)
- Memberships (assinaturas recorrentes)
- Relatório consolidado de pacotes (Phase 2)
- Notificações por e-mail/SMS quando sessões estão acabando
- Pacotes recorrentes / renovação automática

## Phased Rollout Plan

### MVP (Phase 1)

- Modelo de pacote: CRUD por admin (nome, sessões, preço)
- Venda de pacote: registro de compra vinculado a cliente
- Uso na agenda: sugestão automática na criação de agendamento
- Uso no lançamento diário: sugestão automática ao lançar DailyServiceEntry
- Extrato por cliente: sessões totais, usadas, restantes
- Estado do caixa: pacote não impacta expected_amount

### Phase 2

- Relatório consolidado de pacotes (vendidos, receita, em aberto)
- Uso na agenda semanal (além de daily entries)
- Notificação de sessões baixas (e.g., 1 sessão restante)

## Success Metrics

- Número de pacotes vendidos por mês nos primeiros 3 meses.
- Taxa de utilização: sessões usadas / sessões totais vendidas.
- Tempo médio para registrar uso de pacote na agenda (meta: < 10 segundos adicionais).
- Taxa de aceitação da sugestão automática: > 60% das sugestões aceitas.
- Redução de erros manuais: zero erros de contagem de sessões reportados no primeiro mês.

## Risks and Mitigations

- **Risco: baixa adoção pelos recepcionistas** — Mitigação: sugestão clara e confirmação fácil. Treinamento de 5 minutos na implantação.
- **Risco: admin cria pacote com preço inconsistente** (e.g., 4 sessões = R$ 100 quando cada sessão custa R$ 40) — Mitigação: exibir valor por sessão no modelo para facilitar decisão.
- **Risco: recepcionista se confunde com múltiplos pacotes por cliente** — Mitigação: sugerir o pacote com mais sessões restantes primeiro. Prioridade: FIFO.

## Architecture Decision Records

- [ADR-001: Pacotes de Serviços Completos](adrs/adr-001.md) — Decisão de implementar módulo completo com rastreamento automatizado de sessões, sugestão automática na agenda e relatórios, em vez de alternativas mais simples.

## Open Questions

- O valor do pacote deve ser registrado como receita no caixa no momento da venda, ou apenas quando as sessões são usadas? (Recomendação: receita no momento da venda — já está pago.)
- O admin pode vender mais sessões para um cliente que já tem pacote ativo do mesmo tipo? (Recomendação: sim, sessões acumulam.)
- Deve haver um limite máximo de sessões restantes por pacote por cliente? (Recomendação: não no MVP.)
- Pacote com todas as sessões usadas deve ser arquivado automaticamente ou ficar visível no histórico? (Recomendação: ficar visível com status "concluído".)
