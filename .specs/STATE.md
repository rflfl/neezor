# STATE

## Decisions

O histórico de decisões AD-001 a AD-014 permanece em [project/STATE.md](project/STATE.md). Este arquivo é o ponto de retomada da skill atual; não substitui nem reescreve o histórico.

### AD-015

- **Decision:** Clientes ilimitados em todos os planos, incluindo salões existentes, mantendo preços e limites de equipe.
- **Reason:** Reduzir barreira comercial de crescimento da carteira sem mudar o posicionamento de preço.
- **Trade-off:** Quantidade de clientes deixa de ser mecanismo de diferenciação de planos; limites operacionais e isolamento continuam aplicáveis.
- **Scope:** Catálogo, direitos de uso e superfícies de planos; implementação na entrega de ativação do salão.
- **Date:** 2026-12-15.
- **Status:** active — decisão de produto confirmada pelo usuário; ainda não implementada.

### AD-016

- **Decision:** Usar sempre subagentes com `reasoning_effort: low` para leitura de arquivos e implementação, conforme instrução persistente do usuário nesta sessão.
- **Reason:** Preferência explícita de execução do usuário.
- **Trade-off:** O agente principal coordena e integra os resultados; a autorização de delegação já foi concedida e não precisa de nova oferta.
- **Scope:** Leituras e implementação nesta sessão; preservar os gates de escolha de abordagem, aprovação do Design e verificação independente.
- **Date:** 2026-12-15.
- **Status:** active.

## Handoff

- **Retomada:** 2026-12-16. Nova branch criada a partir da develop e integrada por fast-forward à feat/salon-activation, mediante autorização do usuário.
- **Feature / escopo:** salon-activation, T24 (metadados/linhas/autorização) concluída; T01–T24 concluídas. T25–T38 continuam pendentes.
- **Branch / worktree:** `feat/public-booking-customers`, `/home/rafael/Cactos/neezor-public-booking`. Base integrada `f95b3734`.
- **Concluído anteriormente:** T01–T21 e os dois commits de billing; documentação detalhada em execution-b1/b2/b3/b4.md. AD-015 já implementada em T01–T04; seu texto acima registra a decisão original.
- **Concluído nesta entrega:** resolvedor público, controller, quatro testes HTTP e corrida público/importação nas duas ordens. Q20/97 e PHP style aprovados; revisão independente/sensor aprovados. Gate Full aprovado: 1.812 testes / 7.386 assertions, 7 skips preexistentes; gate MySQL8.4.11 aprovado: 25 testes / 169 assertions, sem warnings/falhas. Imports/build aprovados.
- **Infraestrutura:** ambiente de teste próprio no worktree, SQLite em memória/arquivo e container MySQL8.4 descartável em porta aleatória de loopback. A instância MySQL temporária citada no handoff anterior não existe nesta execução.
- **Preservação:** alterações de documentação/RAG/roadmap e pacote T22 originais continuam intactos em `/home/rafael/Cactos/neezor`; nenhum arquivo de ambiente será versionado.
- **Entrega T23:** PurgeImportsAction/Inventory, check externo, migration de heartbeat, comandos/scheduler e carimbos de recebimento em upload/parser/XLSX. Q42/340, Full1828/7561 com7 skips preexistentes, P/review0; revisão independente e dois sensores PASS. Runbook docs/technical/IMPORT_CLEANUP.md; deploy exige ativar scheduler e supervisão externa, não provisionados nesta execução.
- **Entrega T24:** ReadImportAction/Request, GET metadata e rows, lookup tenant-scoped após admin em todas rotas; Q69/5892, Full1851/13146 com7 skips preexistentes, Pint/review0; revisão independente e dois sensores PASS. Evidências execution-b4.md e validation-t24.md.
- **Próximo passo:** T25 (concorrência SQLite integrada). Verifier da feature inteira permanece pendente até T38.
