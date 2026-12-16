# Execução B3 — P3

## T13 — admissão persistente em janela móvel

Hipóteses: admissão é chamada antes do parsing/transação da carga; segundos Unix em UTC definem janela `(agora - duração, agora]`. Guard organizacional existente serializa pares na mesma organização de forma conservadora. Nenhum conteúdo pessoal é armazenado nos eventos.

Paths: Domain/Imports/ImportAttemptQuota, migration import_attempts, Feature/Activation/ImportAttemptQuotaTest e harness Integration/Activation guard existente. Sucesso: ACT-17, limites10/3600s e30/60s, fronteiras móveis, isolamento, persistência anterior ao trabalho, recusa429 com Retry-After, último slot concorrente único.

A — suficiência (assertions e outcomes):

| Critério | Evidência | Outcome |
|---|---|---|
| Limites e resposta | `tests/Feature/Activation/ImportAttemptQuotaTest.php:40` `assertSame(429, $exception->getStatusCode())`; :41 `assertSame((string) ($seconds - 1), (string) $exception->getHeaders()['Retry-After'])`; :43 `assertSame($limit, ...count())` | 11ª/31ª recusadas, sem evento adicional |
| Janela móvel exata | mesmo arquivo :46 `assertSame($limit, ...count())`; :47 `assertSame(now()->timestamp, ...max('attempted_at'))` | primeiro evento expira exatamente após3600/60s; demais continuam ocupando janela |
| Pares/operação e consumo prévio | :69 `assertSame('parsing_failed', ...)`; :71 `assertSame(1, ...where('organization_id', $other->id)->count())`; :72 count13; :73 count10 | outro ator/org/operação admitidos; falha posterior não desfaz tentativa |
| Concorrência real | `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:184` exit0; :188 `assertSame(['admitted', 'rejected'], $results)`; :189 `assertSame(10, ...count())` | apenas uma última vaga admitida por processos separados |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :40–47, :69–73 | T13 / ACT-17 cotas móveis por par, consumo e recusa | sim |
| Integration :184,:188–189 | T13 / ACT-17 admissão atômica | sim |

B: resultados HTTP e eventos persistidos, não mocks; D: PHPUnit/RefreshDatabase/DataProvider conforme AGENTS. Quatro casos novos, sem remoções/skips. Guard inclui barreiras reais já existentes; teste adicional disputa última vaga com dois processos. C SQLite9/34 e MySQL8.4.13 real9/36 passam. MySQL usa transporte isolado temporário aprovado, config `/tmp/neezor-mysql84-rkeupF/connection.json`, runner `python3 tests/Integration/Activation/run-guard-mysql.py --isolated-server-config ...`; schema próprio descartado. Nenhuma alteração global. Q3/14; P/review0. F estável1722 passed/6814 assertions,7 skips preexistentes, exit0 (log privado `/tmp/neezor-t13-full.log`). Adequação A–D aprovada. Sem desvio de produto.

## T14 — provider Manual

Hipóteses/paths/sucesso: startTrial/changePlan são writers locais; somente ManualBillingProvider, OrganizationWriteGuard e testes Feature/Activation/ManualBillingEntitlementGuardTest e harness guard são necessários. Relê plano/status/assinatura com snapshot antes de decidir; fallback e plan_id no mesmo commit, agendamento protegido, sem gateway. R0 e extendTrial do usuário preservados.

