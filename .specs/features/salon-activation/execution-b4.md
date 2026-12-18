# Execução B4 — salon-activation

## T20 — `RefreshImportAction` + POST refresh e expiração comum no domínio

Hipóteses: reprocessar somente arquivo original privado, sem consumo de upload, mantendo upload/24h/48h; ready/stale/failed recuperáveis antes do prazo, confirmed/expired terminais. Paths: RefreshImportAction, ImportExpiration, ConfirmImportAction, RefreshImportRequest, ImportController, routes/api.php, Feature/Activation/RefreshImportTest e documentos de execução. Dependência T19 concluída. Sucesso: revisão completa atômica crescente, divergência exige nova revisão explícita, nenhum cadastro durante refresh e gates F/P.

Hash original verificado antes do parser; parsing fora do guard. Publicação relê plano/assinatura e batch sob guard, substitui linhas e metadados no mesmo commit; corrida com outra revisão é conflito. Falha separada relê estado/revisão antes de marcar failed e nunca sobrescreve confirmed/expired ou revisão posterior. Expiração comum usa uploaded_at+24h; evento sanitizado existente import.confirm_result preservado para compatibilidade dos logs de expiração. Confirmado retorna resumo antes de conteúdo e TTL como antes.

A — suficiência (Feature = tests/Feature/Activation/RefreshImportTest.php):

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| ACT-11 divergência e nova revisão | Feature :43 `assertStatus(409)->assertJsonPath('code','preview_changed')`; :45 `assertJsonPath('revision',2)` e counts1/1; :48–49 `assertSame([2,2],...)`, classificações duplicate/create; :50 revision_mismatch; :51 created1/duplicates1 | revisar novamente antes de confirmar |
| ACT-18 mesmo arquivo/prazos | :41 campos uploaded_at/expires_at/purge_at/private_path/file_hash/uploaded_by; :47 `assertEquals($before,...)`; :53 upload attempts1 | revisão muda sem trocar arquivo, ator original ou prazo/cota |
| ACT-18 expiração sem scheduler | :59 relógio24h; :61 `assertStatus(409)->assertJsonPath('code','preview_expired')`; :62–64 expired/revision1/customer0 | terminal mesmo sem arquivo |
| ACT-10/18 confirmed terminal/replay | :74 refresh409/preview_changed; :75 `assertExactJson($summary)` com revisão99 após3dias e purga; :76 confirmed | resumo persistido precede TTL/revisão/conteúdo |
| ACT-18/19 falha recuperável/sem substituição | :84 exact503 sanitizado; :85–87 failed/revision1/rows2; :88 `assertUnprocessable()` arquivo novo; :90 revisão2/create2; :91 failure null; :92 customer0 | arquivo original restaurado permite refresh seguro |
| ACT-17 acesso | :103 `assertNotFound()`; :105 `assertForbidden()`; :107 `assertUnauthorized()`; :108 revision1 | outro tenant404, atendente403, anônimo401 sem mutação |
| ACT-18 rollback de revisão | :123 exact503 sanitizado; :128 `assertSame($before,...rows)`; :129–132 revision1/failed/customer0 e retry revision2 | nenhuma publicação parcial nem perda da revisão anterior |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :43–53 | T20/ACT-11/17/18 revisão explícita, arquivo e TTL/cota | sim |
| :61–76 | T20/ACT-10/18 terminais e replay | sim |
| :84–92,:123–132 | T20/ACT-18/19 recuperação/rollback/privacidade | sim |
| :103–108 | T20/ACT-17 autorização/isolamento | sim |

B: payloads e estado persistido exatos, sem mocks de atomicidade; D: PHPUnit/RefreshDatabase/storage fake e factories conforme AGENTS.md e .agents/rules/rules.md. Seis casos novos, nenhum teste anterior removido/alterado/skip. Q25/171 (Refresh6 + Confirm19) passou. P/review exit0. F estável1783 passed/7211 assertions,7 skips preexistentes,exit0 (67.39s), log privado /tmp/neezor-t20-full.log. Adequação A–D aprovada; T20 Done. Sem desvio. Baseline SHA256: diferenças apenas nos cinco paths feature já conhecidos (STATE/tasks/providers/UIPlans); demais arquivos anteriores idênticos.

## T21 — Escritas manuais de clientes/serviços participam do guard (store/update/delete e demais caminhos reais de chave/cap)

