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