Necessidade técnica: signup chama startTrial antes de estabelecer tenant e console admin limpa tenant. Entrada explícita interna `runForOrganization(Organization, callback)` instala contexto temporário e restaura finally, delegando a run estrito; não altera current_organization_id nem autorização dos controllers. Root confirmou abordagem. Sem exposição de ID arbitrário HTTP.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| startTrial relê destino e cria atomicamente | `tests/Feature/Activation/ManualBillingEntitlementGuardTest.php:26` `assertSame($plan->id, $subscription->plan_id)`; :27 `assertSame('fresh-slug', $org->fresh()->plan)`; :28 `assertNull(TenantManager::getCurrentTenant())` | ID e slug corrente, contexto nulo restaurado |
| Decisão agendada corrente | mesmo arquivo :41 `assertSame($current->id, $result->plan_id)`; :42 `assertSame($next->id, $result->scheduled_plan_id)`; :43 `assertSame('2027-01-01 00:00:00', ...)`; :44 basic; :45 contexto anterior | status alterado no DB prevalece sobre relação antiga; fallback atual preservado |
| Troca imediata e fallback | :56 `assertSame($next->id, $result->plan_id)`; :57 `assertNull($result->scheduled_plan_id)`; :58 `assertSame('new-fallback', ...)` | atualização conjunta usando plano relido |
| Plano recém-inativado / erro | :71 `assertSame(0, ...count())`; :73 `assertSame($previous, TenantManager::getCurrentTenant())` | rejeitado sem assinatura, contexto restaurado |
| Retry/contexto nulo | `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:213` `assertSame(3, $attempts)`; :215 `assertNull(...)` | três tentativas e restauração mesmo em erro |
| Writer concorrente real | mesmo arquivo :240 `assertTrue($writer->isRunning())`; :241 `assertSame('', ...getOutput())`; :245 `assertSame(['plan_id'=>2,'fallback'=>'pro'], ...)`; :246–247 DB2/pro | bloqueia no guard e atualiza ambos atomicamente após liberação |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :26–28,:41–45,:56–58,:71–73 | T14/ACT-11 releitura corrente, decisão, fallback e contexto | sim |
| Integration :213–215,:240–247 | T14/ACT-11 protocolo concorrente/retry | sim |

B: valores persistidos completos/decisão real; D: PHPUnit, RefreshDatabase no Feature; retry foi localizado no Integration com banco real fora da transação RefreshDatabase, pois Laravel não repete transação aninhada após erro de contenção. Fixture do worker recarrega Organization persistida (model sintético exists=false não permite fresh), mantendo assertions integrais. +6 casos, nenhum removido/skip. Q15/56, C SQLite11/43, MySQL8.4.13 isolado11/45 passam; provider existente Q43/66 passa. P/review0. F estável1728 passed/6836 assertions,7 skips preexistentes,exit0; log privado `/tmp/neezor-t14-full.log`. Adequação A–D aprovada. Staging Manual exclui integralmente hunk extendTrial preexistente, WT preservado.

## T15 — provider Asaas

Hipóteses/paths/sucesso: somente startTrial/changePlan em AsaasBillingProvider, Feature/Activation/AsaasBillingEntitlementGuardTest e harness guard; gateway existente permanece fora de guard/retry. Relê organização/assinatura/destino na unidade local para imediato/agendado e fallback conjunto. Sem corrigir R0/preço, TrialExtension/Pix preservados.

A — suficiência (arquivo Feature abaixo é tests/Feature/Activation/AsaasBillingEntitlementGuardTest.php):

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| Criação corrente/contexto | Feature :37 `assertSame($plan->id, $subscription->plan_id)`; :38 `assertSame('fresh-slug', $org->fresh()->plan)`; :39 `assertNull(...)` | assinatura e fallback correntes/contexto restaurado |
| Agenda corrente | Feature :52–56 `assertSame($current->id, ...plan_id)`, `assertSame($next->id, ...scheduled_plan_id)`, prazo2027-01-01, fallback basic, contexto anterior | assinatura relida e agendamento protegido |
| Troca imediata | Feature :67–69 plan_id next, scheduled null, fallback new-fallback | ambos persistidos atomicamente |
| Plano inativado / erro | Feature :82 count0; :84 contexto anterior | criação recusada sem efeito |
| Releitura depois de gateway | Feature :95 `assertFalse(OrganizationWriteGuard::isActive($org->id))`; :102–105 plan atual/agenda next/prazo2027-02-01/fallback basic; mock :94 `once()->with('sub_fake', $next->price_cents)` | gateway único fora do guard e decisão local após mudança de status |
| Destino inativado durante chamada | Feature :124 `assertSame($current->id, $subscription->fresh()->plan_id)`; :125 `assertNull(...scheduled_plan_id)` | recusa sem alteração local |
| Writer em dois processos | `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:246–253` `assertTrue($writer->isRunning())`, output vazio antes release, exits0, `assertSame(['plan_id'=>2,'fallback'=>'pro'], ...)`, banco2/pro | manual/Asaas aguardam guard, fallback e plano juntos |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :37–39,:52–56,:67–69,:82–84 | T15/ACT-11 criação/releitura/imediato/agendado/contexto | sim |
| Feature :94–105,:124–125 | T15/ACT-11 gateway fora e revalidação posterior | sim |
| Integration :246–253 (provider Asaas) | T15/ACT-11 writer concorrente | sim |