Hipóteses/paths/sucesso: CustomerController/ServiceController mantêm autorização e envelope/validação; WriteCatalogAction coordena create/update/delete, snapshot de cap corrente antes do catálogo, releitura do modelo sob lock, percentuais complementares correntes e sync de categorias na mesma unidade. Duplicados manuais continuam permitidos; super-admin mantém bypass de cap. Auditoria de caminhos reais: rg Customer::create/Service::create e rotas apiResource identificou somente esses controllers manuais; criação pública é T22, importação usa seu próprio guard. Nenhum endpoint restore encontrado. Sem novo índice único.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| T21/ACT-11 seis writers concorrentes | `tests/Integration/Activation/ManualCatalogIntegrationTest.php:67–71` `assertTrue(...isRunning())`, `assertSame('',...getOutput())`, exits0; worker model event exige OrganizationWriteGuard::isActive | importação aguarda create/update/delete reais via controller em dois processos |
| ACT-11 duplicidade/cap corrente | mesmo arquivo :75 `assertSame(['status'=>409,'code'=>'preview_changed'],$result)`; :76 stale; :77 count1 | create/update manual de cliente ou serviço impede carga antiga; service create Extra distinto testa cap2 versus uso1+2 |
| ACT-08 softdelete preservado | mesmo arquivo :79–83 created1/duplicates1/confirmed/count1/withTrashed2 | cliente/serviço excluído continua duplicado e importação cria somente outra linha |
| T21 permissões/duplicados manuais | `tests/Feature/Activation/ManualCatalogGuardTest.php:24–27` dois `assertCreated()`, update Changed200, delete204 com attendant; :29–32 count1/withTrashed2 ambas entidades | nenhum bloqueio comercial novo nem perda de permissão |
| T21 modelo relido/validações | mesmo arquivo :44 `assertSame(['salon_percentage'=>['A soma dos percentuais deve ser 100%']],$exception->errors())`; :46–47 porcentagens50.00/50.00 | update parcial valida complemento corrente, não snapshot antigo |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Integration :67–83 | T21/ACT-08/11 escrita manual versus importação, revalidação e softdelete | sim |
| Feature :24–32 | T21 preservar CRUD/permissões/duplicados manuais | sim |
| Feature :44–47 | T21 preservar validação com releitura corrente | sim |

B: asserts no banco/resultado e processo bloqueado; mocks não substituem guard/atomicidade; D: PHPUnit/factories/RefreshDatabase HTTP e harness com arquivo SQLite/MySQL real isolado seguindo padrão T19. Schema exclusivo criado/drop pelo runner; nenhum acesso3306. Oito casos novos; nenhum teste anterior alterado/removido/skip. Q58/234 inclui CustomerApiTest/ServiceApiTest50/169 e CSQLite6/46; P/review0. C MySQL8.4.13 conjunto23/147 passou,exit0 (129.15s), log privado /tmp/t21-cmysql.log; novos6/46. F estável1791 passed/7276 assertions,7 skips preexistentes,exit0 (85.12s), log privado /tmp/neezor-t21-full.log. Adequação A–D aprovada; T21 Done. Sem desvio. Baseline SHA256 mantém somente os cinco paths feature conhecidos divergentes; todos os demais arquivos anteriores idênticos.


## T22 — Reconsulta e reuso do cliente público sob guard

Retomada em `feat/public-booking-customers`, worktree separado criado em develop e integrado por fast-forward até `f95b3734`, com autorização explícita do usuário. Somente o pacote público do carry-over foi copiado; documentação/RAG/roadmap original preservados. Contexto/spec/design originais preservados nesta branch para rastreabilidade.

Hipóteses: manter validação pública permissiva, organização active/trial, preferência por cadastro mais recente, exclusão lógica e cadastro existente intocados; normalização serve à comparação, sem alterar a entrada ou o cadastro existente. Paths: ResolvePublicCustomerAction, PublicBookingController, PublicCustomerGuardTest, PublicCustomerIntegrationTest, public-customer-worker.php, run-guard-mysql.py e evidências de execução. Dependência T21 satisfeita. Sucesso: reconsulta depois de adquirir o guard/snapshot, mesmo cliente ao concorrer com confirmação de importação, nenhum dado pessoal no retorno público, >1.000 clientes permitido e contratos HTTP anteriores preservados.

