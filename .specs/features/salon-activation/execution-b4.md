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