B: estado persistido e payloads definidos, não apenas mocks; D: PHPUnit/RefreshDatabase, mock AsaasClient e DTO existente, nenhum gateway real. Harness tem Http::preventStrayRequests, conexão default somente no processo isolado para lookup pré-gateway legítimo e remoto null. Q20/80 (inclui regressões AsaasChangePlan e C SQLite12/50), C MySQL8.4.13 isolado12/52; P/review0. +7 casos, nenhum removido/skip. F estável1735 passed/6865 assertions,7 skips preexistentes,exit0; log privado `/tmp/neezor-t15-full.log`. Adequação A–D aprovada. Staging provider exclui hunks preexistentes extendTrial e subscribePix. Sem desvio.

## T16 — scheduler

Hipóteses/paths/sucesso: ApplyScheduledPlanChangesCommand seleciona candidatos sem lock e decide somente dentro do guard. CurrentEntitlementSnapshot inclui scheduled_plan_id na mesma consulta compartilhada ordenada de planos, evitando segunda aquisição fora de ordem. Tests/Feature/Activation/ScheduledPlanEntitlementGuardTest e harness guard cobrem aplicação, candidato adiado/removido e destino ausente. Mantida regra existente de aplicação por vencimento, sem introduzir filtro novo de status/preço ou gateway.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| Aplicação/plano/fallback/limpeza | `tests/Feature/Activation/ScheduledPlanEntitlementGuardTest.php:29–32` `assertSame($next->id, $sub->plan_id)`, scheduled id/data null, `assertSame('next', $org->fresh()->plan)` | atualização conjunta e agendamento removido |
| Período/preço/audit/contexto | mesmo arquivo :33–38 `assertSame(now()->toDateTimeString(), ...start)`, end+month, price12345, metadata exata system/source/from/to/data, contexto anterior | efeitos existentes preservados e timestamp da agenda capturado sob lock |
| Candidato não mais devido / removido | :62 `assertTrue($changed)`; :63 plano anterior; :64–65 id/data futuro ou null conforme cenário; :66 fallback anterior; :67 audit0 | nenhum plano aplicado depois de adiar/remover entre seleção e lock |
| Aplicação e limpeza ausente serializadas | `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:260–261` writer running/output vazio; :272 `assertSame($expected, json_decode(...))`; :273–274 plano/fallback do DB | dois processos: scheduler espera guard; destino999 limpa agenda sem mudar plano1/basic; destino2 aplica plano2/pro; ambos exit0 |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :29–38,:62–67 | T16/ACT-11 releitura, efeitos e candidato stale | sim |
| Integration :260–274 (scheduler/schedulerMissing) | T16/ACT-11 todos os writers de agenda sob guard | sim |

B: banco/audit/payloads completos, não mocks; D: PHPUnit/RefreshDatabase/DataProvider, cenário ausente usa schema sintético sem FK para representar legado; processos reais SQLite/MySQL isolados. +5 casos, nenhum removido/skip. Q17/88 (C SQLite14/64 incluído), C MySQL8.4.13 isolado14/66, P/review0. F estável1740 passed/6903 assertions,7 skips preexistentes,exit0; log privado `/tmp/neezor-t16-full.log`. Adequação A–D aprovada. MySQL temporário continua ativo na configuração aprovada; runner descarta schema de cada execução, sem alterar serviço global. Sem desvio de produto.

## T17 — edição global de plano

Hipóteses/paths/sucesso: PlanController.update relê somente Plan com lock exclusivo; valida impacto/preço sobre model corrente e persiste/audita na unidade local. Apenas PlanController, Feature/Activation/PlanEntitlementLockTest e harness guard. Sem guard organizacional, enumeração de organizações ou lock reverso. Contagem/soma MRR existentes permanecem agregados sem locking read de assinantes.

