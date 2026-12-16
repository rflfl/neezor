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
