# Ativação do salão — alternativas de arquitetura

**Spec:** [spec.md](spec.md). **Contexto:** [context.md](context.md).
**Status:** Approved — aprovado integralmente pelo usuário em 15/12/2026; alternativa 1, guarda XLSX de 64 MiB e orçamento técnico incluídos. Execução em andamento; estado corrente em [STATE](../../STATE.md).
**Data do desenho:** 2026-12-15. As observações de infraestrutura abaixo descrevem a inspeção inicial; não substituem os gates registrados em execution-b1/b2/b3/b4.md.

## Abordagem confirmada

O usuário escolheu explicitamente processamento síncrono com estado persistido. Sua viabilidade operacional permanece condicionada à comprovação de orçamento de tempo e memória para CSV/XLSX no limite aprovado e aos timeouts reais da infraestrutura. Não há benchmark realizado nem evidência de que o pior caso caiba em uma requisição. A leitura delegada encontrou disco local privado e fila configurada como `database`, mas não comprovou worker nem banco de produção; nenhum parser XLSX está instalado. Se a inspeção e medição indicarem restrição HTTP para produzir a prévia, preferir a alternativa híbrida.

A escolha está confirmada e não precisa ser reapresentada. O detalhamento e a pesquisa abaixo foram aprovados; as tarefas estão em [tasks.md](tasks.md), atualmente em execução.

## Escopo comum e invariável

Todas as alternativas entregam ACT-01 a ACT-19: clientes ilimitados em todos os planos sem mudar preços ou demais limites; modelos CSV/XLSX de clientes e serviços, até 5 MiB e 5.000 linhas; prévia por linha sem gravação de cadastros; validação integral; preservação de duplicados; confirmação explícita, atômica e idempotente; revalidação de duplicidades e limite de serviços; isolamento e cotas por administrador–organização; expiração em 24 horas e eliminação de arquivos e conteúdo das linhas até 48 horas; resumo sem dados pessoais; roteiro administrativo opcional e marco único do primeiro atendimento concluído.

O roteiro e a remoção do limite comercial são iguais nas três opções e não dependem de filas. Nenhuma alternativa permite reduzir formatos ou limites, executar fórmulas, sobrescrever cadastros ou confirmar lotes parcialmente.

## Alternativas equivalentes

| Alternativa | Fluxo em alto nível | Vantagem | Custo e condição |
|---|---|---|---|
| **1. Síncrona com estado persistido — recomendação condicional** | Envio produz a prévia no request; confirmação executa uma transação única; consultas recuperam estado e resultado persistidos; limpeza agendada | Menos estados transitórios e dependências; resposta direta | Exige comprovar tempo/memória de parsing e confirmação no limite e verificar os timeouts reais |
| **2. Híbrida: prévia em fila, confirmação síncrona** | Envio persiste a carga; worker produz prévia; interface consulta prontidão; confirmação mantém transação única | Parsing independe da duração HTTP e tem consumo controlado no worker | Acrescenta espera, consulta de estado e recuperação; não resolve timeout da confirmação |
| **3. Prévia e confirmação em fila** | Interface acompanha prontidão e resultado; worker confirma todas as linhas aptas em uma transação | Confirmação independe da conexão HTTP; retries recuperam resultado idempotente | Mais estados, retries e cuidados com tenant/autorização; continua exigindo transação integral e limite de duração do worker |

Filas não fornecem, por si, atomicidade nem exclusão mútua. Dividir o parsing em partes pode ser uma decisão de implementação; dividir a confirmação em commits parciais viola o escopo.

## Dependências, riscos e mitigação a detalhar