Auditoria de rejeição preservada: a transação retorna ValidationException como resultado depois de inserir plan.update_rejected; a exceção é lançada após commit para manter o evento de rejeição anterior, sem persistir mutação do plano.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| Plano corrente/sem assinantes/ilimitados | `tests/Feature/Activation/PlanEntitlementLockTest.php:31–32` SQL não contém organizations/subscriptions; :33 `assertSame(8, ...max_services)`; :34 null customers; :35 price12000; :37 before.name=current; :38–39 after cap8/customersnull | cap global sob plano corrente, sem enumerar/lockar tenants |
| Preço/MRR relido | mesmo arquivo :52 `assertSame(21000, ...price_cents)`; :54–55 before20000/after21000 | delta corrente1000 permitido, stale11000 não usado |
| Rejeição/audit existente | `tests/Feature/Admin/PlanManagementTest.php:394` mensagem exata de rejeição; :405 reason mrr_threshold_exceeded; :408 threshold; :410 impacto | sem perda de auditoria ao entrar em transação |
| Shared versus exclusivo real | `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:260–264` writer running/output vazio e exits0; :276 `assertSame(9, ...['max_services'])`; :279–280 SQL sem organizations/subscriptions; :282 `assertStringContainsString('for update', $queries[0]['query'])` MySQL | editor aguarda leitor compartilhado e obtém exclusivo somente Plan |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :31–39,:52–55 | T17/ACT-11 direitos globais/estado corrente e regras preço/MRR preservadas | sim |
| Admin existente :394,:405,:408,:410 | T17 preservação de efeitos atuais | sim |
| Integration :260–282 (planEditor) | T17/ACT-11 SQL exclusivo sem lock reverso | sim |

B: valores de cap, auditoria completa e SQL real, não só chamadas; D: PHPUnit/RefreshDatabase e harness processos reais. +3 casos, nenhum removido/skip. Q28/132 (inclui regressões de planos); C SQLite15/74 e MySQL8.4.13 isolado15/77; P/review0. F estável1743 passed/6926 assertions,7 skips preexistentes,exit0; log privado `/tmp/neezor-t17-full.log`. Adequação A–D aprovada. HTTP Gate/requests existentes preservados; worker interno usa Gate explícito apenas no processo de teste e validated fixture, nunca request externo. Sem gateway. Sem desvio.

## T18 — preparação e POST imports

Hipóteses/paths/sucesso: migration imports/import_rows, ImportBatch/ImportRow, PrepareImportAction, PrepareImportRequest, ImportController.store, routes/api.php e Feature/Activation/PrepareImportTest. Reusa parser/normalizadores/quota/guard/snapshot existentes, sem cadastro na prévia. Ready só é observável após commit de batch e todas as linhas, arquivo privado já persistido. Upload original ancora 24h/48h; nome original não retido. Arquivo/revisão têm hashes SHA256 e snapshot de plano/cap preservado para confirmação.

A — suficiência (paths de Feature abaixo = tests/Feature/Activation/PrepareImportTest.php):

| Critério | Evidência / assertion | Outcome |
|---|---|---|
|201 revisão inteira/ator/tenant/prazos| Feature :45 `assertCreated()->assertJsonPath('state','ready')->assertJsonPath('revision',1)` e counts1/1/0/0; :47–51 uploaded_by/organization_id/upload agora/24h/48h | batch pronto com revisão completa e relógio original |
| Privacidade/hash/literal/nenhuma escrita | :52 existe; :53 visibility private; :54 sem nome original; :55 sem private_path HTTP; :56 SHA256 arquivo; :58–61 linha2/create/=1+1/reasons[]; :62–63 cadastros0 | armazenamento privado, sem execução de fórmula nem cliente/serviço |
| Linhas inválidas/duplicadas | :70 counts3/1/1/1 e can_confirm false; :72 classificações; :73 números2/3/4; :74 duplicate_in_file; :75 cliente0 | erro é linha pronta para revisão, não falha HTTP |
| Envelope/códigos/limites | :86 status422/code provider invalid_headers/invalid_format/row_count_limit/invalid_utf8; :87–89 batch0/files[]/cliente0; :94 file_size_limit; :95 erros entity_type/file | rejeição sem publicar carga; códigos do ImportFileException preservados |
| Auth/tenant/cota | :101 unauthorized; :104 attendant403; :106 semtenant403; :107 attempts0; :116 status429/Retry-After/code import_rate_limit; :117–118 batch0/files[] | autorização antes do conteúdo/cota; excesso antes de parser |
| Falha banco/cleanup/log | :123 Log.warning exige só keys import_id/organization_id/code prepare_failed; :129 status503/exactJSON sanitizado; :130–133 batch0/rows0/files[]/attempts1 | exceção com SECRET PII SQL não vaza; tentativa anterior permanece |
| Serviços financeiros | :142 created/can_confirm/create1; :144 values exatos Corte/30/45.50/40/60; :145–146 service/category0 | valores completos preservados sem criação |
| Falha storage | :156 status503/exactJSON; :157–159 batch0/rows0/customer0 | não publica antes da persistência privada |
| XLSX primeira folha/literal | :175 created/sheet Clientes/count1; :176 =1+1; :177 cliente0 | primeira folha e texto literal |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :45–63,:70–75,:142–146,:175–177 | ACT-04–08/T18 contrato/revisão sem escrita | sim |
| :86–95 | ACT-04/T18 formatos, envelope e limites | sim |
| :101–118 | ACT-17/T18 autorização/cota | sim |
| :123–133,:156–159 | ACT-19/T18 falha/cleanup/privacidade | sim |

