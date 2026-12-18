# Ativação do salão — Tasks

**Status:** Approved — usuário confirmou “sim” em 15/12/2026. **Design:** [design.md](design.md), aprovado em 15/12/2026. Tasks aprovadas; execução inteira e delegação low autorizadas. T01–T06 concluídas no lote B1; T07–T38 pendentes, validação independente da feature ainda não executada.

## Execution Protocol

Ativar `tlc-spec-driven` pelo nome e seguir Execute/Critical Rules. Se indisponível, parar e informar. Spec é a fonte dos resultados esperados; testes não reproduzem fórmulas da implementação. Cada tarefa inclui implementação, seus testes, gate e um commit atômico `feat(activation): TNN <resultado>` (ou `test/docs` conforme conteúdo).

Autorização persistente: subagentes com reasoning low para leituras e implementação. Seis lotes de fases inteiras (6, 6, 7, 7, 6 e 6 tarefas); trabalhadores estritamente sequenciais, sem agentes aninhados. O orquestrador recebe resumo com tarefas/commits, testes e bloqueios antes de despachar o próximo. Não abrir lote seguinte com falhas. Ferramentas de todas as tarefas: shell/arquivos/git; skill `tlc-spec-driven`; UI também lê `DESIGN.md`. Não há browser MCP: QA usa Playwright Python/Chrome locais.

Antes de Execute, capturar baseline de status/diff/conteúdo, incluindo não rastreados, fora dos arquivos de produto e sem commit. Preservar trabalho anterior, especialmente `resources/js/Pages/Admin/Billing/Plans/Index.vue` e providers dirty. Stagear somente hunks próprios; nunca `git add -A`, stash, reset ou commit de baseline do usuário. Hunk inseparável é bloqueio a resolver, não autorização para incorporar trabalho anterior. Billing R0 está fora do escopo.

Após último commit: Verifier fresco automático, independente dos autores, recebe spec/diff/testes e `validate.md`; registra `validation.md` com ACT-01–19, evidência `file:line`/assertion/outcome, gates e sensor em cópia descartável (sem tocar a árvore real). Usar ≥5 mutações nos caminhos críticos; sobreviventes geram correções e nova verificação, no máximo três ciclos. Verifier não implementa correções. Não declarar Done sem PASS.

## Test Coverage Matrix

> Generated from codebase, project guidelines, and spec — confirm before Execute. Guidelines: `AGENTS.md`, `.agents/rules/rules.md`, `phpunit.xml`, `composer.json`, `package.json`. Amostra: `CustomerApiTest`, `ServiceApiTest`, `PlanEntitlementTest`, `PublicBookingTest`, `ReportsTest`, `Admin/PlanManagementTest`. PHPUnit/RefreshDatabase/factories/actingAs/relógio controlado são o piso; todas as ramificações/arestas da spec são o alvo. Testes são co-localizados na **mesma tarefa**, nos diretórios existentes de testes, não necessariamente ao lado do PHP.

| Code Layer | Required Test Type | Coverage Expectation | Location Pattern | Run Command |
|---|---|---|---|---|
| Domínio | unit + integration | Todas as regras/arestas ACT; valores esperados fixados na spec; rollback, tenant e falhas | `tests/Unit/Domain/**`, `tests/Feature/Activation/**` | Q e F |
| HTTP/policy/writers existentes | integration | Cada rota: sucesso, validação, estados, autenticação e tenant; regressões das permissões atuais | `tests/Feature/Api/**`, `tests/Feature/Admin/**`, `tests/Feature/PublicBookingTest.php` | F |
| Persistência/migration | integration | Dados legados, índices, relações, transições, preservação de colunas e falhas | `tests/Feature/Activation/**` | F |
| Concorrência | integration multiprocessos | Dois processos/conexões reais; ambas ordens; SQLite em arquivo e MySQL 8.4 isolado | `tests/Integration/Activation/**` | C |
| Vue | e2e + integration HTTP | Fluxos feliz/erro/retomada/tenant, texto seguro, acessibilidade básica e contrato de payload | `tests/Browser/activation/**` (novo), testes HTTP afetados | U e F e B |
| Dependência/config/documentação | none (build/audit/manual) | Compatibilidade e comandos verificáveis; documentação fiel à evidência | manifests, docs, `.specs` | D/B ou revisão |

### Entradas e resultados por critério

