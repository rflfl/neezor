# Multi-Session Appointments — Context

**Gathered:** 2026-06-22
**Spec:** `.specs/features/multi-session-appointments/spec.md`
**Status:** Ready for design

---

## Feature Boundary

Substituir o módulo "Pacotes" por sessões múltiplas nativas em `appointments`. Ao criar um agendamento, o utilizador define o número de sessões (N ≥ 1) e o sistema pré-agenda as N datas a 7 dias de intervalo. Apenas a 1ª sessão gera lançamento, com o valor total (N × preço). O módulo de Pacotes é completamente removido.

---

## Implementation Decisions

### 1. Distribuição do valor nos lançamentos

- **Decisão**: Apenas a 1ª sessão gera `daily_service_entry`, com `gross_amount = N × service_price`, marcado como `paid` por defeito.
- **Porquê**: O requisito "valor normalmente pago na 1ª sessão" aponta para pagamento upfront. 1 entrada = 1 transação de caixa = mais limpo. As restantes sessões comparecem na agenda (atendimento) mas não geram receita nova.
- **Consequência**: O frontend não deve mostrar a ação "Finalizar e Cobrar" para sessões com `session_number > 1` (já está pago).
- **Edge case pendente**: Se a 1ª sessão for cancelada, a 2ª passa a ser "efetivamente a 1ª" para fins de geração de lançamento? → **Decisão**: NÃO. A regra é "menor `session_number` da série que ainda não tem lançamento gera". A 1ª sessão cancelada continua sendo session_number=1. Se quiserem lançar, o utilizador cria manualmente. (Mais simples; protege o caixa de dupla cobrança).

### 2. Destino dos dados de pacotes existentes

- **Decisão**: Hard delete de todas as tabelas, colunas e registros.
- **Porquê**: Decisão de produto ("substituir, não coexistir"). O módulo está em produção há pouco tempo e o impacto é considerado aceitável.
- **Consequência**: Migration nova faz o `down()` da migration de packages + adiciona `series_id`. Não há script de migração de dados.
- **Risco**: Se algum cliente usou pacotes em produção, perde o histórico. Comunicar antes do deploy.

### 3. Conflitos ao criar a série

- **Decisão**: Cria todas as N sessões, sinaliza conflitos na resposta (array de `conflicts` com `session_index` e `has_conflict`).
- **Porquê**: Mantém o comportamento atual. Não bloqueia o fluxo — o utilizador reage aos conflitos e reagenda. A UI mostra resumo "4 sessões criadas, 1 com conflito — reagende na agenda".
- **Consequência**: O frontend precisa de UI clara para "ver conflitos e reagendar" (já existe o `saveSummary` com badges amarelas; manter e estender).

### 4. Edição/exclusão de sessões da série

- **Decisão**: Simples, sem cascata.
  - Editar 1 sessão: afeta apenas ela. Outras mantêm data/horário.
  - Excluir 1 sessão: apaga apenas ela. `series_id` permanece nas restantes. Numeração fica com gap (excluir 2ª → fica 1ª, 3ª (era 4ª)).
  - Não é possível alterar N após criar. Para N diferente, criar nova série.
  - Aviso (`seriesRescheduleWarning`) é exibido quando a quebra do intervalo de 7 dias é detectada, mas é não-bloqueante.
- **Porquê**: Mais simples. Cada sessão é uma entidade independente em tudo menos no `series_id`. Reagendamentos pontuais são comuns (cliente falta, remarca). Cascata forçaria o utilizador a reagendar tudo ou nada.

### 5. Schema: como modelar a série

- **Decisão**: Usar UUID `appointments.series_id` (nullable, indexed). Sem tabela auxiliar.
- **Porquê**: Não há metadados próprios da série que precisem de uma tabela (N é derivável de `count(*)`; primeira sessão é derivável de `min(appointment_date)`; `created_by` é o mesmo de todos). UUID permite geração client-side (frontend pode pré-criar o ID) e elimina dependência circular.
- **Consequência**: Para o badge de sessão, calculamos `session_number` em runtime com a mesma lógica atual (ordenação por data + busca de posição).

### 6. Preço no lançamento: snapshot vs derivado

- **Decisão**: `daily_service_entry.gross_amount = N × appointment.service_price` (calculado no momento da criação do entry, usando o `service_price` da 1ª sessão).
- **Porquê**: O `service_price` já é snapshot no appointment. Se o preço do serviço mudar entre sessões, o valor total mantém-se (o cliente já "comprou" aquele valor).
- **Consequência**: Adicionar `series_total_sessions` ao entry para que relatórios possam mostrar "X sessões por Y". Ou derivar via JOIN. **Decisão**: derivar via JOIN (`SELECT count(*) FROM appointments WHERE series_id = X`). Não denormalizar.