B: banco/arquivo/valores reais e HTTP exatos, mocks só falhas de storage/log; D: PHPUnit/RefreshDatabase/DataProvider, storage fake privado e XLSX real com cleanup finally. Correções de fixtures novas: código UTF-8 existente é invalid_utf8; nome normalizado persistível de duração é duration_minutes. Sem alteração de regra ou de teste preexistente. +13 casos, sem remoção/skip. Q13/90 e P/review0. T18 não exige novo C (não confirma cadastros; guard já provado); F estável1756 passed/7016 assertions,7 skips preexistentes,exit0; log privado `/tmp/neezor-t18-full.log`. Adequação A–D aprovada. Sem desvio.

## T19 — confirmação transacional/idempotente

Hipóteses/paths/sucesso: ConfirmImportAction/ImportOperationException/ImportReviewHash, ConfirmImportRequest/ImportConfirmationResource/ImportController/route, PrepareImportAction (hash canônico e metadados seguros), Feature/Activation/ConfirmImportTest e PrepareImportTest, Integration/Activation/ConfirmImportIntegrationTest + confirm-worker + filtro do runner MySQL. Nada de I/O externo no guard/retry; hash do arquivo calculado fora; dentro: snapshot corrente, import locking read, revisão/hash/expiração, chaves normalizadas reais including trashed, lote/cap, inserts e resumo no mesmo commit.

Revisão normalizada canônica ordena chaves de objetos recursivamente, preservando ordem das listas/linhas. Necessário porque JSON nativo do MySQL reordena propriedades: C detectou também diferença na ordem do resumo entre primeiro retorno e replay. Ação agora retorna o resumo relido do DB já no primeiro commit, sem enfraquecer assertSame. Primeira execução CMySQL falhou nessa igualdade; repetição passou após correção. Falha tardia retorna resumo vencedor se a reaquisição do guard encontrar confirmed; nunca sobrescreve confirmação com failed. Falha da própria gravação do estado failed continua retornando503 sanitizado.

A — suficiência (Feature = tests/Feature/Activation/ConfirmImportTest.php):

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| ACT-09/12 2/1 e original trashed/inativo preservado | Feature :52 `assertOk()->assertJsonPath('considered',3)->assertJsonPath('created',2)->assertJsonPath('duplicates',1)` e tipo/state; :53 count3 incltrashed; :54 `assertSame($before, ...getRawOriginal())`; :55 confirmed_by | exatamente2 criadas/1duplicada, original intacto |
| ACT-10 replay durável/pós-conteúdo | :60 `assertExactJson($summary)` após remover arquivo/linhas e3dias com revision99; :61 summary igual; :62 count3 | replay precede expiração/revisão e não acessa conteúdo |
| ACT-12 reenvio e422 zero aptas | :69 counts2/0/2/0; :70 nothing_to_create422 | novo envio não cria novamente |
| ACT-11/18 integridade/conflitos | :94 status409 e códigos revision_mismatch/preview_expired/preview_changed para revisão, prazo, novo legado formatado, linha e arquivo alterados; :95 contagem0 ou único concorrente; :96 confirmednull; :97 estado ready/expired/stale | nenhuma carga parcial, revisão antiga mantida |
| ACT-05 erros | :103 status422 preview_has_errors; :104 count0 | servidor bloqueia linhas inválidas |
| ACT-11 cap corrente/batch/uso | :122 status409/200; :123 usage+2 ou usage; :125 preview_changed; :127 created2; :128 preço40.00 | limites1/2/null e usoexistente1, sem confiar snapshot antigo |
| ACT-09 falha segundo insert/recuperável | :136 warning apenas keys permitidas; :143 exact503/import_unavailable; :144 count0; :145 failed; :146 confirm_failed; :147 confirmednull; :148 arquivo existe | rollback integral e conteúdo recuperável, sem PII SQL |
| ACT-17 revisão/auth/tenant/cota | :157 invalid_envelope422; :163 outrotenant404; :165 attendant403; :167 anonymous401; :168 count0; :177 429/Retry-After/import_rate_limit; :178–179 count0/ready | autorização e cota antes de carga |
| ACT-19 autoria/logs | :188 info exactctx ID/org/actor/type/state/counts; :190 uploaded_by original; :191 confirmed_by novo admin; :197 expired info exactctx; :199–201 expired409/stateexpired/count0 | logs sem valores pessoais, autor e executor distintos |
| ACT-01 Basic ilimitado | :216 created2; :217 existing+2 (providers100/1000) | importação permitida além do limite antigo |
| ACT-10/11 falha tardia concorrente real | `tests/Integration/Activation/ConfirmImportIntegrationTest.php:56–57` segundo processo running/output vazio enquanto primeiro segura escrita; :60,:64 exits0; :67 `assertSame($winner, ...)`; :68–70 created2/duplicates0/count2; :72 confirmed; :73 failurenull; :74 summaryigual; :75 actor | mesma prévia só carrega uma vez; após rollback/falha primeira tentativa, segunda confirma e recuperação preserva winner |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Feature :52–70,:94–104 | ACT-05/08/09/10/11/12/18 revisão/imutable/dup/replay | sim |
| :122–148 | ACT-09/11/19 cap/rollback/privacidade | sim |
| :157–179 | ACT-17 contratos auth/cota/revisão | sim |
| :188–217 | ACT-01/09/19 autoria/ilimitados/logs | sim |
| Integration :56–75 (hold/fail) | ACT-09/10/11 e T19 falha tardia vs vencedor | sim |