| AC | Inputs/cenários obrigatórios | Expected outcome independente | Tasks |
|---|---|---|---|
| ACT-01 | Basic com 100 e 1.000 clientes; manual/público/importação | Próximo permitido; profissionais continuam limitados | T01,T02,T19,T22,T25 |
| ACT-02 | Planos novo/legado/customizado/inativo/arquivado, features extras | Só max_customers=null; preços/trial/equipe/assinaturas intactos; zero gateway | T01,T02,T03 |
| ACT-03 | Portal/admin; campo ausente/null/inteiro finito; chamada interna | Ilimitados/null, uso contado, finito 422, input removido | T01,T03,T04 |
| ACT-04 | CSV UTF-8/BOM/vírgula/`;`, XLSX duas folhas/vazias, tamanho/linhas exatos e +1, ZIP 64 MiB e excesso/declaração falsa | Modelos seguros; primeira folha nomeada; linhas físicas corretas; rejeição sem cadastros, ZIP antes de abrir parser | T05,T06,T07,T10,T13,T18 |
| ACT-05 | Novo+duplicado+erro; zero aptas; 5.000 linhas paginadas | Classificação/motivo por linha, contagens corretas, nenhuma escrita; confirmação bloqueada | T10,T18,T19,T24,T34 |
| ACT-06 | Nome vazio/255/256; telefone 10/11 e prefixo 55; email/data real/ausente/inválida; fórmula | Regras exatas, opcional preservado, texto não executado | T08,T10,T18 |
| ACT-07 | Duração 4/5/480/481/fracionária, preço ponto/vírgula/milhar/negativo/3 casas/ausente, percentuais limites/soma | Inválidos viram erro sem zero implícito; sem categoria/comissão alterada | T09,T10,T18 |
| ACT-08 | Formatação/prefixo legado, inativo/trashed, duplicatas internas, outro tenant; Corte/pé/pe | Primeiro válido apto, demais duplicados; acentos distintos; original intocado | T08,T09,T10,T19,T21,T22 |
| ACT-09 | 2 aptas+1 duplicada; falha no segundo insert/armazenamento | Commit 2/1 e responsável ou zero inserts; sem efeitos financeiros | T19,T23,T25 |
| ACT-10 | Duplo clique, resposta perdida, repetição concorrente/pós-purga | Mesmo resumo persistido, uma carga | T19,T25,T35 |
| ACT-11 | Mudança de chave/cap/revisão; duas cargas; manual/público concorrentes; mudança de plano compartilhado | Tudo recusado e refresh exigido, ou lote integral dentro do cap; nenhum excesso/duplicação | T11,T12,T14–T17,T19,T20,T21,T22,T25,T26 |
| ACT-12 | Duas novas+uma duplicada; confirmar/repetir/reenviar | 2 criadas/1 duplicada; replay igual; reenvio 0/3; original preservado | T19,T24,T25,T34 |
| ACT-13 | Organização incompleta e configuração em visitas diferentes | Cinco itens e destinos existentes, importação opcional, navegação livre | T29,T30,T32,T33 |
| ACT-14 | Dados prévios válidos/inválidos; open/copy antes/depois dos mínimos | Itens calculados; 409 com faltantes ou marco explícito; sem afirmar compartilhamento | T29,T30,T32,T33 |
| ACT-15 | completed novo/concorrente; cancel/no-show/pagamento; legado incluindo trashed; edição/exclusão posterior | Marco único now independente de pagamento; legado preexisting_unknown/null; marco não apagado | T27,T28,T36 |
| ACT-16 | Hide/reabrir/login/trocar organização; atendente | Preferência usuário–org persistente, sem concluir itens; atendente sem roteiro | T31,T32,T33,T36 |
| ACT-17 | Anônimo/atendente/outro tenant em todas rotas, troca de tenant; 10/11 e 30/31 tentativas na fronteira móvel | 401/403/404 sem vazamento; 429+Retry-After sem carga; leitura não consome upload | T07,T13,T18,T20,T24,T30,T31,T35 |
| ACT-18 | Relógio 24h/47h/47h30/48h, refresh, falha parcial/scheduler parado, replay confirmado | Expira sem scheduler; refresh não muda prazo; remove arquivo/linhas; resumo idempotente permanece; falhas observáveis | T20,T23,T24,T35,T37 |
| ACT-19 | Confirmada/falha/expirada; parser/SQL com PII na exceção | Apenas IDs/tipo/estado/contagens/códigos; sem PII/path/token ou resumo pessoal | T18,T19,T23,T24,T35,T37 |

## Gate Check Commands

> Generated from codebase — confirm before Execute. Não existem `npm run lint` nem PHPStan configurados; não inventar esses gates. Nenhum comando abaixo foi executado nesta fase documental.

