# Execução B1

Baseline de conteúdo anterior: `/tmp/neezor-activation-baseline-20261215T173734Z`; HEAD `51c0628b8ded6280db51afd222164f4974be4f9f`. Não faz parte dos commits.

## T01 — política permanente

Hipóteses: ACT-01–03 substituem o limite comercial antigo; testes genéricos de decisões finitas continuam sobre profissionais. Arquivos: política Domain/Billing, fachada PlanEntitlement, testes unitários/Activation e APIs Customer/PlanEntitlement e smoke Task16. Sucesso: null apesar de features legadas, Basic 100/1000 aceita próximo, uso contado e demais caps preservados.

Adequação A (suficiência) e C (necessidade; todas as linhas abaixo permanecem):

| Critério / mapa reverso | Evidência e assertion | Resultado da spec |
|---|---|---|
| ACT-01/03 cap legado | `tests/Unit/Domain/Billing/PlanFeaturePolicyTest.php:19` — `assertNull(PlanFeaturePolicy::cap('customers', $legacyCap))` | 0/100/1000/null sempre ilimitados |
| ACT-02 outros caps | `tests/Unit/Domain/Billing/PlanFeaturePolicyTest.php:24` — `assertSame(5, PlanFeaturePolicy::cap('professionals', 5))`; linhas 25–27 usuários/serviços | 5/3/20/null preservados |
| ACT-01 Basic 100/1000 | `tests/Feature/Activation/UnlimitedCustomersTest.php:40` — `postJson(...)->assertCreated()`; linha 41 `assertSame($size + 1, $rights->usage('customers'))` | próximo cliente criado |
| ACT-03 uso contabilizado | `tests/Feature/Activation/UnlimitedCustomersTest.php:35` — `assertSame($size, $rights->usage('customers'))`; linha 36 usageAll | uso 100/1000 |
| ACT-01 outros limites ainda bloqueiam | `tests/Feature/Api/PlanEntitlementTest.php:90` — `assertStatus(422)->assertJsonFragment(['error' => 'plan_limit_exceeded', 'resource' => 'professionals', 'limit' => 2, 'used' => 2])` | cap profissional mantido |
| ACT-02 legado fallback | `tests/Feature/Activation/UnlimitedCustomersTest.php:47` — `assertNull(...cap('customers'))`; linha 48 canAdd true | sem assinatura também ilimitado |

B: asserts de resultado persistido/valores, sem mocks de chamada; regressões existentes de 422/decisões/count preservadas sobre recurso finito. D: PHPUnit/RefreshDatabase/factories conforme AGENTS e regras locais. 8 casos novos; nenhum removido/pulado. Q: 53 testes/193 assertions passam; após substituir a antiga expectativa de query por uso persistido, CustomerApi 22/77 passa. F: 1595 passam, 7 skips preexistentes de recursos Jetstream desativados, 6274 assertions, exit 0. P e diff-check: exit 0. Baseline de execução da suíte anterior não medida; +8 casos novos na diff, nenhum removido. Sem desvio de spec.

## T02 — migration e catálogo inicial

Hipóteses: a migration deve ler SQL bruto para alcançar todos os estados sem scopes/eventos e não atualizar timestamps. Reversão é no-op por não existir cap histórico confiável. Arquivos: migration `2026_12_15_180000`, PlanDefaults (fonte do PlanSeeder existente), testes migration/seeder/defaults. Sucesso: somente a chave max_customers muda; novos seeds ilimitados; nenhum gateway.

| A: critério / C: mapa reverso (Keep) | Assertion com evidência | Outcome |
|---|---|---|
| ACT-02 ativos/inativos/arquivados/customizados | `tests/Feature/Activation/UnlimitedCustomerMigrationTest.php:42` — `assertSame($features, json_decode($after['features'], true))` | null, extras/5/3/20 intactos (4 casos) |
| ACT-02 preço/trial/demais colunas | mesmo arquivo:40 — `assertSame(array_diff_key($before, ['features' => true]), array_diff_key($after, ['features' => true]))` | igualdade integral |
| ACT-02 assinaturas/gateway | mesmo arquivo:43 — `assertSame($subscriptionBefore, $subscription->fresh()->getRawOriginal())`; :44 `Http::assertNothingSent()` | assinatura intacta, zero chamadas |
| ACT-02 features null | mesmo arquivo:51 — `assertSame(['max_customers' => null], json_decode(...))` | só chave ilimitada |
| Done when idempotência | mesmo arquivo:60 — `assertSame($before, DB::table('plans')->get()->toJson())` | segunda aplicação idêntica |
| Done when reversão | mesmo arquivo:69 — `assertSame($before, (array) DB::table('plans')->find($plan->id))` | sem caps inventados |