| Risco ou dependência | Consequência | Mitigação exigida no detalhamento |
|---|---|---|
| XLSX comprimido de 5 MiB pode expandir significativamente | Consumo de memória/tempo e indisponibilidade | Verificar parser com leitura em streaming e guardas de expansão ZIP, limites de leitura e orçamento operacional; medir arquivos no limite sem reduzir o escopo |
| Requests/jobs simultâneos e mudanças após a prévia | Duplicidades, excesso do limite de serviços ou resultado diferente do revisado | Definir serialização por organização, revalidação integral e idempotência persistida; considerar os caminhos manual e público sem impor índice único sobre duplicados legados |
| Diferenças entre SQLite de testes e MySQL de produção | Teste local pode não provar exclusão mútua real | Projetar e verificar a estratégia de concorrência nos bancos relevantes; testes sync/cache array não provam locks entre processos, e o banco de produção ainda precisa ser confirmado |
| Expiração, limpeza e falhas do agendador/armazenamento | Retenção indevida de dados ou prévia confirmável fora do prazo | Checar validade no acesso/confirmação e definir limpeza verificável até 48 horas, preservando somente resumo sem dados pessoais |
| Uso do tenant em workers, caso escolhida fila | Leitura/escrita no escopo errado | Explicitar escopo e autorização no processamento e testar isolamento entre organizações |
| Limite de clientes distribuído entre superfícies | API, catálogo e super-admin podem divergir | Pesquisar todos os consumidores, incluindo planos existentes, seeders, app, público e console global; `PlanSeeder` usa `firstOrCreate` e não atualiza os atuais, e snapshots leem `features` diretamente |
| Histórico sem instante confiável de conclusão | Métrica retroativa inventada | Não foi encontrado `completed_at` histórico; preservar ativação preexistente com data desconhecida, conforme ACT-15 |

## Componentes e domínios aprovados

Novas regras ficam em `app/Domain/*`, conforme [regras locais](../../../.agents/rules/rules.md). O diretório ainda não existe; isso não autoriza colocar novas regras em controllers. A documentação `docs/domain-salao.md` deverá descrever as responsabilidades na implementação.

| Local aprovado | Responsabilidade e contratos próprios a implementar | Reutilização/dependência |
|---|---|---|
| `app/Domain/Imports` | `PrepareImportAction`, `RefreshImportAction`, `ConfirmImportAction`, `PurgeImportsAction`; recebem organização/ator e DTOs, retornam prévia/resumo tipados; normalização, validação, ciclo de vida e comparação de snapshot | Eloquent e armazenamento privado; regras ACT-04–12/17–19 |
| `app/Domain/Organizations` | `OrganizationWriteGuard::run(organizationId, callback)` executa unidade transacional serializada; nenhuma regra de importação no guard | Conexão de banco da organização e transações existentes |
| `app/Domain/Customers` e `app/Domain/Services` | Objetos de normalização e consultas de chaves para importação; coordenação de escritas relevantes existentes sem impor nova unicidade comercial aos cadastros manuais | Models atuais e soft deletes |
| `app/Domain/Activation` | `GetPreparationAction`, `RecordPublicLinkAccessAction`, `SetPreparationVisibilityAction`, `RecordFirstCompletionAction` | Profissionais, serviços, horários e appointments existentes |
| `app/Domain/Billing` | Regra de clientes ilimitados e normalização de features de planos novos/atualizados; cálculo de capacidade de serviços no lote | `PlanEntitlement` permanece fachada compatível e delega a nova regra; sem refatoração geral de billing |
| `app/Http/Controllers/Api/ImportController.php`, requests/resources/policy correspondentes | Autenticar, autorizar, validar envelope e delegar; nunca persistir regra de negócio | Grupo JSON autenticado e tenant atual |
| `app/Http/Controllers/Api/OrganizationPreparationController.php` | Expor estado e comandos administrativos de preparação | Mesma política de administrador de organização |
| `resources/js/Pages/Imports.vue`, `Components/Activation/PreparationChecklist.vue` | Enviar um arquivo, paginar prévia, confirmar revisão atual, mostrar resumo e estado retomável | `Dashboard.vue`, atalhos em `Customers.vue`/`Services.vue`, UI e tokens existentes; casing correto |
| Command de limpeza + `routes/console.php` | Invocar domínio de limpeza periodicamente; fornecer comando repetível operacional | Scheduler existente; sem dependência de worker de fila |

Os nomes são contratos internos aprovados, não APIs de biblioteca já disponíveis.

## Persistência e estados