| Gate Level | When to Use | Command |
|---|---|---|
| Q — Quick | Após regra isolada, filtro real do teste escrito na tarefa | `php artisan test --exclude-group=asaas-sandbox --filter=<classe-ou-método-da-tarefa>` |
| F — Full | Cada tarefa PHP/HTTP/persistência; fim de cada fase | `php artisan config:clear` seguido de `php artisan test --exclude-group=asaas-sandbox` |
| P — PHP style | Todo PHP alterado, apenas paths próprios | `vendor/bin/pint --test <paths-PHP-da-tarefa>` |
| B — Build | Cada tarefa Vue e fim de fase com UI | `npm run check:imports` seguido de `npm run build` |
| D — Dependency | T05, lock e compatibilidade PHP 8.3 | `composer validate --strict`, `composer check-platform-reqs`, `composer audit` |
| C — Concurrency | T25/T26 e cada writer com teste multiprocesso | PHPUnit existente via Q/F; executar também harness da tarefa com SQLite em arquivo e container MySQL 8.4 novo, dois processos e barreiras |
| U — Browser/UAT | Cada tarefa UI e T34–36 | Playwright Python/Chrome locais, script criado junto à primeira UI; comando exato registrado na tarefa ao criar harness, não existe script npm e2e hoje |
| Review | Documentos/evidência | `git diff --check` e revisão contra spec/design; não substitui gates de produto |

C e U usam infraestrutura local disponível, mas ainda não possuem runner desta feature. T04/T11 criam os respectivos harnesses junto ao primeiro comportamento e registram comandos exatos; isso é entrega planejada, não comando de repo já existente. Sem gateway/cobrança real; excluir `asaas-sandbox`, mocks de gateway. MySQL: container efêmero, credenciais descartáveis, porta aleatória em loopback, banco exclusivo e cleanup; nunca acessar 3306/instância compartilhada. Não declarar PostgreSQL comprovado.

## Execution Plan

Fases e tarefas executam em ordem. Dependência explícita é o predecessor imediato (cadeia conservadora, inclui pré-requisitos transitivos); não há setas implícitas ou paralelismo.

```text
P1/B1: T01 → T02 → T03 → T04 → T05 → T06
  ↓
P2/B2: T07 → T08 → T09 → T10 → T11 → T12
  ↓
P3/B3: T13 → T14 → T15 → T16 → T17 → T18 → T19
  ↓
P4/B4: T20 → T21 → T22 → T23 → T24 → T25 → T26
  ↓
P5/B5: T27 → T28 → T29 → T30 → T31 → T32
  ↓
P6/B6: T33 → T34 → T35 → T36 → T37 → T38
```

## Task Breakdown

Cada linha é um entregável coeso, não uma tarefa por arquivo. Paths de novas classes abaixo são contratos do Design; nomes de testes novos são livres dentro do padrão indicado. Em cada tarefa com testes, registrar contagem baseline/final e casos adicionados; nenhum teste removido/desativado silenciosamente. Done when = outcome da coluna passa, testes da mesma linha passam e todos os gates indicados retornam zero. `I` = integration, `U+I` = unit e integration, `E+I` = browser e integration HTTP. Gates referenciam a tabela acima; P aplica a qualquer PHP tocado.

### P1 — Política comercial e leitores seguros (6 tarefas)

| ID | Objetivo / files / reuso | Tests + outcome (Done when) | Depends on | Gate |
|---|---|---|---|---|
| T01 | Política permanente de clientes ilimitados em `Domain/Billing` e fachada `PlanEntitlement` existente | U+I: cap null mesmo feature legada, uso contado; Basic 100/1.000 aceita próximo, outros caps preservados (ACT-01–03) | — | Q,F,P |
| T02 | Migrar todos Plan e corrigir `PlanSeeder`; migration só features.max_customers | I: ativos/inativos/arquivados/customizados null, extras/preço/trial/assinaturas intactos; idempotência e reversão sem caps inventados; zero gateway | T01 | F,P |
| T03 | Normalizar persistência/requests/resources/snapshots de planos via `Domain/Billing`; reusar controllers existentes | I: ausente/null aceito, finito 422, chamada interna null, serialização sem feature finita; demais atributos intactos | T02 | F,P |
| T04 | Portal/catálogo/admin mostram ilimitados; remover input em `Pages/Admin/Billing/Plans/Index.vue` preservando hunks dirty; criar harness browser isolado | E+I: render null/uso, input inexistente, submissão não reintroduz cap; script/comando U documentados; mocks sem gateway | T03 | U,F,B |
| T05 | Instalar adapter OpenSpout em `Domain/Imports`, composer constraint ^4.32/lock 4.32.0, temporários privados | U+I: leitor fecha em finally/falha, PHP mínimo 8.3 preservado, células não executadas; audit sem vulnerabilidade aplicável antes de adotar | T04 | D,Q,F,P |
| T06 | Guarda ZIP pré-reader no adapter XLSX | U+I: soma declarada e bytes reais ≤64 MiB, excesso 422 xlsx_expansion_limit antes de open, sem extração por path/temporário abandonado | T05 | Q,F,P |

