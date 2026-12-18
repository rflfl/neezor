# Execução B5 — salon-activation

## T27 — Persistência e backfill de `organization_activation`

Executada em 2026-12-18. Paths: EnsureOrganizationActivationAction, OrganizationActivation, migrations 2026_12_18_000001 (tabela) e 000002 (backfill), OrganizationActivationBackfillTest, OrganizationActivationConcurrencyIntegrationTest, worker e runner MySQL.

A ação roda no OrganizationWriteGuard, cria a linha ausente e nunca altera `recorded` ou `preexisting_unknown`. Histórico concluído, inclusive soft-deleted, vira `preexisting_unknown` com data null. Decisões de execução:

- `not_reached` com atendimento concluído é reclassificado como `preexisting_unknown` na repetição: só ocorre se código anterior concluiu um atendimento depois do backfill, por exemplo durante o deploy. Nenhum marco é sobrescrito.
- Salões novos não têm linha ao nascer, e salões excluídos não passam pelo backfill (o guard não os encontra). Ambos são classificados sob demanda. **T28 deve chamar a ação no mesmo guard, antes de gravar a conclusão.**
- O backfill é migration separada, sem transação única, com uma transação curta por salão, e pode ser repetido.
- `first_appointment_id` e `public_link_accessed_by` usam nullOnDelete: perder o registro de origem não apaga o marco.

| Critério ACT-15 / T27 | Caso em OrganizationActivationBackfillTest |
|---|---|
| Legado concluído, inclusive excluído; demais status não contam; data null | `test_legacy_history_is_classified_without_inventing_a_date` (5) |
| Isolamento por salão, contexto restaurado | `test_each_salon_is_classified_by_its_own_history_and_context_is_restored` |
| Repetição não sobrescreve | `test_repeating_never_overwrites_a_recorded_milestone` |
| Conclusão perdida no deploy | `test_repeating_recognizes_a_completion_that_missed_the_milestone` |
| Novo ou restaurado | `test_salon_created_or_restored_later_is_classified_on_demand` |
| Exclusões não apagam o marco; linha única | dois últimos casos |

Concorrência com processos reais (3): marco sendo gravado vence o backfill; backfill vence e o marco seguinte sobrevive à repetição; dois backfills criam uma linha. O gravador do marco é simulado pelo worker sob o guard, porque a ação real é da T28.

Sensor em cópia descartável, cinco mutações mortas: marco reclassificado; excluídos ignorados; conclusão perdida não reconhecida; sem guard (MySQL); cascade apagando o marco. Upgrade conferido em base SQLite temporária com dados: rollback dos dois passos, novo migrate e classificação correta.

Gates: F 1.921 passed/13.701 assertions, 7 skips preexistentes, exit 0; C MySQL 8.4 84 passed/708 assertions, exit 0, container removido; P exit 0. Sem revisão independente. O backfill não foi medido em volume de produção.
