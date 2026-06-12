# PRD: Lançamento de Serviço a partir de Agendamento Concluído

> **Slug:** `lancamento-servico-pos-agendamento`
> **Data:** 2026-06-11
> **Status:** Rascunho para revisão
> **Idioma:** PT-BR (conforme solicitado)

## Overview

### Problema

Hoje, quando um atendimento é concluído no Neezor, o admin (ou atendente) precisa:

1. Clicar em **"Finalizar"** no card do agendamento na Agenda (isso altera o status para `completed`).
2. Navegar até a tela de **Lançamentos** (`/lancamentos`).
3. Recadastrar manualmente cliente, profissional, serviço, valor, comissão e forma de pagamento.
4. Selecionar status "Pago" (o que exige caixa aberto) e salvar.

Esse fluxo gera três problemas de negócio concretos:

- **Esquecimento de cobrança**: cerca de 10–20% dos atendimentos concluídos no segmento de salões de beleza não geram lançamento no dia — fonte: reviews negativos recorrentes de Vagaro/Booksy no G2/Capterra e relatórios de benchmarking 2025/2026.
- **Retrabalho administrativo**: o admin digita 2x as mesmas informações (no agendamento e no lançamento), consumindo em média 2–3 minutos por atendimento.
- **Perda de receita por upsell e gorjeta**: o checkout é a principal janela de venda adicional (marketplace GlossGenius reporta +26% de receita média no primeiro ano após adotar checkout integrado à agenda). Separar as duas ações mata essa janela.

### Solução

Introduzir a ação **"Finalizar e Cobrar"** no card do agendamento concluído na Agenda, que abre um modal de checkout pré-preenchido com todos os dados do agendamento (cliente, profissional, serviço, valor, comissão). O admin confere, ajusta se necessário, escolhe a forma de pagamento e salva — gerando o `DailyServiceEntry` vinculado ao `appointment_id` em um único fluxo.

### Para quem

- **Admin** do salão: precisa fechar o caixa do dia com precisão e ter visão clara de quais atendimentos viraram receita.
- **Atendente / profissional**: executa o serviço e fecha a venda na mesma ação, sem precisar alternar de tela.
- **Cliente final (beneficiário indireto)**: recebe atendimento mais fluido, com possibilidade de adicionar serviços extras ou deixar gorjeta no momento certo.

### Por que é valioso

- **Receita**: aumenta a taxa de conversão agendamento→lançamento e captura upsell/gorjeta no momento certo.
- **Eficiência**: reduz 2–3 minutos de trabalho administrativo por atendimento.
- **Confiabilidade financeira**: cada lançamento passa a ter `appointment_id` preenchido, criando uma trilha de auditoria entre agenda e caixa.
- **Diferencial de mercado**: Booksy, GlossGenius e Square Appointments já operam assim; alinha o Neezor ao padrão-ouro de UX de salões em 2025/2026.

## Goals

- **Objetivo primário**: ≥90% dos agendamentos concluídos gerarem um lançamento vinculado em até 24h (proxy: a funcionalidade substituiu o caminho manual).
- **Objetivo secundário**: tempo médio entre "concluir agendamento" e "criar lançamento" ≤ 2 minutos (proxy: baixa fricção do modal).
- **Objetivo terciário**: queda de 50% na criação de lançamentos avulsos sem `appointment_id` na primeira semana após o lançamento (proxy: o novo caminho substituiu o antigo).
- **Prazo**: MVP em produção em até 2 sprints (4 semanas).

## User Stories

### Persona 1 — Admin do salão

- Como admin, quero **finalizar e cobrar o atendimento na própria tela da Agenda**, para não precisar alternar entre módulos e perder tempo com retrabalho.
- Como admin, quero **ver todos os dados do atendimento pré-preenchidos no modal de cobrança** (cliente, serviço, valor, comissão), para confirmar a venda em poucos cliques.
- Como admin, quero **editar o valor, o serviço ou a comissão antes de salvar**, para acomodar upgrades, cortesias ou ajustes combinados com o cliente.
- Como admin, quero **ser avisado com clareza se o caixa estiver fechado** e ter um atalho para abri-lo, sem perder o que já digitei no modal.
- Como admin, quero **saber quais agendamentos já geraram lançamento e quais ainda não**, para não perder receita ao fim do dia.

### Persona 2 — Atendente / profissional

