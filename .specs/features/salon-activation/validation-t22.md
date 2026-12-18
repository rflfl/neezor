# Revisão independente T22

Escopo: diff local sobre f95b3734 em `feat/public-booking-customers`; somente cliente público (ACT-01, ACT-08 e ACT-11). Não representa aprovação da feature inteira.

## Evidências

| Critério | Assertion e resultado esperado |
|---|---|
| Reusar normalização legado/inativo | PublicCustomerGuardTest.php:45 `$this->assertSame($customer->id, Appointment::firstOrFail()->customer_id)` |
| Preservar cadastro | PublicCustomerGuardTest.php:47 `$this->assertSame($before, $customer->fresh()->getRawOriginal())` |
| Consentimento associado | PublicCustomerGuardTest.php:46 `assertSame($customer->id, CustomerConsent::firstOrFail()->customer_id)` |
| Sem PII pública | PublicCustomerGuardTest.php:42 chaves exatas; :43–44 `assertStringNotContainsString` nome/email existentes |
| Basic >1000 | PublicCustomerGuardTest.php:58 `assertCreated()`; :65 `assertSame(1002, Customer::count())` |
| Isolamento/soft delete | PublicCustomerGuardTest.php:60–64 `assertNotSame` IDs outro tenant/excluído, tenant exato e `assertTrue(trashed())` |
| Corrida público primeiro | PublicCustomerIntegrationTest.php:71 `assertSame(['status'=>409,'code'=>'preview_changed'],$result)`; :72 count 1 |
| Importação primeiro | PublicCustomerIntegrationTest.php:74–75 `assertSame(2,created/count)`; :81 nome Ana preservado |
| Ambas ordens, guard/barreira | PublicCustomerIntegrationTest.php:63–67 processo concorrente bloqueado e exit 0; worker confere guard ao criar |
| Eventos depois do guard | PublicCustomerGuardTest.php:49 `Event::assertDispatched(... !OrganizationWriteGuard::isActive(...))` |
| Validação existente consentimento | PublicBookingTest.php:188 `assertUnprocessable()` e :189 appointments 0 |
| Slot ocupado | PublicBookingTest.php:207 `assertUnprocessable()` e :208 appointments 1 |
| Status organização | PublicBookingTest.php:67 `assertNotFound()` somente GET; POST não coberto inicialmente |

As assertions acima se restringem aos requisitos de T22 e às regressões do contrato público. Nenhuma mutação em testes reais, nenhuma assertion enfraquecida.

## Sensor

Cópia da classe em `/tmp/neezor-t22-sensor/ResolvePublicCustomerAction.php`, carregada por bootstrap alternativo antes de autoload; árvore real intocada. Mutação: igualdade da chave normalizada substituída por `false`. PHPUnit com APP_KEY efêmera, filtro `test_normalized_legacy_customer_is_reused_without_overwrite_or_public_pii`: exit 1, 1 failure, 5 assertions, falha na linha 45 (cliente criado 2 em vez de reutilizar 1). Mutante morto.

## Reavaliação final

As duas lacunas foram fechadas sem enfraquecer testes existentes:

| Assertion (PublicCustomerGuardTest.php) | Mapeamento reverso | Resultado exigido |
|---|---|---|
| :75 `assertCreated()`; :77 `assertSame($existing->id, Appointment::firstOrFail()->customer_id)` | T22 validação permissiva e reuso literal existentes | abc123 aceito e cliente correto reutilizado apesar do cadastro 123 |
| :78 `assertSame($before, $existing->fresh()->getRawOriginal())`; :79 count 2 | ACT-08 preservação | Cadastro original intacto, sem duplicação |
| :81 `assertCreated()`; :84 `assertSame('xyz123', $created->phone)`; :85 nome Input; :86 count 3 | T22 telefone permissivo não colide por dígitos inválidos | Nova identidade literal aceita e persistida |
| :93 `assertNotFound()`; :95–97 counts zero; :98 `Event::assertNotDispatched` | ACT-01 status organização preservado | Suspenso retorna 404 sem efeitos |

Reverse-map restante: assertions de :41–49 correspondem a ACT-08/reuso e privacidade T22; :58–66 a ACT-01/isolamento T22; IntegrationTest :63–83 a ACT-11/serialização e resposta pública; PublicBookingTest consentimento/slot/status correspondem à regressão do contrato existente exigida em T22. Todas permanecem necessárias; nenhuma assertion tautológica identificada.

Q final conferido em `/tmp/neezor-t22-quick-final.log`: 20 passed, 97 assertions, sem warnings/falhas. A rodada independente anterior sem .env apresentou warnings de ambiente, resolvidos pela configuração de teste efêmera; não representa defeito do produto.

**PASS de inspeção independente e sensor para T22.** Nenhuma lacuna funcional/cobertura restante identificada no escopo revisto. Gate F e concorrência MySQL devem ser registrados pelo executor separadamente antes de marcar T22 Done; não foram presumidos por este relatório. A feature inteira ACT-01–19 continua sujeita ao Verifier final com o sensor abrangente previsto em tasks.md.

## Gates finais registrados pelo executor

F: 1.812 passed / 7.386 assertions, 7 skips preexistentes, exit0 (`/tmp/neezor-t22-full-final.log`). C: MySQL8.4.11, 25 passed / 169 assertions, zero warnings/falhas, exit0 (`/tmp/neezor-t22-mysql-final.log`); container removido pelo runner. Q20/97, P/imports/build e whitespace aprovados. A inspeção independente e sensor acima são do Verifier; estes gates são evidência do executor, não uma nova revisão independente. T22 concluída; a feature inteira permanece em execução.
