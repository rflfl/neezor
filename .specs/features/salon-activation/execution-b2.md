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