### P2 — Modelos, validação e coordenação (6 tarefas)

| ID | Objetivo / files / reuso | Tests + outcome (Done when) | Depends on | Gate |
|---|---|---|---|---|
| T07 | Endpoint templates CSV/XLSX clientes/serviços, requests/policy/rota junto ao controller fino | I: download seguro/cabeçalhos/instruções, texto literal, entidades/formatos inválidos 404 e 401/403; nenhum dado do tenant exportado | T06 | F,P |
| T08 | Normalizador/validador de cliente em `Domain/Customers` usado por importação | U+I: todos limites ACT-06, formatos legado/+55, datas reais/Excel, opcionais e literal de fórmula; sem alterar regras manuais | T07 | Q,F,P |
| T09 | Normalizador/validador de serviço em `Domain/Services` usado por importação | U+I: ACT-07 completo, ausência não vira zero, espaços/caixa normalizados, pé≠pe, percentuais/comissão intactos | T08 | Q,F,P |
| T10 | Parser/classificador de revisão em `Domain/Imports`, consultas de chaves normalizadas em lotes incluindo trashed/inativos | U+I: CSV variantes/UTF-8, primeira folha nomeada, vazias/número físico, cabeçalho e 5 MiB/5.000 exatos/+1; primeiro válido; legado formatado e outro tenant; nenhuma escrita | T09 | Q,F,P |
| T11 | `OrganizationWriteGuard::run` e harness multiprocessos; reusar conexão/tenant existentes | U+I multiprocessos: primeira operação UPDATE org, falta tenant aborta, rollback, retry limitado, duas conexões SQLite em arquivo; registrar runner C | T10 | C,F,P |
| T12 | Snapshot de direitos corrente sob guard em `Domain/Billing` | U+I: org→assinatura latest(id) FOR UPDATE→plan sharedLock→carga; múltiplos planos ID crescente, fallback slug/ausência protegidos, nenhuma relação/cache stale | T11 | Q,F,P,C |

### P3 — Writers de planos e confirmação (7 tarefas)

| ID | Objetivo / files / reuso | Tests + outcome (Done when) | Depends on | Gate |
|---|---|---|---|---|
| T13 | Cota móvel persistente por ator/org em `Domain/Imports`, migration e admissão atômica | U+I multiprocessos: 10/60min e 30/60s, fronteiras móveis reais, tentativa admitida consome antes do trabalho, excesso 429+Retry-After sem carga; pares isolados | T12 | C,F,P |
| T14 | Provider Manual: criação/troca imediata/agendada usa guard e snapshot corrente | I: startTrial/changePlan relê após gateway, plan_id+fallback atômicos, scheduled writer protegido; gateway fora de lock/retry sem repetir; preservar R0 e hunks anteriores | T13 | F,P,C |
| T15 | Provider Asaas: criação/troca imediata/agendada usa guard e snapshot corrente | I: startTrial/changePlan relê após gateway, plan_id+fallback atômicos, scheduled writer protegido; gateway fora de lock/retry sem repetir; preservar R0/hunks anteriores | T14 | F,P,C |
| T16 | Scheduler de troca adere ao protocolo de lock | I: relê vencimento/status/destino sob guard, inclusive destino sumido e limpeza de agendamento; candidato não devido não aplica; fallback atualizado no mesmo commit | T15 | F,P,C |
| T17 | Endpoint global de edição de plano adere ao protocolo de lock | I: Admin update relê com lock exclusivo só Plan, validação/persistência/audit locais, sem enumerar organizações; preservar preço/MRR e ausência de lock reverso | T16 | F,P,C |
| T18 | `PrepareImportAction` + schema/models imports/rows + POST /api/imports | U+I: revisão inteira ready só após persistência privada, 201 contrato, erros por linha sem cadastros, envelope 422/503, autenticação/tenant, limpeza em falha e logs sanitizados | T17 | F,P |
| T19 | `ConfirmImportAction` + POST confirm/request/resource na mesma tarefa | U+I: revisão/hash imutável, reconsulta normalizada/cap lote sob locks; 2/1 e resumo durável; replay exato; rollback segundo insert; stale/422/409/503 e falha recuperável sem sobrescrever confirmação posterior | T18 | F,P,C |