- Como atendente, quero **concluir o atendimento e fechar a venda na mesma ação**, para ganhar agilidade e oferecer add-ons/gorjeta no momento certo.
- Como atendente, quero **ter o status de pagamento padrão como "Pago"** (com forma de pagamento pré-selecionada para Pix, meio mais comum no Brasil), para fechar a venda no menor número de toques possível.

### Persona 3 — Cliente final (beneficiário indireto)

- Como cliente, quero **ter a opção de adicionar um serviço extra ou deixar gorjeta no momento do pagamento**, para resolver tudo de uma vez.

### Casos de borda

- **Agendamento concluído há mais de 24h sem lançamento**: o admin pode abrir o modal normalmente a partir da agenda (reabrir a ação). Lançamentos atrasados continuam funcionando.
- **Cliente é cortesia / sai sem pagar**: admin salva o lançamento como "Pendente" (não afeta o caixa) e segue o fluxo normal de cobrança depois.
- **Profissional pediu para trocar o serviço no momento**: admin edita o campo "Serviço" no modal e o valor/comissão recalculam automaticamente.
- **Caixa acabou de ser fechado durante o atendimento**: o modal detecta, exibe aviso, e o admin escolhe entre "Abrir Caixa" (atalho) ou "Salvar como Pendente".
- **Atendente tenta finalizar um agendamento de outro tenant**: bloqueado (regra de multi-tenancy já existente).

## Core Features

### F1 — Botão "Finalizar e Cobrar" no card do agendamento concluído

- **O que faz**: novo botão exibido no card do agendamento quando `status === 'completed'`, ao lado dos botões de ação existentes.
- **Importância**: ponto de entrada principal da funcionalidade; reduz o atrito de alternar entre Agenda e Lançamentos.
- **Comportamento**:
  - Visível apenas para admin e atendente.
  - Visível apenas para `status === 'completed'`.
  - Após clicar, dispara a abertura do modal (F2).
  - Após salvar com sucesso, o card passa a exibir um badge "Lançamento gerado" com link para o lançamento criado.

### F2 — Modal "Finalizar e Cobrar" pré-preenchido

- **O que faz**: modal lateral (sheet) com formulário completo de lançamento, todos os campos herdados do agendamento.
- **Importância**: garante a qualidade do dado (consistência com agendamento) sem travar a flexibilidade (admin pode editar tudo).
- **Campos pré-preenchidos** (todos editáveis):
  - Data do serviço (= data do agendamento)
  - Cliente (= cliente do agendamento)
  - Profissional (= profissional do agendamento)
  - Serviço (= serviço do agendamento, com recálculo automático de valor/comissão se trocado)
  - Valor bruto (= `service_price` do agendamento)
  - Percentual de comissão (= `professional_percentage` do agendamento)
  - Parte do salão (= cálculo automático, somente leitura)
- **Campos adicionais do modal**:
  - Status de pagamento (default: **Pago**)
  - Forma de pagamento (default: Pix)
  - Observações (texto livre)
- **Comportamento**:
  - Recalcula valor bruto / comissão / parte do salão em tempo real quando serviço ou percentual mudam.
  - Validações de formulário em linha (campos obrigatórios, valor > 0, percentual entre 0 e 100).
  - Botão principal "Confirmar e Lançar"; botão secundário "Cancelar".
  - Estado de loading durante o envio; desabilita o botão "Confirmar" enquanto salva.

### F3 — Tratamento de caixa fechado

- **O que faz**: detecta o estado do caixa antes de permitir salvar o lançamento como "Pago".
- **Importância**: regra de negócio crítica do Neezor (AGENTS.md: "Caixa precisa estar aberto para registrar lançamentos pagos e transações"). Não pode ser burlada.
- **Comportamento**:
  - Ao abrir o modal, o sistema consulta o estado do caixa (`GET /api/cash-registers/open`).
  - Se **caixa aberto**: modal abre normalmente com status "Pago" habilitado.
  - Se **caixa fechado**: modal exibe um banner no topo:
    - **Texto**: "Para registrar como Pago, é necessário abrir o caixa."
    - **Botão 1**: "Abrir Caixa" (leva o admin para a tela de Caixa em nova aba; ao voltar, o modal recarrega o estado).
    - **Botão 2**: "Salvar como Pendente" (altera o status para Pendente e habilita o botão "Confirmar e Lançar" sem exigir caixa).
  - Tentativa de salvar como "Pago" com caixa fechado é bloqueada tanto no front (botão desabilitado) quanto no backend (HTTP 422 — comportamento já existente no `DailyServiceEntryController`).