- `imports`: UUID, `organization_id`, `uploaded_by` (nullable na remoção do usuário), `confirmed_by` nullable, `entity_type` (`customers`/`services`), `state`, `revision` crescente, hash do arquivo e da revisão normalizada, nome da primeira folha quando aplicável, caminho privado aleatório, `uploaded_at`, `expires_at` (= envio +24h), `purge_at` (= envio +48h), `confirmed_at`, `purged_at`, contagens `considered/create/duplicate/error/created`, código de falha sanitizado. Nome original do arquivo não é necessário e não será retido. Índices por tenant/UUID e prazo de limpeza; contagens e IDs não carregam valores pessoais.
- `import_rows`: FK para carga, revisão, número físico da linha, classificação `create/duplicate/error`, valores normalizados e códigos de motivos por campo. Unique carga/revisão/linha; ordem original preservada. Nunca guardar stack trace ou fórmula avaliada. Linhas e mensagens com conteúdo pessoal são transitórias e eliminadas até `purge_at`.
- `organization_activation`: unique `organization_id`, `first_completion_state` (`not_reached/recorded/preexisting_unknown`), `first_completed_at` nullable, `first_appointment_id` nullable sem cascade que apague o marco, `public_link_accessed_at/by` nullable. Não existe data inventada para legado.
- `organization_preparation_preferences`: unique usuário/organização, `hidden` e timestamps. Exclusão de usuário/organização pode apagar preferências; não muda marcos.

Estados da carga: `ready` (inclui prévia com erros e `can_confirm=false`), `stale` (requer refresh), `failed` (falha técnica recuperável), `confirmed`, `expired`. Upload/parse só publica `ready` depois de persistir a revisão completa; arquivo inválido retorna erro sem carga publicada e remove temporário. `ready → confirmed` é atômico; divergência produz `stale`, sem cadastros. `ready/stale/failed → ready` por refresh antes da expiração; refresh incrementa revisão e exige nova revisão explícita; usa exatamente o arquivo original preservado, nunca aceita arquivo substituto e nunca altera `uploaded_at`, `expires_at` ou `purge_at`. Falha de gravação faz rollback, mantendo revisão recuperável, e registra `failed` em transação separada após adquirir o mesmo guard e conferir que não houve confirmação posterior. `confirmed` e `expired` não aceitam refresh nem nova gravação. A limpeza não apaga o resumo terminal.

## Contratos HTTP aprovados

Todos os endpoints novos abaixo são administrativos e tenant-scoped, inclusive modelos. JSON sem autenticação: 401; atendente do tenant: 403 antes de ler carga; UUID fora do tenant: 404 indistinguível de inexistente. Assunção técnica coerente com acesso administrativo por organização: administradores autorizados do mesmo tenant podem ler e operar a carga; não há exclusividade do autor. Preservar `uploaded_by` e registrar o ator efetivo em `confirmed_by`. Revalidar papel/status da organização em cada chamada. ID não é segredo de autorização.

| Método e rota | Entrada e sucesso | Falhas específicas |
|---|---|---|
| `GET /api/imports/templates/{entity}/{format}` | `customers/services`, `csv/xlsx`; 200 download seguro com cabeçalhos/campos e instruções ACT-06/07 | 404 tipo/formato desconhecido |
| `POST /api/imports` | Multipart `entity_type`, `file`; 201 `{id,state,revision,expires_at,entity_type,sheet_name,counts,can_confirm}` após parsing síncrono | 422 arquivo/formato/cabeçalho/UTF-8/limites inválidos; 429 cota; 503 armazenamento indisponível sem cadastros |
| `GET /api/imports/{id}` | 200 metadados, contagens e `can_confirm`; sem valores pessoais no resumo | Carga vencida ainda não confirmada é marcada expired; resposta 200 com estado e confirmação bloqueada |
| `GET /api/imports/{id}/rows?page=N` | 200 página de 100 linhas ordenadas, `{line_number,classification,values,reasons}` e paginação; cliente renderiza texto | 410 `content_purged` tem precedência quando conteúdo removido; caso contrário 409 `preview_expired` para prévia não confirmada expirada; linhas confirmadas disponíveis somente enquanto retidas |
| `POST /api/imports/{id}/refresh` | Sem novo arquivo; 200 nova revisão produzida do conteúdo preservado; reinicia somente revisão, nunca relógio de retenção | 409 terminal/expirado; 503 falha transitória |
| `POST /api/imports/{id}/confirm` | JSON `revision`; 200 resumo `{id,entity_type,state,considered,created,duplicates,confirmed_at}`; repetição confirmada retorna exatamente o mesmo resumo sem nova carga | 422 `preview_has_errors`/`nothing_to_create`; 409 `preview_changed`/`preview_expired`/`revision_mismatch`; 429 cota; 503 falha técnica recuperável |
| `GET /api/organization/preparation` | 200 itens, destinos, estado do marco, preferência do ator e elegibilidade de acesso ao link | Mesma autenticação/admin |
| `PUT /api/organization/preparation/visibility` | `{hidden:boolean}`; 200 preferência persistida | 422 envelope inválido |
| `POST /api/organization/preparation/public-link-access` | `{action:open|copy}`; 200 marco e URL pública apenas com três configurações mínimas válidas | 409 `setup_incomplete` e chaves dos itens faltantes |