### P4 — Revalidação, writers e ciclo de vida (7 tarefas)

| ID | Objetivo / files / reuso | Tests + outcome (Done when) | Depends on | Gate |
|---|---|---|---|---|
| T20 | `RefreshImportAction` + POST refresh e expiração comum no domínio | U+I: mesmo arquivo, revisão cresce, divergência exige revisar, TTL original preservado, 24h conflito, confirmed/expired terminais; replay confirmado precede expiração/revisão | T19 | F,P |
| T21 | Escritas manuais de clientes/serviços participam do guard (store/update/delete e demais caminhos reais de chave/cap) | I multiprocessos: corrida com importação revalida sem duplicar/exceder; permissões e duplicação manual permitida permanecem, sem unicidade comercial nova | T20 | F,P,C |
| T22 | Criação/reuso de cliente público reconsulta chave normalizada sob guard | I multiprocessos: público versus importação preserva isolamento e resposta sem PII; >1.000 clientes aceito, validação/status existentes intactos | T21 | F,P,C |
| T23 | `PurgeImportsAction`, command e agendamento por minuto com observabilidade sanitizada | U+I: elegível 47h, arquivo+linhas removidos antes de purged_at; falha parcial/orfãos retry; resumo preservado; heartbeat/backlog/alerta imediato e escalada 47h30, atraso nunca mascarado | T22 | F,P |
| T24 | GET metadata/rows e autorização uniforme de todas rotas importação | I: todas rotas 401/403/404; admin mesmo tenant pode operar; paginação 100 cobre 5.000, sem path/hash; metadata 200; rows 410 purgado antes de 409 expirado, confirmado retido legível | T23 | F,P |
| T25 | Integrar confirmação com todas escritas de catálogo e idempotência concorrente em SQLite em arquivo | I multiprocessos: duas cargas/replay/manual/público, 2/1→replay igual→reenvio 0/3; cap lote, ambas ordens, zero parciais; ajustar coordenação se prova falhar | T24 | C,F,P |
| T26 | Demonstrar/adaptar protocolo compartilhado no MySQL 8.4 isolado e SQLite | I multiprocessos: edição cap versus confirmação; criar/trocar assinatura imediato/agendado versus confirmação; dois tenants no mesmo Plan, ambas ordens, SQL real/sharedLock, sem deadlock inverso; cleanup container | T25 | C,F,P |

### P5 — Preparação por organização (6 tarefas)

| ID | Objetivo / files / reuso | Tests + outcome (Done when) | Depends on | Gate |
|---|---|---|---|---|
| T27 | Persistência/backfill de `organization_activation` sob guard | I: legado completed inclusive trashed gera preexisting_unknown/data null, sem completed gera not_reached; repetir e concorrer com marco registrado não sobrescreve | T26 | F,P,C |
| T28 | `RecordFirstCompletionAction` integrado à transição/criação completed permitida | U+I multiprocessos: mesmo commit appointment+marco, now único sem pagamento, rollback e concorrência; cancel/falta/finanças não contam; editar/excluir não apaga; notificações após commit | T27 | F,P,C |
| T29 | `GetPreparationAction` calcula cinco itens/destinos usando modelos existentes | U+I: ativos e horário aberto com opens_at<closes_at, prévios contam, link explícito/marco correto, importação opcional e tenant isolado | T28 | Q,F,P |
| T30 | GET preparação + `RecordPublicLinkAccessAction`/POST acesso | U+I: admin, open/copy válidos; 409 faltantes sem marco antes dos três mínimos; URL pública atual, sem afirmar visita/compartilhamento; 401/403/tenant/status | T29 | F,P |
| T31 | `SetPreparationVisibilityAction`, schema preferência e PUT visibility | U+I: boolean validado, persistência usuário–org, login/troca tenant, esconder não conclui; atendente 403, GET reflete preferência | T30 | F,P |
| T32 | `PreparationChecklist.vue` no Dashboard com reabrir persistente | E+I: retomada, incompletos/prévios, cinco destinos conferidos nas rotas reais, hide/reopen, atendente sem lista, texto fiel e navegação livre | T31 | U,F,B |

### P6 — Fluxo revisável e evidências operacionais (6 tarefas)