B: payload inteiro comparado, não apenas existência; C: 7 novos casos mapeados acima, defaults/seeder mantêm testes fortes de preço/trial/equipe; D: PHPUnit/RefreshDatabase/DataProvider e regras locais. Nenhum removido/desativado. Q 21/64; F 1602 passed, 7 skips preexistentes, 6293 assertions; P/diff-check exit 0. Fixture antes da migration usa refresh para comparar defaults SQL persistidos, preservando assertSame integral. Sem desvio.

## T03 — persistência e contratos de planos

Hipóteses: Plan continua com AsArrayObject; hooks só delegam normalização ao domínio, sem refatoração de billing. Arquivos: PlanFeaturePolicy, Plan, Store/UpdatePlanRequest, controllers Billing API/Admin, testes Contract/Plan/PlanManagement/Seeder/BillingController. Sucesso: ausente/null aceitos, finito 422, escrita interna e serialização ilimitadas; preço/trial/equipe preservados.

| A: critério / C: mapa reverso (Keep) | Assertion com evidência | Outcome |
|---|---|---|
| ACT-03 ausente/null create/update | `tests/Feature/Activation/PlanFeatureContractTest.php:31` — `assertRedirect()`; :33 `assertNull($saved->features->max_customers)` | aceitos, null (4 casos) |
| ACT-02 demais atributos | mesmo arquivo:34–37 — `assertSame(5, ...)`, `assertSame(20, ...)`, `assertSame(5990, ...)`, `assertSame(14, ...)` | preservados |
| ACT-03 cap finito create/update | mesmo arquivo:56 — `assertUnprocessable()->assertJsonValidationErrors('features.max_customers')`; :57 `assertSame($before, $plan->fresh()->getRawOriginal())`; :58 `assertDatabaseMissing(...)` | 422, sem alteração (4 casos) |
| ACT-03 chamada interna | mesmo arquivo:64 — `assertSame(['max_customers' => null, 'extra' => 'keep', 'max_services' => 20], ...)`; :67–68 null/keep após mutação | sempre null, extras intactos |
| ACT-03 serialização legado | mesmo arquivo:75 — `assertSame(['max_customers' => null, 'max_services' => 20, 'extra' => true], ...toArray()['features'])`; :76 raw 12 | saída normalizada sem escrita durante leitura |
| ACT-03 snapshot | `tests/Feature/Api/BillingControllerTest.php:174` — `assertNull($response->json('caps.customers'))`; :175–177 assertSame 5/3/20 | null e outros caps intactos |

B: valores completos e ausência de mutação, sem mocks; C: 10 novos casos mapeados, asserts genéricos de cast e auditoria mantidos sobre recursos finitos; D: convenções PHPUnit/RefreshDatabase. Nenhum teste removido/desativado. Pint ajustou 3 concatenações preexistentes no controller API para cumprir P, sem mudança semântica. Fixture de plano usa refresh antes do snapshot SQL integral. Q 10/49; F 1612 passed, 7 skips preexistentes, 6342 assertions; P/diff-check exit 0.

## T04 — superfícies e browser isolado

Hipóteses: reutilizar tokens/componentes existentes; `DESIGN.md` não existe na raiz nem foi localizado no repositório (`rg --files`). Arquivos: Welcome, Billing/Index, PlanChangeModal, Admin/Billing/Plans/Index; harness Browser/activation/plans.py + seed.php; PlanSurfacesTest; correção do snapshot para features parciais. Sucesso: catálogo/portal/admin ilimitados, campos removidos, POST/PUT sem cap finito. Sem gateway, SQLite/servidor efêmeros; harness bloqueia configuração cacheada e public/hot antes de migrar banco isolado.

