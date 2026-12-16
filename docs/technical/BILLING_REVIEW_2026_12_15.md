# Revisão de billing — 2026-12-15

Escopo: console super-admin, catálogo de planos, configurações Asaas, cadastro de
meios de pagamento no portal do cliente e ciclo de trial. Revisão de código,
testes automatizados e navegação com banco SQLite isolado em `/tmp`.

## Correções realizadas

| Área | Falha encontrada | Comportamento corrigido |
| --- | --- | --- |
| Ações sobre empresas | A tela enviava visitas Inertia para endpoints que respondem JSON. | Usa o cliente da API e recarrega as informações após sucesso. |
| Modal de ações | Um estado interno de envio nunca era liberado após erro. | O carregamento acompanha a requisição; erros aparecem dentro do modal e permitem nova tentativa. Dias fracionados e motivos com espaços insuficientes são recusados na tela. |
| Extensão do trial | O término era substituído por hoje + dias, podendo reduzir o prazo restante. | Soma os dias a `max(agora, trial_ends_at)`. Ex.: faltam 14 dias e são adicionados 7 → restam 21 dias. |
| Trial já expirado | A suspensão automática impedia estender o trial. | Restaura `subscription.status = trialing` e `organization.status = trial` quando a suspensão tem expiração comprovada no audit log. Suspensão administrativa, histórico de pagamento e assinatura remota impedem essa retomada. |
| Integridade do trial | Extensão e auditoria eram persistidas separadamente. | Atualização e audit log compartilham uma transação. Uma falha de auditoria desfaz a extensão. As implementações manual e Asaas compartilham `TrialExtension`. |
| Scheduler de expiração | A consulta inicial podia ficar desatualizada após uma extensão; a auditoria podia falhar depois de suspender a conta. | Relê e bloqueia a assinatura, verifica novamente status e prazo e persiste a expiração junto da auditoria. |
| Pix Automático | A resposta não continha `method`, exigido pelo modal para mostrar o QR Code. | Retorna `method = pix_automatico`. O polling também encerra quando a autorização expira e ao fechar o modal. |
| Cadastro de planos | `await router.post/put` liberava o indicador antes de a visita terminar; alguns erros de campos ficavam invisíveis. | Usa `onFinish`, impede envio duplicado e exibe erros de slug, nome, preço e descrição. |
| Configurações Asaas | Alterar somente sandbox não habilitava Salvar; erros apagavam as credenciais digitadas. | Troca de ambiente habilita Salvar e os campos de credenciais são limpos somente após sucesso. |

A retomada de trial suspenso exige que o último evento relevante seja
`subscription.trial_expired` e corresponda ao mesmo prazo. Suspensões sem essa
evidência continuam bloqueadas. Nenhuma migration é necessária.

## Tratamento dos achados

Atualização posterior em 2026-12-16: os três achados restantes foram tratados.
O preço contratado é persistido na assinatura, incluindo o preço de uma troca
agendada. Checkout, reativação, portal, MRR e reconciliação usam esses valores;
alterar o catálogo não reajusta assinaturas existentes. O checkout rejeita IDs
que não correspondam ao plano atual e planos inativos/arquivados, e o provedor
confere novamente o ID antes de iniciar a cobrança. O DTO Asaas preserva os
centavos e o comparador arredonda para centavos inteiros.

A migração `2026_12_16_000002` registra os preços locais disponíveis no momento
da aplicação. Ela não altera cobranças remotas nem recupera um histórico de
preços que o sistema não armazenava. Eventuais divergências anteriores no
Asaas continuam a ser sinalizadas para análise.

Atualização em 2026-12-16: o provedor manual foi desativado. Configurações e
registros legados passam a resolver para Asaas; a migração atualiza os registros
sem ativar cobranças. Isso elimina o cenário manual/Asaas descrito no primeiro
achado. O tratamento posterior dos outros itens está descrito acima.

Os achados abaixo descrevem o estado na revisão original. A atualização acima
registra o tratamento posterior do provedor manual. A aprovação dos testes
originais não cobria esses contratos.

### P1 — Ações podem usar o provedor global em vez do provedor da empresa

[BillingServiceProvider](../../app/Providers/BillingServiceProvider.php) resolve a
interface `BillingProvider` por `billing.default`. Os controllers
[do cliente](../../app/Http/Controllers/Api/BillingController.php) e
[do super-admin](../../app/Http/Controllers/Admin/TenantController.php) usam essa
instância nas alterações de plano e, no admin, suspensão/reativação.

