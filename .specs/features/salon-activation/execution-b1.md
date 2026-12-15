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
| ACT-02 legado fallback | `tests/Feature/Activation/UnlimitedCustomersTest.php:47` — `assertNull(...cap('customers'))`; linha 48 canAdd true | sem assinatura também ilimitado |

B: asserts de resultado persistido/valores, sem mocks de chamada; regressões existentes de 422/decisões/count preservadas sobre recurso finito. D: PHPUnit/RefreshDatabase/factories conforme AGENTS e regras locais. 8 casos novos; nenhum removido/pulado. Q: 53 testes/193 assertions passam; após substituir a antiga expectativa de query por uso persistido, CustomerApi 22/77 passa. F: 1595 passam, 7 skips preexistentes de recursos Jetstream desativados, 6274 assertions, exit 0. P e diff-check: exit 0. Baseline funcional anterior tinha 1587 casos passando esperados; +8 casos novos; nenhum removido. Sem desvio de spec.
