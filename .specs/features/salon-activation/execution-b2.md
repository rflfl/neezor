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