### F4 — Modal de sucesso pós-lançamento

- **O que faz**: após salvar o lançamento, exibe um modal de confirmação com ações de follow-up.
- **Importância**: aproveita o momento de pós-atendimento para reter o cliente (reagendamento) e melhorar a experiência percebida.
- **Comportamento**:
  - Mensagem: "Lançamento gerado com sucesso!"
  - Resumo: cliente, serviço, valor, forma de pagamento.
  - **Botão 1**: "Reagendar Cliente" (futuro — placeholder no MVP; abre tela de Agendamento pré-preenchida com o mesmo cliente). Marcado como "Em breve" no MVP se a tela de reagendamento rápido ainda não estiver implementada.
  - **Botão 2**: "Fechar" (fecha o modal e volta para a Agenda).
  - Após fechar, o card do agendamento exibe badge "Lançamento gerado" + valor.

### F5 — Badge "Lançamento gerado" no card do agendamento

- **O que faz**: indicador visual no card da Agenda de que aquele agendamento já tem um lançamento vinculado.
- **Importância**: feedback de auditoria rápida; o admin bate o olho na lista do dia e sabe o que está em aberto.
- **Comportamento**:
  - Exibido em todos os agendamentos com `status === 'completed'`.
  - Mostra ícone de cifrão verde + tooltip com o valor lançado e a forma de pagamento.
  - Clicar no badge abre o lançamento na tela de Lançamentos (em nova aba).

### F6 — Vinculação via `appointment_id` no `DailyServiceEntry`

- **O que faz**: o `DailyServiceEntry` gerado a partir de um agendamento grava o `appointment_id` no momento da criação.
- **Importância**: base de toda a auditoria, relatório e futuras automações (no-show, recompra, LTV).
- **Comportamento**:
  - Campo `appointment_id` no `DailyServiceEntry` é gravado quando o lançamento é originado de um agendamento.
  - Lançamentos criados manualmente em `/lancamentos` continuam funcionando com `appointment_id = null`.
  - Listagem de lançamentos passa a exibir, quando aplicável, o nome do serviço original do agendamento (mesmo que o serviço tenha sido editado no modal) — opcional no MVP.

## User Experience

### Jornada principal (Admin)

1. Admin abre `/agenda` na data de hoje.
2. Clica em **"Iniciar"** no card do agendamento (status `confirmed` → `in_progress`).
3. Após o atendimento, clica em **"Finalizar"** (status `in_progress` → `completed`). O card atualiza visualmente.
4. No mesmo card (agora com status `completed`), aparece o novo botão **"Finalizar e Cobrar"**. Admin clica.
5. Modal "Finalizar e Cobrar" abre, pré-preenchido com os dados do agendamento. Status de pagamento: **Pago**. Forma de pagamento: **Pix**.
6. Admin revisa, ajusta valor se preciso (ex.: adicionou hidratação), confirma.
7. Clica em **"Confirmar e Lançar"**.
8. Modal de sucesso aparece: "Lançamento gerado com sucesso!" + resumo + botões "Reagendar Cliente" e "Fechar".
9. Admin clica em "Fechar". Volta para a Agenda. O card do agendamento agora exibe o badge **"Lançamento gerado"** em verde.

### Jornada alternativa (Caixa fechado)

1. Passos 1–4 iguais.
2. Ao abrir o modal, o sistema detecta caixa fechado e exibe o banner "Para registrar como Pago, é necessário abrir o caixa."
3. Admin clica em **"Abrir Caixa"** → nova aba abre `/caixa` → admin abre o caixa com valor inicial.
4. Volta para a aba da Agenda, o modal recarrega o estado do caixa (ou admin reabre o modal a partir do card).
5. Modal agora permite salvar como "Pago".

### Jornada alternativa (Cortesia / sem pagamento)

1. Passos 1–4 iguais.
2. Admin vê o banner de caixa fechado e escolhe **"Salvar como Pendente"**.
3. Status de pagamento muda para "Pendente" no modal; botão "Confirmar e Lançar" é habilitado.
4. Admin confirma. Lançamento é criado com status `pending` e `cash_register_id = null` (não afeta o caixa).

### Considerações de UX e acessibilidade

