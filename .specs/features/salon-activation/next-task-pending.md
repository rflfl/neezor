# Alterações locais para a próxima tarefa

Registrado em 2026-12-16, por solicitação do usuário: incorporar as alterações
locais importantes à próxima tarefa, após revisar o diff e suas dependências.

## T22 concluída em 2026-12-16

O pacote público foi incorporado à branch `feat/public-booking-customers`, criada
a partir da develop e integrada por fast-forward à feat/salon-activation até
`f95b3734`, com autorização do usuário. Worktree: `/home/rafael/Cactos/neezor-public-booking`.

Normalização/reuso sob guard, controller, testes HTTP, worker e integração com
importação foram entregues juntos. Preservação do cliente compara atributos
recarregados do banco antes/depois; validação permissiva e POST suspenso têm
regressões próprias. Q20/97; suíte1812/7386 com7 skips preexistentes; MySQL8.4.11
25/169 sem warnings; estilo/imports/build e revisão independente/sensor aprovados.
Evidências: [execution-b4.md](execution-b4.md) e [validation-t22.md](validation-t22.md).

T23 também concluída: purga47h, comando/scheduler, heartbeat/check externo e observabilidade de atraso. Q42/340; Full1828/7561 com7 skips preexistentes; P/revisão/sensores PASS. Runbook em docs/technical/IMPORT_CLEANUP.md.

T24 também concluída: GET metadata/rows, admin/tenant uniforme, paginação100/5000 e precedência410/409. Q69/5892; Full1851/13146 com7 skips preexistentes; P/revisão/sensores PASS.

T25 também concluída: corridas de confirmação/writers, sem alteração de produto. 17 casos/161 assertions; F1868/13307, 7 skips preexistentes; MySQL 8.4 42/330; P/review0; 7 mutações mortas.

T26 também concluída: plano/assinatura versus confirmação. 18 casos novos; F1886/13507, 7 skips preexistentes; MySQL 8.4 60/532; P/review0; 9 mutações mortas. Deadlock de cancelamento/expiração/extensão de trial contra confirmação corrigido em seguida, assim como conciliação Asaas e reativação (execution-b4.md).

T27 também concluída: organization_activation e backfill. 14 casos novos; F1921/13701, 7 skips preexistentes; MySQL 8.4 84/708; P/review0; 5 mutações mortas.

Próxima tarefa da feature: T28, RecordFirstCompletionAction, chamando EnsureOrganizationActivationAction antes de gravar a conclusão (execution-b5.md).
As alterações locais originais permanecem preservadas no worktree anterior.

## Contexto da feature

Preservar e reconciliar `.specs/STATE.md`, contexto/spec/design de
`salon-activation`, o roadmap competitivo e a análise competitiva. São contexto
importante para continuar a entrega; há registros de estado desatualizados que
precisam ser comparados ao código e aos commits antes de versionar.

## Documentação e consulta local

Revisar o pacote README, `.gitignore`, `docs/REG.md`, `docs/index.md`,
`mkdocs.yml`, scripts/lock de RAG e avaliações antes de incluí-lo numa entrega de
documentação. Corrigir, em particular, a descrição de billing manual em
`docs/REG.md`: o provedor foi desativado e os preços contratados são persistidos.
Validar dependências, comandos e sincronismo do índice conforme as instruções do
próprio pacote. Não incluir índices binários, caches ou arquivos de ambiente.

## Billing já entregue

Commits enviados: `53277cd7` e `f95b3734`. Migrations aplicadas no ambiente
configurado; Asaas ativo, nenhum registro manual ou preço contratado pendente.