O controller resolve/cria o cliente dentro da mesma transação guardada do agendamento e consentimento; os listeners de AppointmentCreated continuam fora do guard. ResolvePublicCustomerAction compara a mesma chave telefônica do importador, mantendo escopo Eloquent do tenant e soft delete. Telefones não normalizáveis mantêm comparação literal para preservar o contrato público existente. Nenhum índice único nem restrição nova ao cadastro manual.

A — suficiência (prefixos Feature = tests/Feature/Activation/PublicCustomerGuardTest.php, Integration = tests/Integration/Activation/PublicCustomerIntegrationTest.php, Existing = tests/Feature/PublicBookingTest.php):

| Critério / outcome | Evidência / assertion |
|---|---|
| T22/ACT-08 legado formatado com +55 e inativo, sem sobrescrita | Feature:45 `assertSame($customer->id, Appointment::firstOrFail()->customer_id)`; :47 `assertSame($before, $customer->fresh()->getRawOriginal())`; :48 count1 |
| T22 sem PII e consentimento correto | Feature:42 chaves exatas; :43–44 `assertStringNotContainsString` nome/email; :46 consentimento do cliente reutilizado |
| T22/ACT-01 Basic >1000, isolamento e soft delete intactos | Feature:58 `assertCreated()`; :60–61 IDs distintos de outro tenant/deletado; :62 tenant atual; :64 `assertTrue(trashed())`; :65 count1002 |
| T22 validação permissiva e reuso literal | Feature:75 `assertCreated()` para abc123; :77 ID exato, :78 atributos intactos, :79 count2; :81 201 para xyz123, :84 phone xyz123, :85 Input, :86 count3 |
| T22 status suspenso rejeitado antes de efeitos | Feature:93 `assertNotFound()` no POST; :95–97 contagens0 cliente/agendamento/consentimento; :98 nenhum evento |
| T22/ACT-11 duas ordens público/importação | Integration:63 `assertTrue(isRunning())`, :64 output vazio, :67 exits0; :71 409/preview_changed e :72 count1 quando público primeiro; :74–75 created2/count2 quando importação primeiro |
| T22 reuso após espera e contrato público | Integration:78 status201; :79 chaves exatas; :81 nome Public Name ou Ana conforme ordem; :82 consentimento do mesmo customer; :83 um agendamento |
| T22 eventos fora do guard | Feature:49 `Event::assertDispatched(... !OrganizationWriteGuard::isActive(...))`; worker valida guard no creating e evento depois da transação |
| T22 contrato HTTP anterior | Existing:130 201 e :132–146 snapshot/cliente/consentimento; :155–159 reuso; :176–180 privacidade; :188–189 consentimento422/zero; :207–208 horário indisponível422/um; :213 slug404 |

C — necessidade:

| Assertions | Requisito / decisão | Keep |
|---|---|---|
| Feature:41–49 | T22 reuso normalizado, preservação, privacidade e evento fora do lock | sim |
| Feature:58–66 | ACT-01 / T22 quantidade, isolamento e exclusão lógica existente | sim |
| Feature:75–86 | T22 validação/status existentes intactos: telefone fora do formato BR | sim |
| Feature:93–98 | ACT-01 / T22 status existente intacto sem efeitos | sim |
| Integration:63–83 | ACT-11 / T22 corrida real em ambas ordens, reuso após espera, contrato privado | sim |
| Existing assertions citadas | T22 preservação de validações/respostas existentes | sim, testes anteriores intactos |

B: assertions de valores/estado no banco, não somente chamadas; processo concorrente e workers reais. D: PHPUnit/factories/RefreshDatabase e tenancy conforme AGENTS.md/.agents/rules/rules.md; harness isolado segue T19/T21. Nenhum teste anterior removido, enfraquecido ou ignorado. Revisão independente em validation-t22.md: dois gaps iniciais corrigidos com testes adicionais; sensor com cópia da classe em /tmp matou a desativação da normalização na assertion Feature:45.

F aprovado: 1.812 passed / 7.386 assertions, 7 skips preexistentes, exit0, 142.20s, log /tmp/neezor-t22-full-final.log. C MySQL8.4.11 final aprovado: conjunto25/169, sem warnings/falhas, exit0, 206.36s, log /tmp/neezor-t22-mysql-final.log; público2/22 nas duas ordens. Container descartável criado em loopback/porta aleatória e removido pelo runner. Q final20/97 e P exit0; imports115/115 e build exit0 (aviso de bundle >500kB). Primeiras rodadas do worktree precisaram de .env de teste/chave efêmera e build Vite, sem alterações em configuração versionada nem acesso a banco de aplicação.