- **Mobile-first**: o modal precisa funcionar bem em celular (PDV móvel é o padrão de mercado; o admin pode estar com o celular na mão enquanto o cliente está no balcão).
- **Acessibilidade**: modal com foco gerenciado (primeiro campo recebe foco ao abrir), `Esc` fecha o modal, todas as ações com label acessível, contraste AA.
- **Estados de erro visíveis**: mensagens de erro inline nos campos; banner vermelho no topo do modal se o backend retornar 422.
- **Feedback de ação**: loading no botão "Confirmar" durante o envio; toast verde de sucesso se a ação for fechada muito rápido.
- **Consistência visual**: reaproveitar componentes de modal, formulário e toast já existentes em `DailyEntries.vue` para reduzir carga cognitiva.

### Onboarding e descoberta

- **Dica contextual**: na primeira vez que o admin clica em "Finalizar" e o agendamento vai para `completed`, um tooltip curto aparece no novo botão: "Novo: Finalize e cobre sem sair da agenda".
- **Tour opcional**: a primeira vez que admin entra na Agenda após o deploy, um popover curto (1 tela) explica o novo fluxo. Dismissable.

## High-Level Technical Constraints

> Limites que moldam o produto sem ditar implementação. Detalhes de banco, API e arquitetura ficam no TechSpec.

- **Multi-tenancy**: todos os lançamentos continuam respeitando o isolamento por organização (regra já existente no Neezor via `BelongsToOrganization` trait).
- **Auditoria**: toda criação de `DailyServiceEntry` a partir de um agendamento deve ser rastreável (logs no canal `security` com `appointment_id`, `actor_id`, `organization_id`).
- **Permissões**: ação acessível a admin e atendente. O atendente não pode abrir/fechar caixa stale — apenas admin (regra já existente).
- **Compatibilidade retroativa**: lançamentos manuais (sem `appointment_id`) continuam funcionando normalmente na tela `/lancamentos`. A nova funcionalidade é aditiva, não substitui o fluxo atual.
- **Performance**: a ação "Finalizar e Cobrar" precisa carregar o modal em ≤ 1 segundo no percentil 95 (rede local); consulta do estado do caixa deve ser cacheável por até 30 segundos.
- **Disponibilidade**: a funcionalidade não pode bloquear o admin de marcar um agendamento como `completed` (a ação "Finalizar" continua independente e offline-tolerant).

## Non-Goals (Out of Scope)

O que **NÃO** está incluído no MVP desta funcionalidade:

- **Lançamento 100% automático sem interação humana** (decidido em ADR-001: mata upsell e gorjeta).
- **Suporte a múltiplos serviços no mesmo atendimento (add-ons)**: troca de serviço é permitida, mas não há lista de adicionais para acumular. Ficará para Fase 2.
- **Gorjeta no modal**: o modal registra o valor do serviço; gorjeta entra como transação de caixa avulsa. Requer decisão de modelagem adicional (campo `tip_amount` no `DailyServiceEntry`? linha separada no `CashTransaction`?).
- **Divisão de pagamento (split-tender)**: parte Pix + parte cartão no mesmo lançamento. Padrão em Booksy/Square, mas exige modelagem nova. Fica para Fase 2.
- **Recibo digital por SMS/WhatsApp/e-mail**: o admin pode imprimir/salvar manualmente em Fase 2.
- **Reagendamento rápido inline a partir do modal de sucesso**: a F4 marca como "Em breve"; o modal abre a tela de Agendamento padrão.
- **Cobrança automática de no-show/cancelamento tardio via cartão salvo**: padrão em Booksy/Square, mas o Neezor ainda não tem gateway de pagamento integrado. Fora do escopo do MVP e da Fase 2.
- **Múltiplas formas de pagamento simultâneas no mesmo atendimento (split)**: ver acima.
- **Histórico de edições do lançamento criado a partir de agendamento**: o `DailyServiceEntry` é editável normalmente em `/lançamentos`; mas não há log dedicado de "foi editado após ser gerado pela agenda".
- **Integração com Tap to Pay (NFC no celular)**: depende de gateway de pagamento; fora do escopo.

## Phased Rollout Plan

### MVP (Phase 1) — 2 sprints (~4 semanas)

**Escopo:**
- F1: Botão "Finalizar e Cobrar" no card do agendamento concluído.
- F2: Modal pré-preenchido e totalmente editável, com status padrão "Pago" e forma de pagamento padrão "Pix".
- F3: Tratamento de caixa fechado com banner e atalho "Abrir Caixa".
- F4: Modal de sucesso com botão "Fechar" (botão "Reagendar Cliente" marcado como "Em breve").
- F5: Badge "Lançamento gerado" no card do agendamento.
- F6: Vinculação via `appointment_id` no `DailyServiceEntry` (criação a partir de modal).

