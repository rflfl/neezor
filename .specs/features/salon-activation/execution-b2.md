# Execução B2

Baseline herdada `/tmp/neezor-activation-baseline-20261215T173734Z`; início B2 `106da712`. Trabalho anterior preservado; stage explícito por path próprio.

## T07 — modelos administrativos

Hipóteses: modelos só contêm cabeçalhos; instruções por header HTTP (CSV) e folha separada (XLSX), sem linhas fictícias. Paths: ImportTemplate, ImportTemplateRequest, ImportController, routes/api.php, ImportTemplateTest. Sucesso ACT-04/06/07/17: downloads seguros, campos e instruções, 401/403/404, sem exportação.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| ACT-04 quatro formatos, headers | `tests/Feature/Activation/ImportTemplateTest.php:27` `assertOk()->assertDownload(...)`; :33 `assertSame($headers, str_getcsv(...))`; :44 `assertSame([1 => $headers], $rows)` | modelos clientes/serviços CSV/XLSX, apenas headers |
| ACT-06/07 instruções | mesmo arquivo :29 `assertSame(ImportTemplate::INSTRUCTIONS[$entity], rawurldecode(...))` | texto de campos/regras transmitido |
| Dados literais/privacidade | :34 `assertStringNotContainsString('PRIVATE', $content)`; :47 `assertStringNotContainsString('<f', ...)`; :53–54 counts | zero dados de cliente/fórmula, nenhum cadastro novo |
| ACT-17 | :59 `assertUnauthorized()`; :66 `assertForbidden()`; :72 `assertNotFound()` | 401/403/404 |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| :27–29,33–34,43–47,53–54 | ACT-04/06/07 modelos seguros e sem exportação | sim |
| :59,66,72 | ACT-17 e T07 contratos inválidos | sim |

B: conteúdo/estado e headers observados, não mocks. D: PHPUnit/RefreshDatabase/factory/actingAs conforme AGENTS e rules. 8 novos casos, nenhum removido/skip. Q 8/46 passa; F/P/review registrados abaixo. Sem desvio.

T07 gates: F 1637 passed, 7 skips preexistentes, 6451 assertions, exit 0; P e diff-check exit 0. Adequação A–D aprovada.

## T08 — cliente de importação

Hipóteses: normalizador independente do cadastro manual, opcionais ausentes null e conteúdo informado preservado; datas Excel nativas somente DateTime, nunca serial arbitrário. Paths: Domain/Customers/ImportCustomerNormalizer, Unit/Domain/Customers/ImportCustomerNormalizerTest e Feature/Activation/ImportCustomerNormalizationTest. Sucesso: ACT-06 e chave legada ACT-08 sem mutação.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| Nome vazio/255/256 e fórmula | `tests/Unit/Domain/Customers/ImportCustomerNormalizerTest.php:40` `assertSame($reasons, $result['reasons'])`; :44 `assertSame(trim(...), ...['name'])` (provider :16–18,31) | vazio/256 inválidos; 255 e literal aceitos |
| Telefone 10/11, +55 12/13, inválidos | :40–42 `assertSame($phone, $result['key'])`, phone persistível igual; provider :19–24 | só remove prefixo em 12/13, formato normalizado |
| Email opcional/válido/inválido | :40,45 `assertSame(..., ...['email'])`; provider :25–26,32 | inválido erro, informado preservado, vazio null |
| Data real ISO/BR, inválida, serial e nativa | :40,43 `assertSame($birth, ...['birth_date'])`; provider :27–30 | 2000-02-29, inválida/serial erro, Excel normalizado |
| Notes literal e opcional | :46 `assertSame(..., ...['notes'])` | fórmula preservada como texto; null quando ausente |
| Legado intocado | `tests/Feature/Activation/ImportCustomerNormalizationTest.php:19–23` `assertSame('11999998888', $result['key'])`, `assertSame($before, $customer->fresh()->getRawOriginal())`, count1 | normaliza sem escrever |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Unit :40–46 (18 variantes) | ACT-06 limites/opcionais/literal e ACT-08 telefone | sim |
| Integration :19–23 | ACT-08 legado preservado / nenhuma escrita | sim |

B: reasons/values/key e banco integral, sem mocks. D: PHPUnit/DataProvider/RefreshDatabase conforme regras locais. Fixture recarregada antes do snapshot SQL, para comparar defaults persistidos, sem enfraquecer assertSame. +19 casos; Q19/131 passa. Sem alteração de regras manuais; sem desvio.

T08 F repetido após fixture: 1656 passed, 7 skips preexistentes, 6582 assertions, exit 0. P/review exit0; adequação A–D aprovada.

## T09 — serviço de importação

