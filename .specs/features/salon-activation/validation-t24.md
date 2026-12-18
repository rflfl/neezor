# Revisão independente T24

Base `b554f21f`, diff local. Escopo ACT-17/18/19 e T24; não valida T25/T26 nem a feature inteira.

## Cobertura

Evidências em `tests/Feature/Activation/ReadImportTest.php`:

| Critério / resultado | Assertion |
|---|---|
| Todas seis rotas: anônimo401/admin obrigatório403 antes de lookup | :62 `assertUnauthorized()`; :66–67 `assertForbidden()` UUID inexistente e real; :68–70 registro/quota/clientes intactos |
| Outro tenant e inexistente404 | :88–89 `assertNotFound()`; :91–92 ausência de email/path; :94–96 registro/quota/clientes intactos |
| Status e associação reavaliados | :106/110 `assertForbidden()` para suspenso e membership revogada; :111–113 estado/quota/clientes intactos |
| Outro admin mesmo tenant opera | :121 metadata200/ready/can_confirm; :127 rows200/email exato; :128 refresh revision2; :129 created1; :130–131 uploaded_by original e confirmed_by ator |
| Metadata sem internos/PII | :122 chaves exatas; :123–126 hashes/path/email ausentes |
| Paginação fixa100 e cobertura5000 | :149 per_page100/total5000/last_page50/count100; :154 sequência física por página; :155 nome exato; :158 sequência2..5001; :159 página51 vazia; :160 quota1 |
| Expiração24h sem scheduler e metadata200 | :184 metadata expired/can_confirm false/summary null; :185 estado DB expired; :186 rows409/preview_expired exato; :189 log sanitizado exato |
| Rows expira sozinho e410 precede409 | :197 rows409; :198 estado expired; :201 rows410/content_purged exato; :202 metadata200 expired |
| Confirmado retido legível e resumo pós-purga | :212 nome Ana após25h; :213 summary exato; :216 rows410; :217 metadata200/summary; :218 replay exato; :219 clientes1 |
| Envelope de paginação | :228 página0/-1/inválida422 invalid_envelope; :230–231 registro/quota intactos |

Reverse-map: :62–113 = ACT17/autorização e isolamento; :121–134 = T24/admin/resumo/PII; :149–161 = T24/paginação; :184–205 = ACT18/19/precedência e resumo; :228–231 = envelope de page positiva, escolha coerente com convenções existentes. Sem testes fora do escopo identificados.

## Sensor

Bootstrap alternativo e cópia de ReadImportAction em `/tmp/neezor-t24-sensor`. Mutação desativa checagem de purged_at. Teste test_rows_alone_apply_expiration_and_purged_content_has_precedence_over_expired falha em :187: esperado410, recebido409; 1 failure/4 assertions. Mutante morto; nenhuma alteração na árvore real.

## Lacuna inicial

Payload de rows tem chaves classification/reasons conferidas em :152, mas não seus valores. Falta caso de linha duplicate/error com classificação e razões exatas para distinguir serialização errada de create/[] em todas as linhas. Nenhum defeito funcional observado na implementação; pendência de suficiência antes do PASS final. Gates F/P serão anexados pelo executor.

## Reavaliação final

Lacuna fechada em ReadImportTest:168–175: counts3/1/1/1 e can_confirm false; :169–173 assertJsonPath(data, array exato) prova os valores normalizados de todas as três linhas, classificações create/duplicate/error e razões duplicate_in_file/invalid_phone; :174–175 zero clientes/quota1. Reverse-map: ACT-18/19 e contrato de prévia por linha em T24.

Sensor adicional em scratch substitui classificação por create e reasons por[] em todas as linhas. Teste novo falha na assertion data (:169), mutante morto. A árvore real permaneceu intocada. Sensor de precedência anterior continua aplicável (assertion hoje :201). Q ampliado69/5892 conferido em /tmp/neezor-t24-quick-final.log; Pint exit0 informado pelo executor.

**PASS de inspeção independente e sensores para T24.** Nenhuma lacuna restante identificada no escopo. Gate F é evidência separada do executor, ainda pendente de registro.

## Gates finais do executor

Log `/tmp/neezor-t24-full.log` conferido: 1.851 passed / 13.146 assertions, 7 skips preexistentes, 99.44s; exit0 informado pelo executor. Q69/5892 conferido; Pint nos seis PHP exit0 informado pelo executor. Estes gates são evidência do executor, separada da inspeção e sensores independentes acima. T24 pode ser concluída no escopo revisto; não representa verificação final da feature inteira.