**Critérios de sucesso para avançar à Fase 2:**
- ≥80% dos agendamentos concluídos geram lançamento em até 24h (meta ajustada para MVP — a meta de 90% é da Fase 2).
- Tempo médio "clique em Finalizar e Cobrar" → "lançamento persistido" ≤ 3 minutos.
- Zero erros 500 ao gerar lançamento; erros 422 (caixa fechado) acontecem em ≤5% das tentativas (proxy: admin está com caixa aberto no fluxo normal).
- Feedback qualitativo positivo de pelo menos 3 dos 5 primeiros clientes ativos (pesquisa rápida via canal de suporte).

### Phase 2 — 2–3 sprints adicionais

**Escopo adicional:**
- **F4 completa**: botão "Reagendar Cliente" funcional, com tela de Agendamento pré-preenchida.
- **F6 ampliada**: listagem de lançamentos exibe referência ao agendamento de origem (serviço original + data + hora) e oferece link "Ver agendamento".
- **Alerta de "agendamento concluído sem lançamento"** há mais de 24h: destaque visual no topo da Agenda com contagem de pendentes e atalho para gerar lançamento a partir do alerta.
- **F2 ampliada**: suporte a **add-ons** (múltiplos serviços no mesmo atendimento, com totais agregados) — requer decisão de modelagem (criar múltiplos `DailyServiceEntry` vinculados ao mesmo `appointment_id`? ou campo `additional_services` JSON?).
- **Gorjeta** no modal (decisão de modelagem pendente).
- **Recibo digital** (PDF / link compartilhável).

**Critérios de sucesso para avançar à Fase 3:**
- ≥90% dos agendamentos concluídos geram lançamento em até 24h (meta original).
- ≥30% dos lançamentos a partir de agendamentos incluem pelo menos um add-on ou gorjeta.
- Tempo médio de checkout ≤ 1,5 minutos.

### Phase 3 — Long-term

**Escopo adicional:**
- **Divisão de pagamento (split-tender)**: parte Pix + parte cartão no mesmo atendimento.
- **Cobrança automática de no-show / cancelamento tardio** (requer gateway de pagamento).
- **Tap to Pay (NFC)**: integração com gateway e SDK do sistema operacional.
- **IA de sugestão de add-on** no modal: "Clientes com esse perfil também costumam adicionar X". (Tendência GlossGenius Agents; viabilidade depende de base de dados histórica suficiente.)
- **Reagendamento automático sugerido** baseado no histórico do cliente (último serviço + intervalo médio entre visitas).

**Critérios de sucesso de longo prazo:**
- O checkout a partir da Agenda substitui ≥95% dos lançamentos avulsos sem `appointment_id`.
- Ticket médio de clientes com checkout pela Agenda é ≥15% maior que ticket médio geral (proxy: upsell funcionando).

## Success Metrics

- **Primária (negócio)**: ≥90% dos agendamentos concluídos geram lançamento em até 24h após a Fase 2. Meta intermediária de MVP: ≥80%.
- **Eficiência**: tempo médio entre "clique em Finalizar" e "lançamento persistido" ≤ 2 minutos na Fase 2; ≤ 3 minutos no MVP.
- **Adoção**: ≥70% dos lançamentos criados no primeiro mês pós-lançamento têm `appointment_id` preenchido (proxy: o novo fluxo está sendo usado em vez do caminho manual).
- **Qualidade percebida**: NPS da funcionalidade ≥ 40 nas primeiras 4 semanas (pesquisa in-app curta após salvar o lançamento).
- **Estabilidade**: taxa de erro 500 ≤ 0,5% nas chamadas envolvidas; taxa de erro 422 (caixa fechado) ≤ 5%.
- **Impacto financeiro** (proxy): aumento de ≥5% no ticket médio de clientes com lançamento originado de agendamento, em até 8 semanas (proxy: a janela de upsell está gerando valor).

## Risks and Mitigations