Erros de domínio usam `{message,code,errors?}`; `errors` contém campos/códigos e nunca dados de outro cadastro. A prévia aceita linhas inválidas como classificação, não como falha HTTP do envio. A UI bloqueia confirmação por erros/zero aptas e o servidor repete a verificação. Paginar todas as linhas torna as 5.000 revisáveis sem resposta única desnecessária. Falhas 503 não expõem paths/SQL/exceções. Resumo confirmado continua acessível após 24/48h e repetição retorna resumo antes da checagem de expiração/revisão.

Precedência de estados e retenção: após autorização, `confirm` e consulta de resumo retornam sempre 200 com o resumo persistido quando `confirmed`, inclusive após expiração original/purga; não acessam linhas para isso. Em endpoint de linhas, conteúdo já removido recebe 410 `content_purged` antes de avaliar expiração; se conteúdo existe mas prévia não confirmada expirou, 409 `preview_expired`; linhas confirmadas ainda retidas podem ser lidas até limpeza. Confirmação de carga não confirmada expirada continua 409 `preview_expired`, tenha ou não conteúdo, sem gravar; refresh também retorna 409 se expirada e nunca aceita arquivo diferente. `GET /imports/{id}` mantém 200 metadados/estado mesmo purgado, sem conteúdo pessoal. Assim 410 é contrato da leitura de conteúdo, não da recuperação idempotente do resumo. TTLs e elegibilidade da limpeza usam sempre o upload original.

Cotas: 10 uploads em janela móvel de 60 minutos e 30 confirmações em janela móvel de 60 segundos por ator/organização. Admitir tentativa e incrementar cota atomicamente antes do parsing/transação; prévia/refresh sem envio não consomem upload. Implementar contador persistente compartilhado com eventos de tentativa sem PII e serialização por chave, sem presumir que cache array ou limiter por minuto cumpra janela móvel. Limite geral existente de API permanece. Tentativa excedida retorna 429 com `Retry-After`, sem carga/cadastro.

## Atomicidade e coordenação de escritas

1. Parsing, normalização e hash ocorrem fora da transação de confirmação. A revisão persistida é imutável; cliente não envia linhas para confirmar, apenas ID/revisão.
2. O guard inicia transação na mesma conexão e sua primeira operação adquire direito de escrita na linha `organizations` correspondente por `UPDATE organizations SET id = id WHERE id = ?`. Essa operação é proposta SQL a verificar nos bancos-alvo: MySQL deve serializar a linha e SQLite deve obter lock de escrita antes de ler snapshots. Não presumir que `lockForUpdate` sozinho funcione em SQLite. Falta de tenant aborta.
3. Dentro do guard, reler organização, carga e revisão; confirmar que ainda está válida; retornar resultado se já confirmada. Revalidar duplicados incluindo soft deletes e inativos por chaves normalizadas. Ler em lotes todos os telefones/nomes legados da organização e normalizar em memória para comparação, inclusive telefones armazenados com formatação/prefixo; não usar apenas `WHERE phone IN` com dígitos nem collation do banco para equivalência. Não atualizar os valores originais. Comparar classificação de todas as linhas com revisão aprovada e conferir capacidade do lote (`uso + aptas <= cap`, quando finito). Mudança relevante bloqueia tudo e exige refresh.
4. Criar somente aptas, sem categorias/consentimentos/saldos/eventos financeiros; persistir resultado confirmado no mesmo commit. Exceção intermediária desfaz todos os inserts e a confirmação. Eventos externos não pertencem a esta carga.
5. Todo caminho que altera chaves de clientes/serviços ou capacidade relevante participa do mesmo guard: stores/updates/deletes manuais, criação/reuso público de cliente e confirmação de importação. O público faz reconsulta normalizada após adquirir o guard, preservando resposta sem dados pessoais já existente. Cadastro manual mantém permissões/validações atuais e não recebe proibição nova de duplicados. Guard serializa concorrência; não é índice único em legado.
6. Direitos estáveis exigem protocolo de plano compartilhado abaixo; não enumerar assinantes de um plano para obter locks de organização. Chamada de gateway nunca ocorre sob transação da importação. Rollback/retry de contenção deve ser seguro e limitado.