| ID | Objetivo / files / reuso | Tests + outcome (Done when) | Depends on | Gate |
|---|---|---|---|---|
| T33 | Shell renderizável `Imports.vue`, entrada/atalhos administrativos em Customers/Services e preparação; rota Imports Inertia | E+I: shell acessível só por admin, tipo inicial e instruções visíveis, atalhos opcionais, pendências do link e destinos existentes sem redirect obrigatório | T32 | U,F,B |
| T34 | `Imports.vue` existente: envio único e prévia paginada com confirmação explícita | E+I: CSV/XLSX, sheet/linhas/contagens/motivos, texto escapado, 5.000 revisáveis, erro/zero bloqueiam; refresh exige revisão, servidor continua fonte de validade | T33 | U,F,B |
| T35 | `Imports.vue`: estados/erros/resumo retomável e privacidade | E+I: duplo clique/timeout replay, stale/expiry/purged/429/503, voltar/reload, resumo pós-purga; sem conteúdo em analytics/logs/URL; corrigir arestas do fluxo junto aos testes | T34 | U,F,B |
| T36 | QA/UAT da jornada integrada em ambiente isolado com dados sintéticos | E+I: Basic ilimitado; import 2/1/reenvio 0/3; preparação em visitas diferentes, duas orgs e atendente; completed concorrente e histórico unknown; evidência/screenshots sem PII, correções com regressão na tarefa | T35 | U,F,B,P |
| T37 | Medir/otimizar prepare/refresh/confirm e documentar operação de retenção/rollout | I+benchmark: CSV/XLSX válidos 5 MiB/5.000, densos/duplicados/erros/adverso ≤64 MiB; cada operação ≤15s e pico processo ≤128 MiB, parsing/transação separados; todas linhas preservadas; docs com ambiente/medidas e limites HTTP/scheduler verificados | T36 | F,C,B,P |
| T38 | Atualizar `docs/domain-salao.md`, guia admin/runbook e rastreabilidade final | none (docs): domínios/rotas/campos/estados, templates, limites, 24/48h, retry/alertas/recuperação, novos comandos reais e evidências; riscos/rollout bloqueado se configuração HTTP 5 MiB/scheduler/budget não comprovados; entregar ao Verifier fresco | T37 | Review,F,B |

T37 não autoriza alterar infraestrutura crítica. CLI conhecido tem upload 2 MiB: comprovar HTTP efetivo e margem de timeout/memória; se insuficiente, registrar bloqueio de rollout e pedir autorização específica. Falha do orçamento exige otimizar e medir novamente ou reabrir abordagem com usuário, nunca cortar linhas/campos ou declarar benchmark aprovado sem resultado.

## Task Granularity Check

| Tasks | Unidade de entrega | Status |
|---|---|---|
| T01–T13 | Uma política, migration, contrato, componente, parser, guard ou cota por tarefa | ✅ |
| T14 | Um writer: provider Manual | ✅ |
| T15 | Um writer: provider Asaas | ✅ |
| T16 | Um writer: command de aplicação agendada | ✅ |
| T17 | Um endpoint: edição global de plano | ✅ |
| T18–T26 | Uma operação de domínio/HTTP ou integração de protocolo por tarefa | ✅ |
| T27–T32 | Um marco, cálculo, comando ou componente por tarefa | ✅ |
| T33–T38 | Um shell, fluxo UI, jornada, orçamento ou documentação por tarefa | ✅ |

Wiring e testes necessários pertencem à mesma entrega. T33 entrega shell renderizável antes do fluxo T34; nenhum atalho aponta para página inexistente.

## Diagram-Definition Cross-Check

| Task | Depends On (tabela) | Diagram Shows | Status |
|---|---|---|---|
| T01 | — | — | ✅ |
| T02–T06 | predecessor imediato | T01→T02→T03→T04→T05→T06 | ✅ |
| T07–T12 | predecessor imediato | T06→T07→T08→T09→T10→T11→T12 | ✅ |
| T13–T19 | predecessor imediato | T12→T13→T14→T15→T16→T17→T18→T19 | ✅ |
| T20–T26 | predecessor imediato | T19→T20→T21→T22→T23→T24→T25→T26 | ✅ |
| T27–T32 | predecessor imediato | T26→T27→T28→T29→T30→T31→T32 | ✅ |
| T33–T38 | predecessor imediato | T32→T33→T34→T35→T36→T37→T38 | ✅ |

## Test Co-location Validation

| Tasks | Code Layer Created/Modified | Matrix Requires | Task Says | Status |
|---|---|---|---|---|
| T01,T05,T06,T08–T13,T18–T20,T23,T28–T31 | Domínio e integração | unit + integration | U+I (C onde concorrente) | ✅ |
| T02,T03,T07,T14–T17,T21,T22,T24,T27 | Persistência/HTTP/writers | integration | I (C onde concorrente) | ✅ |
| T25,T26 | Coordenação real por banco | integration multiprocessos | I multiprocessos | ✅ |
| T04,T32–T36 | Vue e contratos | e2e + integration HTTP | E+I na mesma tarefa | ✅ |
| T37 | Domínio sob otimização/benchmark | integration + prova de orçamento | I+benchmark, regressões co-localizadas | ✅ |
| T38 | Documentação | none | none, gates finais obrigatórios | ✅ |