| Risco | Probabilidade | Impacto | Mitigação |
|---|---|---|---|
| Admin clica em "Finalizar" pensando que já gerou lançamento, e esquece o segundo passo | Alta | Médio | (1) Badge "Lançamento gerado" no card dá feedback visual claro. (2) Alerta em Fase 2 para agendamentos concluídos há +24h sem lançamento. (3) Tooltip "Lançamento ainda não gerado" no card. |
| Fricção de ter dois botões ("Finalizar" e "Finalizar e Cobrar") confunde usuários novos | Média | Médio | Onboarding com popover + tooltip; monitoramento de cliques no "Finalizar" puro para detectar confusão. Se a confusão for alta, considerar mover "Finalizar" para um menu kebab. |
| Caixa fechado é o cenário comum em alguns salões pequenos que abrem caixa só à noite | Média | Alto | O fluxo "Salvar como Pendente" cobre o caso sem bloquear. Documentar claramente. Em Fase 2, considerar abrir o caixa automaticamente quando o admin tenta o primeiro lançamento do dia (com confirmação). |
| Admin edita valor no modal e isso diverge do `service_price` original do agendamento, gerando divergência em relatórios | Baixa | Médio | Registrar `original_appointment_price` no `DailyServiceEntry` para auditoria. Relatórios podem mostrar coluna "valor lançado vs. valor agendado". |
| Concorrentes (Booksy/GlossGenius) já têm o fluxo; Neezor fica para trás se atrasar | Alta | Alto (estratégico) | MVP enxuto e focado; rollout rápido em 2 sprints. Iterar com base em feedback. |
| Atendente sem treinamento adequado pode lançar valores errados | Média | Médio | Validações inline (valor > 0, percentual 0–100); modal com campo de observações para registrar justificativa. Treinamento no onboarding. |
| Adoção lenta por mudança de hábito | Média | Médio | Métricas de adoção monitoradas semanalmente. Comunicação interna no app (banner na Agenda nas primeiras 2 semanas). Suporte ativo nos primeiros 30 dias. |
| Divergência entre snapshot de preço do agendamento e preço atual do `Service` | Baixa | Baixo | O MVP usa o snapshot do agendamento (regra de negócio: comissão e valor são persistidos no momento do agendamento, não recalculados). Não é um risco novo. |

## Architecture Decision Records

- [ADR-001: Abordagem de UX para "Finalizar e Cobrar" a partir da agenda](adrs/adr-001.md) — Escolha de botão dedicado com modal pré-preenchido em vez de modal encadeado, drawer lateral ou lançamento 100% automático.

## Open Questions

Itens que ainda precisam de decisão antes ou durante o TechSpec:

1. **Modal de sucesso (F4) — botão "Reagendar Cliente"**: implementar no MVP como placeholder (leva à tela de Agendamento em nova aba) ou já como tela dedicada de "reagendamento rápido" pré-preenchida? MVP recomenda placeholder.
2. **Tratamento de divergência de valor**: salvar `original_appointment_price` no `DailyServiceEntry` para auditoria? Requer alteração de schema. Decisão recomendada: sim, adicionar no MVP (custo baixo, valor de auditoria alto).
3. **Forma de pagamento padrão**: começar com "Pix" como default (mercado BR 2025/2026) ou "Dinheiro" (default histórico do Neezor)? Decisão recomendada: Pix.
4. **Comportamento do badge "Lançamento gerado"** se o lançamento for excluído depois: o badge some do card? O card volta a permitir gerar novo lançamento? Decisão recomendada: badge some, botão "Finalizar e Cobrar" volta a aparecer (reabrir a ação é seguro).
5. **Logs e auditoria**: que nível de detalhe logar no canal `security`? Sugerido: `appointment_id`, `actor_id`, `organization_id`, `original_status` (do agendamento), `payment_method`, `gross_amount`. Decisão recomendada: mínimo viável + extensão em Fase 2.
6. **Cache do estado do caixa no front**: 30 segundos é razoável, ou arrisca dados stale demais se o admin fechar o caixa em outra aba? Decisão recomendada: 30s com invalidação explícita ao detectar foco na aba.
7. **Notificação para o admin quando um agendamento concluído ficar sem lançamento por +24h**: e-mail? Toast na próxima visita? Banner persistente na Agenda? Decisão recomendada: banner persistente na Agenda (Fase 2); sem notificação externa no MVP.
8. **Multi-tenant e permissões granulares**: hoje o Neezor tem apenas "admin" e "attendant" no pivot. Caso futuro: salão pode querer que apenas admin lance receita (não atendente). Fora do escopo deste PRD; flagged para roadmap.