B: conteúdo/payloads e estado persistido, nenhum mock substitui atomicidade; D: PHPUnit/RefreshDatabase e SQLite arquivo + MySQL8.4 real isolado, processos/barreiras, schemas migrados completos exclusivos, teardown db:wipe só na conexão criada pelo harness e DROP schema pelo runner. Nunca3306 compartilhado. Logs de preparação enriquecidos com ator/tipo/estado/counts para cumprir ACT-19, mantendo exclusão de exceção/path/conteúdo; assertion prévia enriquecida sem remover checks. Q34/228 (Prepare13 + Confirm19 + CSQLite2/24), CMySQL17/101 (guard15/77 + confirm2/24) passou; repetição final de C sobre código estável passou17/101 (34.60s), log privado `/tmp/t19-cmysql-final.log`. P/review0. +21 casos, sem skip/remoção. F estável1777 passed/7154 assertions,7 skips preexistentes,exit0 (68.39s); log privado `/tmp/neezor-t19-full.log`. Adequação A–D aprovada; T19 Done.


## Handoff técnico B3 → B4

T13–T19 concluídos, sem avançar B4. Próxima T20 RefreshImportAction. Model é ImportBatch (`imports`), com rows/revision; revisão usa ImportReviewHash::make(review) canônico e deve ser reutilizado no refresh. Arquivo local privado `imports/{organization}/{uuid}.{format}`; uploaded/expires/purge imutáveis, manter format/file_hash. Rows persistem line_number/classification/values/reasons; parser key não é coluna. Confirmação retorna resumo persistido do DB desde a primeira resposta para preservar igualdade exata sob JSON MySQL. Failed/stale exigem refresh; confirmed replay precede revisão/prazo/arquivo. Resource sem wrapper data.

Entradas internas billing/admin/commands usam runForOrganization(Organization autorizado) para contexto temporário/restauração; run(int) continua exigindo tenant corrente estrito. Snapshot inclui plano corrente e agendado em sharedLock ordenado único. Editor global só trava Plan.

Runner MySQL agora filtra OrganizationWriteGuardIntegrationTest|ConfirmImportIntegrationTest; teste confirm usa migrations completas no schema exclusivo criado pelo runner, db:wipe só nessa conexão e DROP no finally do runner. SQLite confirma em arquivo independente. Processo MySQL8.4.13 temporário continua ativo/PID10291/porta48907; config `/tmp/neezor-mysql84-rkeupF/connection.json`; cleanup do servidor pertence ao root. Nenhum serviço global alterado.

Baseline manifest SHA256: somente STATE/tasks, providers Manual/Asaas e Plans/Index diferem do snapshot inicial, todos por mudanças feature autorizadas; demais paths anteriores idênticos. Hunks TrialExtension/Pix continuam fora dos commits. Sem stash/reset/restore/gitaddall. Sete commits atômicos; index vazio ao fechar. Sem desvio de produto; transporte MySQL oficial temporário é o desvio técnico já aprovado devido Docker EIO. Verifier independente permanece para após o último lote.
