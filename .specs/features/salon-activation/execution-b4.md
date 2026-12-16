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