Comandos finais: `php artisan config:clear`; `php artisan test --exclude-group=asaas-sandbox`; `python3 tests/Integration/Activation/run-guard-mysql.py`; Pint --test nos cinco PHP de T22; `npm run check:imports`; `npm run build`; `git diff --cached --check`. Runner agora inclui PublicCustomerIntegrationTest e exibe detalhes de warnings. Adequação A–D e revisão independente/sensor aprovados. T22 Done; T23–T38 continuam pendentes.


## T23 — Purga, agendamento e observabilidade sanitizada

Hipóteses/paths/sucesso: PurgeImportsAction e ImportCleanupInventory removem somente conteúdo transitório (arquivo, linhas, folha/caminhos/hashes), preservando estados terminais/resumo; CheckImportCleanupAction e dois commands expõem resultado sanitizado. Migration import_cleanup_status persiste heartbeat/falhas e último deadline violado, independente de cache array. Scheduler roda a cada minuto com mutex5min. Prepare/Refresh/Parser/XlsxAdapter transmitem o instante original em nomes privados de upload/workspace, impedindo que refresh, mtime ou remoção parcial renovem o prazo de órfãos. Runbook IMPORT_CLEANUP.md documenta monitor fora do scheduler, rollout e recuperação. Dependência T22 satisfeita; nenhuma interface HTTP nova em T23.

A — suficiência (`tests/Feature/Activation/PurgeImportsTest.php`):

| Critério / outcome | Evidência / assertion |
|---|---|
| ACT-18 antes de47h retém; exatamente47h purga nos cinco estados | :64 `assertSame(0,...purged)`; :65–67 marker null/arquivo presente/rows1; :72 `assertSame(1,...purged)`; :74–76 arquivo ausente/rows0/marker agora |
| ACT-18 resumo terminal, idempotência e prazo original | :81 `assertSame($summary,$fresh->summary)`; :82 estado confirmed ou expired; :83–84 uploaded_at/purge_at intactos; :85 segunda execução0; :88 replay resumo após50h/revisão999 |
| Falha storage e falsa confirmação de delete | :108 comando failed; :109–111 marker null/rows1/arquivo presente; :112 failures1; :114 heartbeat backlog1/failures1 sem PII/path; :118–119 retry1/marker presente |
| Falha DB após remoção do arquivo | :134 failures1; :135 missing file; :136 rows1; :137 marker null; :138 backlog1; :139–141 retry1/rows0/marker presente |
| Órfãos upload/reader conservam recebimento com mtime novo | :147 prefixo com uploaded timestamp; :159 purged3; :160–163 órfão ausente, recente presente, reader ausente, replay0 |
| Purga global não perde salão soft-deleted nem altera contexto | :175 purged2; :176–178 rows0/marker outro tenant; :179 tenant original |
| Monitor independente detecta scheduler ausente sem falsificar heartbeat | :184–187 check failed sem heartbeat, purge/check success; :191–193 check failed aos2min, heartbeat intacto, log error com heartbeat_missing |
| Alerta inicial/escalada47h30/deadline48h | :206 failures1; :207/209 escalated false antes47h30; :212–214 true/idade171000/deadlinefalse; :216 true48h |
| Limpeza tardia não mascara violação | :222 backlog0; :223 true deadline; :224 timestamp persistido; :225 critical com deadline true |
| Falha no inventário não cria heartbeat de sucesso nem expõe exceção | :240 erro sanitizado e failed; :241 completed intacto; :242 failures1; :243–245 health failed e códigos exatos nos logs |
| Diretório parcialmente apagado permanece elegível | :269–272 failures1/backlog1/arquivo remanescente/log sem path; :277 retry1 e :278 diretório ausente após mtime alterado |
| Deadline cruzado durante IO é registrado e histórico sobrevive à recuperação | :295 backlog0; :296 deadline true; :297 timestamp persistido; :303 healthy após novo ciclo; :304 timestamp anterior conservado |
| Scheduler por minuto sem overlap | :310 evento único; :312 expressão '* * * * *'; :313 withoutOverlapping true; :314 expiresAt5 |

C — necessidade:

| Assertions | Mapeamento reverso | Keep |
|---|---|---|
| :64–88 | ACT-18/T23 elegibilidade, estados, retenção, resumo e idempotência | sim |
| :108–122,:134–141,:269–278 | ACT-18/T23 verificação/retry/falha parcial sem renovação do prazo | sim |
| :147,:159–163,:175–179 | T23 órfãos, isolamento e cobertura global de retenção | sim |
| :184–193,:206–225,:240–245,:295–304 | ACT-18/19 heartbeat/backlog/alertas sanitizados e violações persistidas | sim |
| :310–314 | T23 agendamento e proteção contra overlap | sim |

B: estado real de banco/arquivos, resumos exatos, relógios de fronteira e falhas injetadas; mocks de IO não substituem verificação de ausência/retry. D: PHPUnit/RefreshDatabase/factories e storage fake conforme AGENTS.md/.agents/rules/rules.md. Nenhum teste anterior modificado, removido, enfraquecido ou ignorado.

Q42/340 passou, inclui novos16/175 e regressões Prepare/Refresh/XLSX. P Pint --test nos12 PHP alterados passou. F `php artisan config:clear` + `php artisan test --exclude-group=asaas-sandbox`: 1.828 passed/7.561 assertions,7 skips preexistentes,exit0,98.54s; log /tmp/neezor-t23-full.log. `php artisan schedule:list` exit0 e evento imports:purge cada minuto. T23 requer F/P, não gate C/MySQL; não foi feita nova alegação de MySQL nesta tarefa.

Revisão independente inicialmente detectou deadline cruzado durante IO e cobertura de retry de reader ausente. Teste novo reproduziu falha antes da correção (/tmp/neezor-t23-boundary-red.log). Ambos corrigidos e revisão PASS em validation-t23.md. Sensores em scratch: cutoff47→48 matou5 casos; remover medição apósIO matou teste :296. Árvore real intocada pelos sensores. Duas lições candidatas geradas pelo script da skill, com grounding na revisão; não tratadas como instruções confirmadas. Adequação A–D e revisão aprovadas. T23 Done; T24–T38 pendentes.

Limite operacional: código não provisiona monitor externo nem cron de produção. Rollout exige migrations, scheduler e supervisão independente com encaminhamento dos logs/exit codes. Para órfãos anteriores sem carimbo, só existe mtime legado; runbook exige conferência inicial e não o apresenta como prova do instante original. Nenhuma configuração de ambiente/banco de aplicação foi alterada.


## T24 — Metadados/linhas e autorização uniforme da importação

Hipóteses/paths/sucesso: ReadImportAction + ReadImportRequest e ImportController expõem GET /api/imports/{id} e /rows; ImportTemplateRequest concentra autorização administrativa e lookup tenant-scoped para todas as rotas com UUID, depois de policy/status e antes de validação/cota. Routes/api registra os dois GETs no grupo auth/tenant existente. Tests/Feature/Activation/ReadImportTest prova todos os contratos. Dependência T23 satisfeita. Nenhum índice/migration/UI nesta tarefa.

Leitura materializa o payload dentro do guard da organização e lock da carga, preservando ordem de locks dos writers. Metadata retorna preview mais summary persistido, sem valores de linhas ou campos privados. Rows retorna paginação Laravel usual de100, limitada à revisão corrente, com campos line_number/classification/values/reasons; per_page enviado pelo cliente não altera100. Links/path da paginação são URLs HTTP, nunca caminhos privados. Page deve ser inteiro positivo, usando envelope invalid_envelope422 existente; essa é escolha de validação coerente com o projeto.

Purged_at é verificado antes da expiração para rows410/content_purged; caso contrário não confirmada vencida dá409/preview_expired e persiste expired sem scheduler. Metadata permanece200 com can_confirm false. Confirmado mantém linhas legíveis enquanto retidas e summary exato após24h/purga, sem depender das linhas. Outra pessoa admin no mesmo tenant pode ler/refresh/confirmar preservando uploaded_by e gravando confirmed_by efetivo.

A — suficiência (`tests/Feature/Activation/ReadImportTest.php`):