## Mínimos planejados de casos por tarefa

São mínimos de cenários com assertions de resultado, não contagem de testes já executados nem baseline inventada. Data providers podem agrupar cenários; variantes/arestas da matriz continuam obrigatórias mesmo acima do mínimo. Na execução registrar contagens reais antes/depois sem apagar testes.

| Task | Casos mínimos | Task | Casos mínimos | Task | Casos mínimos |
|---|---:|---|---:|---|---:|
| T01 | 6 | T14 | 6 | T27 | 5 |
| T02 | 7 | T15 | 7 | T28 | 8 |
| T03 | 7 | T16 | 6 | T29 | 8 |
| T04 | 4 | T17 | 5 | T30 | 8 |
| T05 | 5 | T18 | 10 | T31 | 7 |
| T06 | 6 | T19 | 14 | T32 | 7 |
| T07 | 8 | T20 | 8 | T33 | 5 |
| T08 | 16 | T21 | 7 | T34 | 9 |
| T09 | 18 | T22 | 7 | T35 | 10 |
| T10 | 18 | T23 | 9 | T36 | 8 |
| T11 | 6 | T24 | 12 | T37 | 8 medições por operação |
| T12 | 8 | T25 | 8 corridas | T38 | 1 revisão documental |
| T13 | 10 | T26 | 12 corridas por banco | — | — |

## Aprovação e handoff

38 tarefas / 6 fases / 6 lotes sequenciais (6/6/7/7/6/6); ACT-01–19 individualmente mapeados. T01–T27 Done; T28–T38 Pending. A aprovação de Tasks confirma matriz/gates e libera Execute com a autorização low já vigente; não é necessário perguntar novamente ferramentas/subagentes já aprovados. Alteração contratual ou bloqueio real deve ser explicitado. Verifier final automático é separado dos seis trabalhadores e obrigatório.

## Resultados de execução B1

- T01: Done — política e regressões ACT-01–03; Q/F/P passam (1595 passed, 7 skips preexistentes), +8 casos. Evidências/adequação em [execution-b1.md](execution-b1.md).
- T02: Done — migration somente max_customers e defaults do seeder; F/P passam (1602 passed, +7 casos). Evidências execution-b1.md.
- T03: Done — persistência/requests/serialização/snapshot normalizados; F/P passam (1612 passed, +10 casos). Evidências execution-b1.md.
- T04: Done — catálogo/portal/admin ilimitados, input removido, staging feature-only; U `python3 tests/Browser/activation/plans.py` 4/4; F1614/B/P passam (+2 PHPUnit). Evidências execution-b1.md.
- T05: Done — OpenSpout ^4.32/lock4.32.0 e adapter privado, +7 casos; D/Q/F/P passam (1621 passed). Evidências execution-b1.md.
- T06: Done — guarda ZIP declarada/real 64 MiB antes do reader, +8 casos; Q15/42, F1629/6405 (7 skips preexistentes), P/B passam. B1 encerrado; T07 não iniciada. Evidências execution-b1.md.

## Resultados de execução B2

- T07: Done — templates administrativos CSV/XLSX; +8 casos Q8/46; F1637/6451, 7 skips preexistentes; P/review passam. Evidências [execution-b2.md](execution-b2.md).
- T08: Done — normalização de cliente independente do manual; +19 casos Q19/131; F1656/6582, 7 skips preexistentes; P/review passam. Evidências execution-b2.md.
- T09: Done — validação de serviço/financeiros explícitos e soma decimal exata; +22 casos Q22/49; F1678/6631, 7 skips preexistentes; P/review passam. Evidências execution-b2.md.
- T10: Done — parser/revisão sem escrita, duplicados em lotes, CSV/XLSX e fronteiras; +23 casos Q23/116; F1701/6747, 7 skips preexistentes; P/review passam. Evidências execution-b2.md.
- T11: Done — guard tenant/firstUPDATE/rollback/retry3 e harness C; +8 casos Q8/28; C MySQL8.4 isolado7/27 e SQLite ambas ordens; F1709/6775, 7 skips preexistentes; P/review passam. Runners em execution-b2.md.
- T12: Done — snapshot corrente sob guard +9 casos; Q8/18, SQLite C8/30, MySQL8.4.13 isolado C8/32 (processo temporário oficial; Docker EIO), F1718/6796,7 skips preexistentes; P/review0. Runner alternativo preserva driver/isolamento e descarta schema próprio. Evidências em execution-b2.md.