Hipóteses: representação normalizada financeira em strings decimais, sem zero implícito; nome de exibição conserva caixa e acentos, chave ignora caixa/espaços. Paths: Domain/Services/ImportServiceNormalizer e testes Unit/Domain/Services/ImportServiceNormalizerTest, Feature/Activation/ImportServiceNormalizationTest. Sucesso ACT-07/08, sem categoria/fórmula alterada.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| Nome vazio/256; duração 4/481/fração/ausente | `tests/Unit/Domain/Services/ImportServiceNormalizerTest.php:38` `assertSame([$field => $code], $result['reasons'])`; :40 `assertNull(...)`; provider :15–20 | erro específico, ausência não vira zero |
| Duração 5/480, nome/espaços | :53–55 `assertSame([], ...['reasons'])`, `assertSame([...], ...['values'])`, `assertSame('corte feminino', ...['key'])`; provider :46 | inteiro exato; nome Corte Feminino |
| Preço ponto/vírgula/zero, negativo/milhar/3 casas/ausente/fórmula | :38,40,54; provider :21–25,46 | 1234.56 / 0.00 ou erro, nunca zero implícito |
| Percentuais 0/100, decimais, negativos/>100/ausência/soma99 | :38,40,54; provider :26–30,46 | percentuais explícitos, soma 100 |
| Nome 255, acentos e literal | :61 `assertSame([], ...)`; :62 `assertSame('pé', ...)`; :63 `assertNotSame(...)`; :64 `assertSame('=1+1', ...)` | 255 aceito; pé≠pe; texto literal |
| Categoria/comissão intocadas | `tests/Feature/Activation/ImportServiceNormalizationTest.php:23` `assertSame($before, $service->fresh()->getRawOriginal())`; :24 `assertSame(32.0, ...)`; :25–26 counts1 | registro original, 40% de 80=32; categoria existente preservada |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Unit :38,40 (17 variantes), :53–55 (3), :61–64 | ACT-07 e ACT-08 nome normalizado | sim |
| Integration :17,20–26 | ACT-07 sem categorias/comissão alteradas, ACT-08 original preservado | sim |

B: valores financeiros completos, códigos e banco integral; D: PHPUnit/DataProvider/RefreshDatabase conforme AGENTS/rules. Fixture reconhece categoria criada pelo ServiceFactory com count1 antes/depois, sem enfraquecer preservação. +22 casos; nenhum removido/pulado. Sem desvio.

T09 revisão final usa soma decimal textual exata, sem arredondar percentuais muito precisos para 100. Q22/49; F1678 passed, 7 skips preexistentes, 6631 assertions; P/review exit0. Adequação A–D aprovada.

## T10 — revisão sem escrita

Hipóteses: cabeçalho do modelo, campos opcionais vazios/trailing ausentes tratados como null; normalizadores T08/T09 são fonte de validação. Paths: ImportReviewParser, ImportDuplicateKeys e testes ImportReviewParserTest/ImportReviewEnvelopeTest. Sucesso: ACT-04–08 e isolamento, primeira ocorrência válida, nenhuma escrita. PHP 8.3 preservado (sem array_all).

A — suficiência (paths curtos abaixo relativos a tests/Feature/Activation/):

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| CSV UTF-8/BOM/vírgula/; e 1novo/1duplicado/1erro | `ImportReviewParserTest.php:58` `assertSame(['considered'=>3,'create'=>1,'duplicate'=>1,'error'=>1], $result['counts'])`; :59 `assertFalse(...)`; :61–65 linhas/classificações/códigos/notes | 3 linhas físicas, bloqueado, fórmula literal |
| Legado formatado/inativo/trashed e sem escrita | :66 `assertSame($before, $existing->fresh()->getRawOriginal())`; :67 `assertSame(1, Customer::withTrashed()->count())`; :68 services0 | original intacto |
| Primeiro válido, duplicado interno e vazias | :74–77 counts3/1/1/1, `[3,4,5]`, `['error','create','duplicate']`, reason duplicate_in_file | inválido não reserva chave; vazias não renumeram |
| Serviços caixa/espaços/acentos/tenant | :88–92 counts5/3/2/0, can_confirm true, classificações fixas e registro integral | Corte colide, pé≠pe, outro tenant não colide |
| Cliente outro tenant | :99 `assertSame(['considered'=>1,'create'=>1,'duplicate'=>0,'error'=>0], ...)`; :100 true | isolamento |
| Zero aptas | :106 counts0; :107 `assertFalse(...)`; :255 counts1/0/1/0 e :256 false | confirmação bloqueada |
| Multiline físico/literal | :113 `assertSame([2,4], ...)`; :114 `assertSame("a\nb", ...)` | conteúdo e linha física |
| UTF-8/cabeçalho/formato inválido | :129–133 422, código exato, customers0/services0 (5 variantes) | rejeição sem escrita |
| CSV 5 MiB/+1 e 5.000/+1 | :141–149 true/notes intactas/file_size_limit/zero; :159–168 counts5000/count5000/linha5001/row_count_limit/zero | fronteiras inclusivas |
| XLSX folha, vazias, datas nativas e literal | :184–189 sheet Clientes reais/linha3/=1+1/2000-02-29/true/zero | só primeira folha e valores corretos |
| XLSX 5.000/+1 e 5 MiB/+1 | :205–214 counts5000/linha5001/row_count_limit/zero; :236–247 filesize5242880/counts1/file_size_limit/zero | fronteiras inclusivas |
| Consultas em lotes | :255–257 counts1/0/1/0, false, customers501 | chave no segundo lote encontrada |
| Opcionais trailing | :263–266 reasons[], payload completo com nulls, create/true | ausência não é erro |
| Envelope antes de leitor/DB | `tests/Unit/Domain/Imports/ImportReviewEnvelopeTest.php:17–18` 422/invalid_format e :32–33 422/file_size_limit | rejeita sem depender de tenant/parser |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Integration :58–68,:74–77,:88–100,:106–114 | ACT-04–08 prévia/classificação/literal/duplicados | sim |
| :129–168,:184–189,:205–247 | ACT-04 formatos, limites, linhas e primeira folha | sim |
| :255–266 | ACT-05 zero aptas, ACT-06 opcionais, ACT-08 lotes | sim |
| Unit :17–18,:32–33 | ACT-04 rejeição antes de leitura | sim |