| Critério / outcome | Evidência / assertion |
|---|---|
| ACT-17 seis rotas401/403 antes de lookup e sem efeitos | :62 `assertUnauthorized()`; :66–67 `assertForbidden()` IDs inexistente/real; :68–70 cadastro/cota/clientes intactos; provider templates/upload/metadata/rows/confirm/refresh |
| ACT-17 troca de tenant/UUID inexistente404 | :88–89 `assertNotFound()`; :91–92 email/path ausentes; :94–96 registro/cota/clientes intactos |
| ACT-17 status/papel/associação rechecados por chamada | :106 suspenso403; :110 membership revogada403; :111–113 estado/quota/clientes intactos; atendente403 no primeiro provider |
| T24 admin do mesmo tenant, preservação de atores | :121 metadata200 ready/can_confirm; :127 rows200/email; :128 refresh revision2; :129 created1; :130–131 uploader original/confirmador efetivo; :132 resumo exato; :134 upload attempt1 |
| T24/ACT-19 metadata sem dados pessoais/internos | :122 chaves exatas; :123–126 file_hash/revision_hash/private_path/email ausentes |
| T24 5.000 linhas em100/página, ordem física e revisão corrente | :149 current_page/per_page100/total5000/last_page50/count100, mesmo com per_page5000; :152 somente quatro campos por linha; :154 sequência de100; :155 nome esperado; :158 sequência2..5001; :159 página51 vazia; :160–161 quota1/cliente0; revisão0 extra excluída |
| T24 payload completo e classificações/motivos reais | :168 counts3/1/1/1 e can_confirm false; :169–173 data exata com valores normalizados, create/duplicate/error e reasons duplicate_in_file/invalid_phone; :174–175 cliente0/quota1 |
| ACT-18 metadata aplica24h sem scheduler, linhas ainda retidas | :184 metadata200 expired/can_confirm false; :185 DB expired; :186 exact409/preview_expired; :187–188 row1/arquivo presente; :189 log sanitizado exato uma vez |
| T24/ACT-18 rows aplica expiração,410 precede409 | :197 rows409; :198 DB expired; :201 após purga real exact410/content_purged; :202 metadata200 expired |
| T24/ACT-10/18 confirmado retido legível e resumo pós-purga | :212 nome Ana após25h; :213 summary exato; :216 rows410 após47h; :217 summary preservado/can_confirm false; :218 confirm revision999 replay exato; :219 cliente1 |
| Page inválida422, sem alterar retenção/cota | :228 página0/-1/texto assertUnprocessable/invalid_envelope/validationErrors page; :230 atributos originais exatos; :231 attempt1 |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| :62–70,:88–96,:106–113 | ACT-17/T24 auth/admin/tenant/status sem efeitos | sim |
| :121–134 | T24/ACT-17/19 admin do salão e metadata privada/atores | sim |
| :149–161 | T24 paginação integral100/5000 e revisão corrente sem escritas/cota | sim |
| :168–175 | T24 contrato de values/classification/reasons da prévia, payload não superficial | sim |
| :184–203,:212–219 | ACT-18/T24 expiração/precedência/purga/resumo e log sanitizado | sim |
| :228–231 | Validação mínima de paginação e preservação de retenção/cota | sim |

B: payloads e contagens/estado no DB, não somente presença de campos; todas5.000 linhas percorridas; limites de cota não são confundidos com paginação. D: PHPUnit/RefreshDatabase/factories/storage fake e HTTP conforme AGENTS.md/.agents/rules/rules.md. Nenhum teste anterior alterado, removido, enfraquecido ou ignorado.

Red inicial (/tmp/neezor-t24-red.log):11 falhas/11 aprovações antes de implementar GETs e lookup pré-cota. Q final69/5892 em /tmp/neezor-t24-quick-final.log, inclui Read23 e regressões Prepare/Confirm/Refresh/Templates; P nos6PHP alterados exit0. Revisão independente/sensores PASS em validation-t24.md: purged_at ignorado produz409 no lugar de410 e é morto; serializar classification=create/reasons=[] em tudo também é morto pelo caso com duplicada/inválida. Gap inicial de valores de payload fechado; lição candidata gerada pelo script da skill, sem promovê-la a orientação confirmada.

F aprovado: `php artisan config:clear` + `php artisan test --exclude-group=asaas-sandbox`,1.851 passed/13.146 assertions,7 skips preexistentes,exit0,99.44s; log /tmp/neezor-t24-full.log. Adequação A–D e revisão/sensores aprovados; T24 Done. T24 exige F/P, não gateC; não há nova alegação de teste MySQL nesta tarefa. route:list confirmou seis rotas. Verifier abrangente continua pendente atéT38.

## T25 — Concorrência integrada entre confirmação e escritas de catálogo