### Protocolo de planos compartilhados e assinaturas

Esta precisão técnica fecha G1, sem mudar preços, cap aprovado ou contratos de gateway. Leitura confirmou writers em `ManualBillingProvider::startTrial/changePlan`, `AsaasBillingProvider::startTrial/changePlan`, `ApplyScheduledPlanChangesCommand::handle` e edição global em `Admin/Billing/PlanController::update`. `PlanEntitlement` resolve assinatura atual e depois plano, ou fallback `organizations.plan`; instanciar antes dos locks preservaria snapshot obsoleto.

- Ordem total dos caminhos por organização: primeira escrita do guard em organização; reler assinatura atual (`latest('id')`, mantendo convenção dos providers) com locking read; obter locking read compartilhado do plano efetivamente referenciado; carga/revisão; catálogo. Ao precisar de vários planos, adquirir em ID crescente. Plano fallback por slug também usa locking read, inclusive busca negativa, sem confiar em relação Eloquent pré-carregada. Criar nova instância de cálculo de direitos somente a partir dos registros relidos nessa transação, sem cache de plano/assinatura anterior.
- Em MySQL, a leitura de assinatura usa lock exclusivo (`FOR UPDATE`) e a de plano lock compartilhado (abstração Laravel `sharedLock`, SQL real a verificar no driver). São leituras correntes, não leituras consistentes antigas de REPEATABLE READ. Manter locks até commit da carga. Em SQLite, o guard já obteve lock de escrita antes de qualquer leitura; shared/row locks não são simulados como prova, pois a escrita serializa todo o banco. Ausência de assinatura continua protegida contra nova criação pelo guard obrigatório para todos os seus criadores.
- Edição global de `features.max_services` em `Admin/Billing/PlanController::update` abre transação, toma lock exclusivo somente no plano, relê o plano e executa validação/persistência/audit local. Não toma locks de organizações/assinaturas nem itera assinantes. Assim concorre diretamente com o shared lock da confirmação, sem snapshot de assinantes nem phantom; se edição ganhou primeiro, confirmação lê cap novo; se confirmação ganhou, edição espera seu commit. Preservar regras atuais de preço/MRR e não ampliar R0.
- Todos os writers de `subscriptions.plan_id`, criação de assinatura e fallback `organizations.plan` aderem ao guard e à ordem acima. `startTrial` dos dois providers relê organização e plano sob lock antes de criar. `changePlan` dos dois relê assinatura/status/plano dentro da parte local antes de decidir imediato/agendado, sem reaproveitar model capturado antes de gateway. Writer de `scheduled_plan_id` também entra no guard para evitar decisão stale do scheduler. `ApplyScheduledPlanChangesCommand` pode selecionar IDs candidatos fora do lock, mas deve reler assinatura, prazo e destino dentro do guard; se não está mais devido, não aplicar. O ramo que limpa agendamento cujo plano sumiu também usa guard e revalidação. Atualizar `plan_id` e `organization.plan` na mesma transação local.
- Gateway existente continua fora do guard e fora de retries transacionais; não repetir chamada remota ao repetir transação local. Se um estado mudou durante a chamada, reler e tratar pela regra vigente sem inventar reconciliação/reajuste nesta feature. O protocolo não adiciona cobrança, reajuste ou integração.
- Prova obrigatória: processos distintos em SQLite em arquivo e MySQL isolado, cobrindo edição global de cap versus confirmação, criação/troca imediata/agendada versus confirmação e duas organizações assinantes do mesmo plano. Demonstrar as duas ordens de vitória e ausência de deadlock por ordem reversa; teste SQLite não prova MySQL nem PostgreSQL. PostgreSQL permanece não demonstrado. A adequação SQL final depende desses gates, não de inferência a partir de cache array/testes sync.