Com `BILLING_DRIVER=manual` e uma assinatura `provider=asaas`, o caminho manual
altera o banco sem executar a atualização/cancelamento remoto. O resolver
`BillingProviderResolver::for($organization)` já existe, mas esses métodos não o
utilizam. Próxima correção: resolver por organização e testar os endpoints com
provedor global diferente do provedor da assinatura, verificando chamadas remotas.

### P1 — Editar o preço do catálogo não sincroniza assinaturas remotas

[PlanController::update](../../app/Http/Controllers/Admin/Billing/PlanController.php)
atualiza o registro compartilhado do plano. Assinaturas e o portal passam a ler o
novo preço, enquanto o Asaas mantém o valor anterior. O job de reconciliação
somente registra `subscription.asaas_price_drift`; não corrige o valor remoto.

É necessário definir a política de reajuste de assinaturas existentes
(manter o preço contratado ou aplicar o reajuste no próximo ciclo) e persistir
essa decisão com processamento remoto recuperável. Hoje, editar o catálogo não
garante alteração efetiva da cobrança.

### P2 — O plano enviado no cadastro do pagamento é ignorado

[SubscribeRequest](../../app/Http/Requests/SubscribeRequest.php) exige `plan_id`,
mas o controller não o passa ao provedor.
[AsaasBillingProvider::resolvePlanForSubscribe](../../app/Services/Billing/AsaasBillingProvider.php)
escolhe o plano atual da assinatura/empresa e não verifica atividade/arquivamento
nessa resolução. Uma requisição com outro plano existente pode ser aceita e
cobrar pelo plano atual. O contrato deve exigir que o ID corresponda ao plano
atual ou aplicar explicitamente a seleção validada antes de iniciar a cobrança.

### P2 — A reconciliação perde os centavos do valor remoto

[AsaasSubscription](../../app/Services/Asaas/Dto/AsaasSubscription.php) converte
`value` para inteiro em reais.
[ReconcileAsaasRowJob](../../app/Jobs/ReconcileAsaasRowJob.php) multiplica esse
inteiro por 100. Uma cobrança correta de R$ 59,90 vira 5.900 centavos e gera um
alerta falso contra um plano de 5.990 centavos. O valor precisa preservar os
centavos e ter testes com preços fracionados.

## Validação

Validação da continuação em 2026-12-16: 220 testes focados aprovados (722
assertions), 23 testes de integração/guard aprovados e três cenários no navegador
aprovados. O catálogo foi alterado de R$ 59,90 para R$ 99,90; o portal preservou
R$ 59,90 no contrato e o checkout rejeitou outro `plan_id` com HTTP 422. Logs em
`/tmp/neezor-billing-contract-focused-final.log`,
`/tmp/neezor-billing-contract-integration.log` e
`/tmp/neezor-billing-policy/browser-report.json`.

Validação da revisão inicial:

- Testes de regressão reproduziram a soma incorreta de dias, a rejeição do trial
  expirado e a persistência indevida após falha de auditoria antes das correções.
- Regressões cobrem provedores manual/Asaas, preservação de bloqueios
  administrativos, histórico de pagamento, rollback da extensão/expiração e
  extensão ocorrida entre a consulta inicial e o processamento do scheduler.
- Navegador com backend e SQLite isolados: extensão de trial válido e expirado;
  erro 422 seguido de nova tentativa; criação, edição e arquivamento de plano;
  alteração exclusiva de sandbox e persistência após reload.
- Os seis cenários de navegação passaram na execução final, sem erros de
  JavaScript capturados. Relatório: `/tmp/neezor-billing-review/browser-report.json`.
- Pix no navegador usa respostas simuladas: QR Code, autorização expirada e nova
  tentativa. O contrato real do provedor é coberto pelo teste que exige `method`.
  Cartão e boleto têm cobertura automatizada existente; não houve cobrança real
  de cartão nesta revisão.
- `npm run check:imports`, `npm run build` e verificação de whitespace executados.
- Suíte completa final: **1.595 testes aprovados, 8 ignorados, 6.272 assertions**.
  Inclui testes existentes contra o sandbox Asaas. A primeira execução ficou
  limitada pelo DNS do sandbox; a repetição com rede disponível passou.
- Logs e evidências locais: `/tmp/neezor-billing-review/`,
  `/tmp/neezor-billing-final-tests.log`, `/tmp/neezor-billing-build.log`.