Executada em 2026-12-18. Hipótese: a coordenação existente (OrganizationWriteGuard + revalidação em ConfirmImportAction) já satisfaz o critério; ajustar produto somente se uma prova falhar. Nenhuma falhou: **nenhum arquivo em `app/` foi alterado**. Paths: tests/Integration/Activation/CatalogConcurrencyIntegrationTest.php, catalog-concurrency-worker.php e inclusão da classe em run-guard-mysql.py.

Harness: processos e conexões reais, SQLite em arquivo. O detentor pausa dentro da primeira escrita, com guard ativo verificado; cada concorrente sinaliza ao emitir o UPDATE que pede o lock da organização (não ao iniciar o processo) e deve continuar sem saída até a liberação. Busca em `app/` e `routes/` não encontrou escrita de cliente/serviço fora do guard.

Evidência (`CatalogConcurrencyIntegrationTest.php`):

| Critério | Linhas | Outcome |
|---|---|---|
| ACT-11 duas cargas com chave comum, ambas ordens | :100–110 | Vencedora 2/0; perdedora 409/preview_changed, stale, sem resumo nem inserts; após refresh 1/1 |
| ACT-11 cap por lote, ambas ordens | :121–125 | Com uma vaga restante, perdedora recusada inteira; nenhum serviço parcial |
| ACT-11 cargas disjuntas no limite exato, ambas ordens | :136–137 | Ambas integrais, sem falso conflito |
| ACT-10/12 dois admins, 2/1 → replay → reenvio 0/3 | :151–161 | Resumo idêntico, confirmador é o vencedor, reenvio 422/nothing_to_create, cadastro original intacto |
| ACT-10 replay que já havia lido `ready` | :171–179 | Retorna o resumo gravado nesse intervalo, uma carga só |
| ACT-11 importação vence create/update/delete manual de clientes e serviços | :212–215 | Importação integral; escrita manual aplicada depois ou recusada pelo cap |
| ACT-09 falha no segundo insert com outra carga esperando | :225–229 | 503/failed, zero parciais; a outra confirma 2/0 |
| ACT-08/11 importação, replay, manual e público juntos | :245–249 | Convergem sem duplicar; agendamento público usa a cliente importada |

Ordens inversas já provadas: manual primeiro em ManualCatalogIntegrationTest (T21) e público nas duas ordens em PublicCustomerIntegrationTest (T22).

Sensor em cópia descartável, sete mutações: lock fora da transação; sem revalidar duplicados; sem revalidar cap do lote; sem conferir `confirmed` sob lock; falha de insert engolida; cap manual ignorado; público sem reuso. A quarta **sobreviveu** à primeira versão dos testes, porque o concorrente esperava na cota, antes de ler o estado. O caso :164 foi acrescentado e a mata. Resultado final: sete mortas.

Gates: Q 17/161; F `php artisan test --exclude-group=asaas-sandbox` 1.868 passed/13.307 assertions, 7 skips preexistentes, exit 0; P nos dois PHP exit 0; C via `python3 tests/Integration/Activation/run-guard-mysql.py`, MySQL 8.4 descartável: 42 passed/330 assertions, exit 0, container removido.

Limites: o sensor foi executado pelo próprio autor; não houve revisão independente nesta tarefa, diferentemente de T22–T24. Edição de plano e troca de assinatura versus confirmação pertencem à T26. PostgreSQL não demonstrado.

## T26 — Plano e assinatura versus confirmação, SQLite e MySQL 8.4

Executada em 2026-12-18. Paths: PlanController::update; tests/Integration/Activation/PlanConcurrencyIntegrationTest.php; CatalogRaceTestCase.php (harness da T25 extraído, assertions inalteradas); catalog-concurrency-worker.php; run-guard-mysql.py.

**Defeito encontrado e corrigido:** no SQLite, a edição de plano lia antes de escrever e falhava com banco bloqueado quando uma confirmação estava em curso. Agora pede o lock de escrita antes da leitura, somente nesse driver. No MySQL o SQL da edição não mudou.

Evidência (`PlanConcurrencyIntegrationTest.php`, linha do caso):