Comando U criado: `python3 tests/Browser/activation/plans.py` (requer `npm run build`, Python Playwright e `/usr/bin/google-chrome`). Quatro cenários browser reais; banco privado temporário removido e processo servidor finalizado em finally. URLs externas bloqueadas no browser.

| A: critério / C: mapa reverso (Keep) | Assertion com evidência | Outcome |
|---|---|---|
| ACT-03 catálogo | `tests/Browser/activation/plans.py:56` — `expect(page.get_by_text('Clientes ilimitados', exact=True)).to_be_visible()` | texto explícito |
| ACT-03 admin criação | mesmo arquivo:61 — `expect(...'Max Customers'...).to_have_count(0)`; :69 `assert payload['features'].get('max_customers') is None`; :72 texto persistido | nenhum input/cap finito |
| ACT-03 admin edição | mesmo arquivo:75 — `expect(...).to_have_count(0)`; :78 `assert edited.value.post_data_json['features'].get('max_customers') is None` | nenhum cap finito |
| ACT-03 portal | mesmo arquivo:88 — `expect(page.get_by_text('3 / ∞', exact=True)).to_be_visible()`; :90–92 null/3/5 | uso 3, ilimitado, profissionais 5 |
| ACT-03 payload legado portal | `tests/Feature/Activation/PlanSurfacesTest.php:25` — `assertJsonPath('caps.customers', null)->assertJsonPath('usage.customers', 3)`; :26–27 users null/professionals5/services20/plans null | contrato completo, inclusive features parciais |
| ACT-03 admin catálogo legado | mesmo arquivo:36 — `where('plans.data.0.features.max_customers', null)->where('plans.data.0.features.max_professionals', 5)` | normalizado sem mudar outro cap |

B: assertions de UI, payload enviado e snapshot valores; não apenas chamada HTTP. C: 4 cenários browser e 2 integration novos ancorados ACT-03; D: PHPUnit/Inertia e browser real, imports casing correto. Regressão HTTP revelou acesso direto a chave max_users ausente; caps agora usam policy e coalescência, mantendo ausentes ilimitados. Admin Plans index é blob criado da versão HEAD com somente transformação feature; WT validada byte a byte contra mesma transformação da baseline do usuário, preservando handlers pré-existentes. F 1614 passed, 7 skips preexistentes; U 4/4; B imports/build exit 0; P/diff-check exit 0.

## T05 — OpenSpout e adapter privado

Hipóteses: API instalada 4.32.0 verificada no código vendor; fórmulas usam getValue, nunca getComputedValue. Arquivos: composer.json/lock, Domain/Imports/XlsxAdapter, testes XlsxAdapterTest/XlsxPrivateStorageTest. Sucesso: streaming primeira folha, números físicos, datas nativas e texto literal; close/finally e workspace privado eliminado em erro.

D: `php composer.phar validate --strict`, `php composer.phar check-platform-reqs`, `php composer.phar audit` retornam 0; audit sem advisories. Constraint ^4.32 e lock v4.32.0, somente um pacote instalado/zero updates. PHP do projeto segue ^8.3; pacote declara ~8.3.0 || ~8.4.0 || ~8.5.0. CLI verificado 8.4.28; runtime 8.3 não instalado, não alegar execução nele.

| A: critério / C: mapa reverso (Keep) | Assertion com evidência | Outcome |
|---|---|---|
| ACT-04 primeira folha/nome | `tests/Unit/Domain/Imports/XlsxAdapterTest.php:68` — `assertSame('Customers', $name)`; :69 rows exatas | segunda folha ignorada |
| ACT-04 linhas físicas/vazias | mesmo arquivo:75 — `assertSame([1, 2, 3], array_keys($rows))`; :76 vazio; :77 `assertSame(['Third'], $rows[3])` | sem renumerar |
| ACT-06 dados nunca executados | mesmo arquivo:83 — `assertSame('=1+1', $rows[1][0])` com cache 2 | expressão literal |
| Design datas nativas | mesmo arquivo:89 `assertInstanceOf(DateTimeInterface::class, ...)`; :90 `assertSame('2000-02-29', ...format('Y-m-d'))` | data real, não serial |
| Done when falha callback | mesmo arquivo:101 `assertSame(0700, fileperms(...) & 0777)`; :106 exception idêntica; :108 `assertSame([], glob(...))` | privado, falha propagada, cleanup |
| Done when falha open | mesmo arquivo:121 `assertNotNull($exception)`; :122 `assertSame([], glob(...))` | falha sem temporário abandonado |
| Design armazenamento default | `tests/Feature/Activation/XlsxPrivateStorageTest.php:28` — workspace em `app/private/imports/reader`, `assertSame(0700, ...)`; :31–32 rows exatas/workspace vazio | privado e limpo |