### 7. Remoção de UI de Packages

- **Decisão**: 
  - Remover `Pages/Packages.vue` (todo o módulo de gestão de templates e vendas)
  - Remover "Pacotes" do `useNavigation.ts` (menu lateral)
  - Remover seção de pacotes em `Pages/Customer.vue` (que lista `service_package_purchases` do cliente)
  - Remover `packageSuggestion` modal de `Pages/Appointments.vue` e `Pages/DailyEntries.vue`
  - Remover lógica de "Usar sessão de pacote" em `NewAppointmentModal.vue` (substituir por "Múltiplas sessões")

### 8. Remoção de rotas/API de Packages

- **Decisão**: Remover rotas em `routes/api.php`:
  - `GET /service-package-templates` e sub-rotas
  - `GET /service-package-purchases` e sub-rotas
  - `GET /customers/{id}/packages`
  - `POST /customers/{id}/use-package`
  - `POST /appointments` com `auto_schedule: true` + `package_purchase_id` (substituir por `sessions_count`)
- **Consequência**: Web route `/pacotes` também removida em `routes/web.php`.

### 9. Remoção de modelos, services, requests, policies, testes

- **Decisão**: Remover tudo. Ver lista em `design.md §File Removal Plan`.

---

## Agent's Discretion

Áreas onde o agente tem flexibilidade durante implementação:

- **Estratégia de migration**: Pode dividir em 2 migrations (uma para dropar packages, outra para adicionar series_id) ou 1 só. Preferência: 1 só, mais atómico.
- **Test pattern para série**: Pode usar `factory()->count(1)` + `forSeries()` helper ou criar uma factory específica. Preferência: usar `factory()` existente + mutator `withSeries(N)`.
- **Tipo de UUID**: Pode usar `Str::uuid()` (string 36) ou `Str::orderedUuid()` (otimizado para InnoDB). Preferência: `Str::orderedUuid()` (ordem temporal, melhor para índices).
- **Validação de N máximo**: 52 (1 ano) é o razoável. Pode ajustar para mais/menos se achar necessário.
- **Remoção de campos `package_session_used`**: Pode decidir se dropa a coluna ou se mantém como `false` por defeito. Preferência: dropa (não é usado em código novo).
- **Mover `seriesCascadeNote` / `seriesRescheduleWarning`**: Pode refatorar para uma service class ou manter no componente. Preferência: manter inline em `NewAppointmentModal.vue` (já funciona).

---

## Specific References

- **Página de Packages existente** (`resources/js/Pages/Packages.vue`): referência visual de como a UI de "modelos" + "vendas" era apresentada. Vamos aproveitar o **conceito de "preview"** já implementado em `NewAppointmentModal.vue` (`previewSessions` computed) — só precisamos remover a dependência de `package_purchase_id`.
- **`AppointmentCard.vue`**: já tem o badge `N/M` e o badge de conflito. Manter a estrutura, só atualizar a condição (`isPackageAppointment` → `isSeriesAppointment` baseado em `series_id`).
- **`AppointmentController::storeSeries`**: o coração da feature já existe. Refatorar para receber `sessions_count` em vez de `package_purchase_id` e usar `series_id` (UUID) em vez de FK.
- **`Appointment::getSessionNumberAttribute`**: já funciona por `package_purchase_id`. Trocar para `series_id` com a mesma lógica.
- **`loadSessionNumbers` / `loadHasConflict` Collection macros** em `AppServiceProvider`: refatorar para usar `series_id` em vez de `package_purchase_id`.

---

## Deferred Ideas

Ideias que surgiram mas ficam para outra feature:

- **Notificações automáticas para sessões futuras** (24h antes de cada sessão). Vai para v0.6.0 (Customer engagement).
- **Reagendamento em massa** (mover todas as N sessões de uma vez, mantendo intervalo). Boa ideia, mas quebra a decisão "sem cascata". Reavaliar se houver feedback de UX.
- **Histórico de sessões concluídas no detalhe do cliente**. Vai para a feature "Histórico do cliente consolidado" (v0.6.0).
- **Cancelamento de série inteira** ("cancelar todas as 4 sessões"). Útil, mas o utilizador pode cancelar uma a uma. YAGNI.
- **Templates de série reutilizáveis** (ex.: "Tratamento padrão = 4 sessões"). Substituído por "definir N no momento do agendamento" — mais flexível.