| Critério ACT-11 / T26 | Caso | Outcome |
|---|---|---|
| Edição de cap vence | :37 | Reduzido: 409/stale e zero serviços; aumentado: lote integral. Confirmação lê o cap novo |
| Confirmação vence a edição | :50 | Lote integral, edição aplicada depois |
| Criação de assinatura, dois providers, ambas ordens | :68 | Recusa integral ou lote integral; plan_id e fallback coerentes |
| Troca imediata, dois providers, ambas ordens | :83 | Idem |
| Agendamento de troca, ambas ordens | :102 | Cap atual continua valendo |
| Aplicação da troca vencida, ambas ordens | :116 | Recusa integral ou lote integral; agendamento limpo |
| Dois salões no mesmo plano, edição vence | :129 | Ambos recusados |
| Dois salões no mesmo plano, confirmações vencem | :140 | MySQL: locks compartilhados simultâneos e edição espera ambos; SQLite: salões em série |
| Primeira assinatura simultânea em dois salões | :159 | MySQL: deadlock de intervalo real, desfeito e repetido pelo guard; ambos concluem |

Os casos, salvo o último, exigem zero rollback nos processos, para que um retry não esconda ordem reversa. No MySQL, os casos de edição de plano exigem que o concorrente já tenha emitido a leitura com lock da linha do plano.

Sensor em cópia descartável, nove mutações mortas. MySQL: plano sem shared lock; shared virando exclusivo; edição tomando lock de organização; guard sem retry; cap vindo da prévia. SQLite: cap vindo da prévia; sem lock de escrita na edição; fallback não atualizado; troca agendada aplicada na hora.

Gates: F 1.886 passed/13.507 assertions, 7 skips preexistentes, exit 0; C `python3 tests/Integration/Activation/run-guard-mysql.py` 60 passed/532 assertions, exit 0, container removido; P exit 0. O runner usa tmpfs, mesma imagem mysql:8.4.

**Pendência confirmada, corrigida depois com autorização do usuário (ver seção seguinte):** `AsaasBillingProvider::cancel` trava assinatura e depois organização, ordem inversa à do guard. Sonda descartável no MySQL 8.4, cancelamento versus confirmação: deadlock 1213 em 3 de 3; a importação conclui e o cancelamento falha e é desfeito, antes da chamada ao gateway. `ManualBillingProvider::cancel`, `setStatus` (usado pela expiração de trial) e `TrialExtension` têm a mesma ordem por leitura; não foram exercitados. O design aprovado só inclui no protocolo os writers de plan_id/criação/agendamento; incluir os de status exige decisão do usuário.

Limites: sensor do próprio autor, sem revisão independente. PostgreSQL não demonstrado.

## Correção autorizada — ordem de locks nos writers de status de assinatura

Executada em 2026-12-18, entre T26 e T27, por autorização explícita do usuário: cancelamento, expiração e extensão de trial.

`cancel` e `setStatus` dos dois providers, `TrialExtension`, `ExpireTrialsCommand` e `TenantController::extendTrial` agora usam OrganizationWriteGuard: organização primeiro, depois assinatura relida com lock. A gravação usa a organização relida em cada tentativa, porque um model salvo em tentativa desfeita pareceria limpo e a repetição não gravaria o status; a instância do chamador é atualizada ao final. `cancel` passa a verificar suspensão sob lock. Gateway continua fora da transação.

Prova: `SubscriptionStatusConcurrencyIntegrationTest`, 12 casos: quatro writers contra confirmação nas duas ordens, sem rollback, e repetição após contenção gravando ambos os status. Antes da correção: 8 falhas no SQLite e 11 no MySQL. Quatro mutações mortas; a da extensão sobreviveu à primeira versão do teste de repetição, que foi reforçado.

Gates: F 1.898 passed/13.598 assertions, 7 skips preexistentes, exit 0; C MySQL 8.4 72 passed/623 assertions, exit 0, container removido; P exit 0. Sem revisão independente.

**Complemento autorizado em seguida:** `ReconcileAsaasRowJob::applyStatusDrift` e `resume` dos dois providers também adotaram o guard. Antes: 6 falhas no SQLite e 9 no MySQL nos casos novos; depois, 21/21 nos dois bancos. No `resume` Asaas a chamada remota continua fora do lock e nada consulta o banco após o commit local, para que uma falha tardia não cancele o recurso remoto em uso. Gates: F 1.907 passed/13.666 assertions, 7 skips preexistentes; MySQL 8.4 81 passed/691 assertions; P exit 0. Após esses gates, só a atualização em memória do `resume` mudou; ela foi reexecutada no filtro de billing/status e coberta pelos gates da T27.

Limite conhecido: `TenantController::reactivate` chama `resume` dentro de uma transação própria que lê antes de escrever. No MySQL a ordem de locks fica correta; no SQLite, sob contenção, pode falhar com banco bloqueado. Só afeta desenvolvimento local.