Concorrência real exige testes de processos/conexões separadas no SQLite em arquivo e MySQL quando este for o alvo; in-memory, fila sync e cache array não provam exclusão mútua. O guard não promete concorrência entre organizações no SQLite, que tem lock de escrita mais amplo.

## Parser, modelos e orçamento operacional

Candidato: `openspout/openspout:4.32.0`, compatível com o requisito PHP 8.3 do projeto; não adotar 5.16.0, que elevaria mínimo a PHP 8.4. Extensões necessárias foram encontradas no CLI 8.4.28; isso não comprova ambiente web/produção. A pesquisa verificou API 4 em fontes oficiais: [composer da versão](https://raw.githubusercontent.com/openspout/openspout/v4.32.0/composer.json) e [código oficial](https://github.com/openspout/openspout/tree/v4.32.0/src). Em 15/12/2026, [GitHub Security](https://github.com/openspout/openspout/security) não publica advisories nem SECURITY.md e [Packagist](https://packagist.org/packages/openspout/openspout) mostra zero advisories; isso não prova ausência de vulnerabilidades. Não foi encontrada política/SLA de suporte à major 4. Fixar lock inicial em 4.32.0, constraint `^4.32` abaixo da major 5, e executar `composer audit` na Execução; vulnerabilidade aplicável bloqueia instalação/rollout até solução compatível.

Adapter isolado no domínio de importação configura `Options`, preserva linhas vazias (`SHOULD_PRESERVE_EMPTY_ROWS=true`), usa diretório temporário privado, abre `Reader`, percorre somente primeira folha (`getSheetIterator`, `getName`, `getRowIterator`) e fecha em `finally`. Preservar vazias permite manter número físico e desconsiderar conteúdo vazio sem renumerar. Confirmar comportamento com fixtures, não apenas chave do iterator. Não usar valores calculados/cache de fórmulas; tratá-las como texto literal, com erro de campo numérico quando não representa valor permitido. Datas nativas Excel convertidas pelo leitor para `DateTime` serão normalizadas para `YYYY-MM-DD`, sem usar número serial como data textual arbitrária. Modelos escritos pelo adapter mantêm células textuais seguras. Bibliotecas apenas adaptam formato; validação ACT-06/07 permanece no domínio.

**Delta explícito aprovado pelo usuário em 15/12/2026:** rejeitar XLSX cuja soma de bytes descompactados das entradas ZIP exceda **64 MiB**, antes de `Reader::open()`, com 422 `xlsx_expansion_limit`. O parser lê shared strings antes da iteração, portanto 5.000 linhas não protege memória nessa etapa. Verificar metadados e bytes efetivamente lidos em streaming com teto; não extrair arquivos usando paths do ZIP e não confiar só no tamanho declarado. Esse teto é hipótese de proteção, não benchmark, e pode rejeitar arquivo que respeite 5 MiB/5.000 linhas; por isso foi apresentado explicitamente e aprovado como alteração operacional adicional, refletida em ACT-04 e no contexto. Não introduzir caps de células, comprimento de observações ou arquivos sem justificativa separada. A guarda aprovada integra o contrato; mudanças posteriores exigem revisão explícita do escopo.

**Hipótese de orçamento de implementação aprovada em 15/12/2026:** no ambiente isolado de verificação, alvo de até **15 segundos por operação síncrona** (preparar/refresh/confirmar) e **128 MiB de memória de pico do processo**, para arquivos válidos aceitos nos limites. Números são critérios técnicos aprovados a comprovar, não resultados nem timeout de produção conhecido. Medir parsing e transação separadamente, casos densos, duplicados, erros e XLSX adverso, antes de rollout. O payload paginado continua cobrindo todas as linhas. Falha de orçamento não autoriza cortar linhas; exige otimizar e repetir evidência ou reabrir abordagem híbrida/filas com o usuário, conforme condição da escolha.

Timeout PHP/proxy, memória e banco de produção não foram verificados. CLI apresenta upload máximo de 2 MiB, insuficiente para o contrato de 5 MiB; não modificar infraestrutura crítica nesta entrega sem autorização específica. Rollout bloqueado até comprovar configuração HTTP de upload, scheduler de limpeza e orçamento com margem abaixo dos limites reais. Não assumir que o valor padrão de PHP seja configuração efetiva. Para concorrência há Docker e imagem MySQL 8.4 disponíveis; usar contêiner efêmero isolado, credenciais descartáveis e porta aleatória loopback, sem acessar instância existente. SQLite em arquivo também deve ser testado com processos distintos. PDO PostgreSQL está ausente; não declarar PostgreSQL comprovado.

## Privacidade, retenção e observabilidade

Armazenar upload somente em disco privado, nome aleatório e sem URL pública; não expor path/hash interno. Não executar fórmulas nem macros; template exporta campos como texto seguro. Escapar conteúdo no Vue. Arquivo não muda após revisão. Não enviar conteúdo a analytics, gateway ou provedor externo.

Expiração é aplicada pelo domínio em toda leitura/refresh/confirmação a partir de `uploaded_at+24h`, mesmo sem scheduler. Confirmado permanece recuperável por resumo. Limpeza idempotente executada a cada minuto torna arquivo e linhas elegíveis em `uploaded_at+47h`, deixando uma hora para retries antes do deadline `purge_at=uploaded_at+48h`; também remove sobras de uploads interrompidos pelo instante original de recebimento. Marcar `purged_at` somente depois de remoção verificada de arquivo e linhas; falha parcial mantém retry elegível na próxima execução. Registrar backlog elegível, idade do item mais antigo, falhas e heartbeat do scheduler, com alerta operacional desde a primeira falha de remoção ou heartbeat ausente e escalonamento se houver item não removido em `uploaded_at+47h30m`, antes do deadline. A janela antecipada não é garantia sob indisponibilidade: cron parado ou armazenamento indisponível pode violar ACT-18; rollout exige scheduler/monitoramento operacionais e procedimento de recuperação, e violação deve permanecer observável em vez de ser declarada sucesso. Expiração em 24h e deadlines de limpeza permanecem ancorados no envio original; refresh não reinicia prazos nem troca arquivo.

Logs apenas IDs de organização/carga/ator, tipo, estado, contagens e código de falha; não registrar request completo, nome original, linha, telefone, email, tokens ou mensagens do parser contendo valores. Resumo durável não contém dados pessoais de clientes. Sanitizar inclusive exceções de parser/banco antes do contexto de logging. Mantêm-se somente IDs do responsável permitidos na spec, sem nomes/emails.

## Preparação e primeiro atendimento

Estado de configuração é calculado por organização: profissional ativo; serviço ativo; `BusinessHour` aberto com `opens_at < closes_at`; registro de abrir/copiar link; marco de atendimento. Atalhos usam `/profissionais`, `/servicos`, tela existente de organização e `/agenda` após conferir suas rotas antes da UI. Importação é opcional. Sem três configurações mínimas, explicar pendências e não registrar acesso ao link por esse atalho. Nenhuma navegação obrigatória.

Preferência de ocultar é por usuário/organização; dashboard para admins apresenta lista quando ainda não ativada e não oculta, com ação persistente de reabrir. Atendentes não recebem lista nem suas mutações. Dados prévios válidos contam automaticamente; preferência não conclui item.

No mesmo guard e transação que muda appointment para `completed`, reler status anterior e criar o marco somente se ainda `not_reached`. A operação vale para criação explicitamente concluída se permitida pelo fluxo existente. `first_completed_at=now()` da transição real, independente de pagamento; eventos/notificações existentes seguem após commit. Não usar listener posterior como única garantia, nem `updated_at` como histórico de conclusão. Não desfazer marco ao cancelar/editar/excluir depois.

Migration/backfill serializado por organização encontra appointments já concluídos, incluindo soft deletes quando historicamente disponíveis. Como o modelo atual não tem `completed_at` confiável, registrar `preexisting_unknown` com data null; não usar data agendada ou `updated_at`. Para organização sem conclusão, criar `not_reached`. Primeira conclusão concorrente e backfill não podem sobrescrever marco existente.

## Clientes ilimitados, catálogo e compatibilidade

Migration de dados percorre todos os planos, incluindo inativos/arquivados/personalizados, e altera somente `features.max_customers` para null preservando demais chaves e colunas. Não usa provider nem altera subscriptions, preço/trial/equipe/serviços. Seeder passa a produzir null; `firstOrCreate` sozinho não migra existentes. Reversão não restaura caps antigos arbitrariamente.

`PlanEntitlement::cap('customers')` passa a devolver null por política permanente mesmo diante de feature legada; manter `usage/usageAll` contabilizados e outros caps intactos. Normalizar serialização de planos/snapshot que hoje lê features diretamente. Requests administrativos aceitam campo ausente/null, rejeitam inteiro finito em `features.max_customers` com 422; persistência de plano aplica null também para chamadas internas. Remover input de limite de clientes no super-admin e exibir ilimitados no portal/catálogo. Não misturar correções dirty de billing nem contrato R0.

## Rastreabilidade e verificação prevista

| Critérios | Contrato de design | Evidência esperada derivada da spec |
|---|---|---|
| ACT-01–03 | Política e migration de planos, requests e serialização | Basic com 100/1.000 clientes aceita próximo; plano legado/customizado/arquivado e novo; null; finito rejeitado; preços/trial/assinaturas/equipe preservados; sem gateway |
| ACT-04–08 | Parser/template, revisão por linha e normalização | CSV delimitadores/BOM/UTF-8; XLSX folha; 5 MiB/5.000 e excesso; datas/telefones/preços/percentuais; erro bloqueia; duplicados internos/legados/soft deleted; acentos preservados; nenhuma escrita na prévia |
| ACT-09–12 | Guard, revalidação, transação e resumo persistido | Duas novas+uma duplicada dá 2/1; replay idêntico; reenvio 0/3; falha no segundo insert dá zero; imports simultâneos e manual/público concorrentes; cap do lote |
| ACT-13–16 | Preparação calculada, marcos e preferência | Configuração prévia/visitas diferentes; link explícito; completed único/concorrente; legado unknown; sem pagamentos; ocultar/reabrir e trocar tenant |
| ACT-17–19 | Policy, cotas móveis, prazos e limpeza | 401/403/404; quotas por par e fronteira móvel; relógio controlado 24/48h; replay pós-limpeza; arquivos/linhas removidos; logs sanitizados |

Nenhum critério está implementado ou verificado. A aprovação do Design fechado autoriza preparar Tasks. Execução posterior tem gates de testes por tarefa, commits atômicos e Verifier independente com sensor; autorização de subagentes low já é persistente.

## Gate de revisão do Design

Revisão independente do Design: **PASS em 15/12/2026**, sem bloqueios após releitura das correções de retenção e comparação de legados. Esta revisão cobre somente o documento: nenhum teste, benchmark ou implementação foi executado. O usuário aprovou integralmente o Design em 15/12/2026, incluindo explicitamente o delta XLSX de 64 MiB e a hipótese de orçamento de 15s/128 MiB. Gate de aprovação concluído; Tasks em preparação, sem execução.

## Preservação do trabalho local

A árvore contém trabalho anterior em billing, documentação e outros arquivos, inclusive `resources/js/Pages/Admin/Billing/Plans/Index.vue`, superfície que R1 pode alterar. Antes de editar, registrar baseline de conteúdo/diff sem commitar trabalho prévio; cada commit posterior deve stagear somente hunks da tarefa. Não reverter nem incluir alterações anteriores automaticamente. Se hunks compartilhados não puderem ser separados com segurança, explicitar a limitação na Execução para resolver separação; não stagear arquivo inteiro nem criar commit baseline não autorizado.

## Fontes internas verificadas

- [Spec aprovada e critérios ACT-01 a ACT-19](spec.md): contrato de escopo e evidência esperada.
- [Contexto aprovado](context.md): preservação de duplicados, limites e decisões de jornada.
- [Memória da sessão](../../STATE.md): AD-015, autorização persistente de subagentes low em AD-016 e estado do trabalho.
- [Histórico de decisões](../../project/STATE.md): AD-004/010 preservam ausência de gate de caixa; AD-008 conserva slug e tenancy por organização atual; AD-013 registra o fluxo público; AD-014 orienta tema/tokens; L-002 exige pesquisar também o console global.
- [Programa competitivo](../../project/COMPETITIVE_ROADMAP.md): R1 e separação do contrato de preços de R0.

As fontes acima sustentam o escopo e as restrições históricas. Não constituem benchmark, inspeção de infraestrutura nem validação de uma biblioteca XLSX específica.