## Resultados de execução B3

- T13: Done — cota móvel persistente/admissão atômica por guard; +4 casos Q3/14, C SQLite9/34 e MySQL8.4.13 isolado9/36; F1722/6814,7 skips preexistentes; P/review0. Evidências [execution-b3.md](execution-b3.md).
- T14: Done — Manual startTrial/changePlan sob guard+snapshot; contexto interno restaurado, imediato/agendado correntes; +6 casos Q15/56, C SQLite11/43 e MySQL11/45; F1728/6836,7 skips preexistentes; P/review0. Evidências execution-b3.md.
- T15: Done — Asaas startTrial/changePlan sob guard+snapshot, gateway fora e revalidação depois; +7 casos Q20/80, C SQLite12/50 e MySQL12/52; F1735/6865,7 skips preexistentes; P/review0. Evidências execution-b3.md.
- T16: Done — scheduler decide/aplica/limpa sob guard e snapshot relido; +5 casos Q17/88, C SQLite14/64 e MySQL14/66; F1740/6903,7 skips preexistentes; P/review0. Evidências execution-b3.md.
- T17: Done — editor global usa exclusivo só Plan com MRR/audit correntes, sem organizações; +3 casos Q28/132, C SQLite15/74 e MySQL15/77; F1743/6926,7 skips preexistentes; P/review0. Evidências execution-b3.md.
- T18: Done — preparação privada/revisão persistida completa e POST imports, envelope sanitizado; +13 casos Q13/90, F1756/7016,7 skips preexistentes; P/review0. Evidências execution-b3.md.
- T19: Done — confirmação transacional/cap corrente/revisão íntegra/idempotência e falha tardia protegida; +21 casos Q34/228, C SQLite confirm2/24 e MySQL conjunto17/101; F1777/7154,7 skips preexistentes; P/review0. B3 concluído. Evidências execution-b3.md.

- T20: Done — refresh do mesmo arquivo com revisão atômica crescente, expiração comum e TTL original; +6 casos Q25/171; F1783/7211,7 skips preexistentes; P/review0. Evidências execution-b4.md.

- T21: Done — seis writers manuais sob guard e releitura/cap corrente, duplicados/permissões preservados; +8 casos Q58/234, CSQLite6/46, CMySQL conjunto23/147; F1791/7276,7 skips preexistentes; P/review0. Evidências execution-b4.md.

- T22: Done — cliente público relido por chave normalizada sob guard, cadastro/privacidade/validação/status preservados; +6 casos públicos, Q20/97; F1812/7386,7 skips preexistentes; C MySQL8.4.11 conjunto25/169, sem warnings; P/review0, imports/build0; revisão independente e sensor PASS em validation-t22.md; evidências execution-b4.md.

- T23: Done — purga47h verificada/retry e órfãos carimbados, resumo preservado, heartbeat durável/check externo e alertas47h30/48h sem mascarar IO lento; +16 casos Q42/340; F1828/7561,7 skips preexistentes; P/review0; revisão independente/sensores PASS em validation-t23.md, runbook IMPORT_CLEANUP.md; evidências execution-b4.md.

- T24: Done — GET metadata/rows sob locks, autorização administrativa/lookup tenant uniforme, paginação100 cobre5000, summary confirmado preservado e410 precede409; +23 casos, Q69/5892; F1851/13146,7 skips preexistentes; P/review0; revisão independente/sensores PASS em validation-t24.md; evidências execution-b4.md.

- T25: Done — corridas reais entre duas cargas, replay, manual e público; cap por lote, ambas ordens e zero parciais, sem alteração de produto; 17 casos/161 assertions; F1868/13307, 7 skips preexistentes; MySQL 8.4 42/330; P/review0; 7 mutações mortas; sem revisão independente; evidências execution-b4.md.

- T26: Done — edição de cap, criação, troca e agendamento versus confirmação, ambas ordens e dois salões no mesmo plano; edição de plano no SQLite corrigida para esperar; 18 casos novos; F1886/13507, 7 skips preexistentes; MySQL 8.4 60/532; P/review0; 9 mutações mortas; sem revisão independente; deadlock de cancelamento, expiração e extensão de trial corrigido em seguida com autorização do usuário (execution-b4.md).

- T27: Done — tabela, ação sob guard e backfill repetível sem data inventada; 14 casos novos; F1921/13701, 7 skips preexistentes; MySQL 8.4 84/708; P/review0; 5 mutações mortas; sem revisão independente; evidências execution-b5.md.