B: saída e arquivos/permissões observados; close em finally inspecionado no adapter, não só mock chamado. C: 6 unit + 1 integração, +7 casos; D: PHPUnit/convenções locais. Ajustes de fixture aprovados: estilo Excel de data explícito e linha vazia assertada por conteúdo/posição, sem shape não especificado. Q 7/18, D exit0; F 1621 passed, 7 skips preexistentes, 6381 assertions; P/diff-check exit0. Sem desvio de requisito.

## T06 — teto ZIP antes do parser

Hipóteses: ZipArchive expõe streams descompactados por índice; tamanhos declarados são apenas pré-checagem, nunca autoridade única. Arquivos: XlsxExpansionGuard, ImportFileException, XlsxAdapter; testes ExpansionGuard/ExpansionBoundary. Sucesso: soma declarada e real até 64 MiB inclusive; excesso 422/xlsx_expansion_limit antes de Reader::open, sem extração/temporários/cadastros.

| A: critério / C: mapa reverso (Keep) | Assertion com evidência | Outcome |
|---|---|---|
| ACT-04 64 MiB exatos | `tests/Unit/Domain/Imports/XlsxExpansionGuardTest.php:62` — validate retorna sem exceção (aceitação é o requisito); :64 arquivos intactos | aceito, sem extração |
| ACT-04 +1 byte/soma declarada | mesmo arquivo:53 — `assertSame(422, $exception->getStatusCode())`; :54 `assertSame('xlsx_expansion_limit', $exception->errorCode)` chamados por :69/:74 | rejeitado código exato |
| ACT-04 bytes reais, declaração falsa | mesmo arquivo:97 — `assertSame(1, $zip->statIndex(0)['size'])`; :99 usa assertions :53–54; provider :79 inclui uma entrada e soma de duas entradas | bytes reais >64 MiB rejeitados mesmo declarados abaixo |
| ACT-04 sem extração por path | mesmo arquivo:112 — `assertFileDoesNotExist($escape)`; :113 `assertSame(['paths.xlsx'], ...)` | paths ../ e absoluto nunca escritos |
| ACT-04 XLSX válido no limite | `tests/Feature/Activation/XlsxExpansionBoundaryTest.php:54–55` — `assertSame('Sheet1', $name)` e `assertSame([1 => ['name', 'phone']], $rows)`; :56 workspace vazio | aceito, conteúdo/nome preservados |
| ACT-04 antes de reader/temp | mesmo arquivo:80–81 — 422/código exato; :83 `assertDirectoryDoesNotExist($directory.'/private')`; workbook deliberadamente inválido | guarda ganha antes do parser |
| ACT-04 nenhuma escrita de cadastros | mesmo arquivo:57–58/:84–85 — `assertDatabaseCount('customers', 0)` / services0 | zero cadastros |

B: valores e estado de arquivos/banco, prova por fixture de metadata falsa e workbook inválido; C: 6 unit + 2 integration novos, todos ACT-04; D: PHPUnit/RefreshDatabase e gates do projeto. Q 15/42 (inclui regressões T05); F final 1629 passed, 7 skips preexistentes, 6405 assertions; P/diff-check/B imports/build exit0. ImportFileException fornece getStatusCode()=422/errorCode; envelope HTTP de importações será ligado em T18, sem antecipar rota nesta fase. Nenhum benchmark de 15s/128 MiB alegado; nenhum gateway nem banco compartilhado usado. Sem desvio.