B: estado completo e valores fixos, sem mocks; C: cada caso mapeado; D: PHPUnit/RefreshDatabase/DataProvider, fixtures privadas e cleanup. A fixture de data XLSX usa estilo Excel explícito, como T05. Revisão corrigiu teste novo que tratava trailing opcionais como erro: ACT-06 os define opcionais; implementação e expectation agora preservam null, sem alterar teste preexistente. +23 casos, nenhum skip/remoção. Gate final abaixo; sem desvio.

T10 Q23/116; F final1701 passed, 7 skips preexistentes, 6747 assertions, exit0; P/review exit0. Adequação A–D aprovada.

## T11 — serialização de escritas por organização

Hipóteses: mesma conexão do tenant, primeira operação transacional UPDATE id=id, três tentativas Laravel apenas para contenção; callback sem I/O externo. Paths: OrganizationWriteGuard; Unit/Domain/Organizations/OrganizationWriteGuardTest; Integration/Activation/OrganizationWriteGuardIntegrationTest, guard-worker.php e run-guard-mysql.py. Sucesso: ACT-11 protocolo, ausência de tenant aborta, rollback/retry e exclusão em processos reais.

Runner C SQLite: `php artisan test --exclude-group=asaas-sandbox --filter=OrganizationWriteGuardIntegrationTest`. C MySQL: `python3 tests/Integration/Activation/run-guard-mysql.py` cria exclusivamente container mysql:8.4, porta aleatória 127.0.0.1, senha aleatória/arquivo0600, banco activation exclusivo, remove container e arquivos em finally. Sem conexão a 3306 compartilhada. Schema sintético inclui deleted_at para respeitar SoftDeletes do modelo real.

A — suficiência:

| Critério | Evidência / assertion | Outcome |
|---|---|---|
| Primeira operação UPDATE e transação mesma conexão | `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:61` `assertSame(1, $connection->transactionLevel())`; :70 `assertSame($expected, $queries[0])`; :71–72 committed/value7 | UPDATE organizations id=id primeiro, commit da callback |
| Tenant ausente/errado | `tests/Unit/Domain/Organizations/OrganizationWriteGuardTest.php:19` `assertSame('organization_write_tenant_required', ...)`; integration :95–97 mesmo código/value0 | callback não executada |
| Rollback | integration :84 `assertSame('rollback', ...)`; :86 `assertSame(0, ...value('value'))` | nenhuma escrita parcial |
| Retry limitado | :111–114 database is locked/attempts3/value0 | três tentativas e rollback integral |
| Retry bem sucedido | :129–131 result0/attempts3/value1 | tentativas anteriores não persistiram |
| Processos separados, ambas ordens | :153 `assertFileDoesNotExist(...second.entered)`; :159 exit0; :161–163 `assertSame(['seen'=>0], ...)`, `assertSame(['seen'=>1], ...)`, `assertSame(2, ...value)` | segundo só lê depois do commit do primeiro; total2 |

C — necessidade:

| Assertions | Mapa reverso | Keep |
|---|---|---|
| Unit :19 | T11 tenant obrigatório | sim |
| Integration :61–72,:84–86,:95–97,:111–114,:129–131 | T11 primeira escrita/rollback/retry limitado, ACT-11 coordenação | sim |
| :153–163 (2 ordens) | ACT-11 serialização, T11 C | sim |

B: SQL real mais estado persistido, não apenas chamada mock; duas conexões/processos e barreiras. D: PHPUnit/DataProvider, banco sintético em arquivo e MySQL descartável, sem sleeps longos, finally cleanup. Q8/28; MySQL C7/27 passam. +8 casos, nenhum removido/skip. P/review exit0; sem desvio. Isso prova guard básico, não antecipa cenários de billing/importação T25/T26.

T11 F final1709 passed, 7 skips preexistentes, 6775 assertions, exit0; P/review e C dos dois drivers exit0. F anterior carregara argumentos antigos enquanto harness ganhava suporte MySQL; repetido sobre versão estabilizada. Container inexistente após finally confirmado. Adequação A–D aprovada.

## T12 — snapshot corrente (implementado; gate MySQL bloqueado)

Retomados CurrentEntitlementSnapshot, unit e registro isActive do guard encontrados fora do baseline privado (manifesto confirmado). Sem alteração em baseline billing/docs. Snapshot exige guard ativo na conexão do tenant, relê organização/assinatura latest(id) com FOR UPDATE e planos ordenados por ID com sharedLock; fallback slug inclui busca negativa. Nenhum uso de relação pré-carregada.

A/C adequação: `tests/Feature/Activation/CurrentEntitlementSnapshotIntegrationTest.php:33–35` assinatura substituída após preload resulta ID novo/cap7 (ACT-11); :43–44 update direto resulta cap9 com modelo anterior cap2; :52–54 fallback sem assinatura resulta plano/cap4; :61–63 ausência resulta null/[]; :71 planos IDs crescentes sem repetição; :80–81 uso1 exclui softdelete e customers ilimitados; :87–90 snapshot fora da transação é recusado. `tests/Unit/Domain/Billing/CurrentEntitlementSnapshotTest.php:19` rejeita antes de DB. `tests/Integration/Activation/OrganizationWriteGuardIntegrationTest.php:69–77` cap7, consulta assinatura antes de planos/order by, assertions MySQL FOR UPDATE/sharedLock pendentes de execução nesse banco. Todos necessários para T12/ACT-11; payloads com valores fixos; padrão PHPUnit/RefreshDatabase. +9 casos; nenhum removido/skip. Fixture inicial nova corrigida para substituir assinatura (schema impõe unique organization_id), sem modificar expectativas preexistentes.

Q8/18; C SQLite8/30 (inclui processos reais ambas ordens do guard); P e diffcheck exit0. C MySQL atual BLOQUEADO: runner falha antes de criar container, Docker Desktop CLI/binário direto EIO exit126; socket /var/run/docker.sock curl7/ECONNREFUSED; sem podman/rootless ou daemon alternativo. Nenhum container criado. Pass MySQL T11 não é evidência MySQL T12. Não concluída nem commitada; falta executar C MySQL8.4 descartável depois de recuperar infraestrutura.

T12 F estável: `php artisan config:clear` + `php artisan test --exclude-group=asaas-sandbox` exit0:1718 passed,7 skips preexistentes,6796 assertions (64.77s); log privado /tmp/neezor-t12-full.log. P/review exit0. C MySQL continua único bloqueio operacional; adequação de locks nesse driver ainda sem comprovação atual.

### T12 — desbloqueio C e conclusão

Desvio técnico aprovado pelo root: MySQL8.4 em processo oficial temporário substitui transporte container devido Docker EIO; driver, SQL, isolamento e asserts iguais. Helper validou checksum oficial, dependências locais, PDO real VERSION8.4.13 (build8.4.13.1), bind127.0.0.1/porta48907/datadir próprio em/tmp/neezor-mysql84-rkeupF/data. Nenhuma configuração/instalação global ou banco compartilhado.

Runner mantém Docker padrão e adiciona `--isolated-server-config`: exige loopback/porta dedicada não3306/versão8.4, cria schema activation_<random> próprio, credenciais0600, DROP em finally. Comando real: `python3 tests/Integration/Activation/run-guard-mysql.py --isolated-server-config /tmp/neezor-mysql84-rkeupF/connection.json`: exit0,8 passed/32 assertions, inclusive ordem de consultas, FOR UPDATE/sharedLock reais e processos concorrentes ambas ordens. Database temporário descartado pelo runner; processo/datadir pertencem ao helper e cleanup coordenado pelo root. Não foi usado container nesta execução. Python compile/diffcheck0. Sem lógica PHP alterada após F estável1718/6796; F não repetido. T12 Done; adequação A–D aprovada. Próximas corridas completas billing/import pertencem a T25/T26.
