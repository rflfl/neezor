# Ativação do salão — especificação

**Data:** 2026-12-15. **Escopo:** Complex — persistência, importação, permissões, limites e concorrência.
**Status:** Aprovada pelo usuário em 15/12/2026, incluindo as premissas. Execução em andamento; estado corrente em [STATE](../../STATE.md) e evidências em [execution-b4.md](execution-b4.md).
**Programa:** [evolução competitiva](../../project/COMPETITIVE_ROADMAP.md).
**Contexto:** [decisões e premissas](context.md).

## Problema

O Basic limita clientes a 100, embora permita cinco profissionais. O cadastro manual de clientes e serviços dificulta a migração, e o sistema não oferece um roteiro de configuração até o primeiro atendimento. Esta entrega remove a barreira de clientes e permite preparar o salão com dados reais antes de divulgar o link público.

## Objetivos

- Permitir cadastro de clientes sem limite comercial em todos os planos, atuais e futuros, preservando preços e limites de profissionais, usuários e serviços.
- Permitir ao administrador importar clientes e serviços com prévia, validação e confirmação explícita, sem sobrescrever cadastros existentes.
- Oferecer uma lista de preparação por organização e registrar o primeiro atendimento concluído, sem criar dados fictícios ou bloquear o uso normal.
- Produzir evidências verificáveis de importação e ativação, sem depender de serviços externos de analytics.

## Fora do escopo

| Item | Motivo |
|---|---|
| Alterar preços, trial, regras de comissão ou limites de equipe/serviços | A decisão confirmada é remover somente o limite de clientes |
| Corrigir todo o ciclo de billing/reajustes | Entrega R0, com spec própria; manter os preços nesta entrega não resolve a política futura de reajuste |
| WhatsApp, IA, espera, campanhas, insumos ou Pix do consumidor | Entregas seguintes do programa |
| Importar agenda antiga, transações, comissões, pacotes ou saldos de pontos | Histórico financeiro e operacional exige contratos próprios |
| Atualizar, mesclar ou restaurar cadastros existentes durante a importação | O usuário escolheu preservar o cadastro existente |
| Avaliação completa de analytics/coortes ou dashboards novos de conversão | Esta versão registra marcos e disponibiliza o estado da preparação |
| Importadores específicos de cada concorrente, macros e formatos legados `.xls` | Primeira versão baseada em modelos CSV/XLSX fornecidos pelo Neezor |
| Reintroduzir abertura/fechamento obrigatório de caixa ou o módulo antigo de pacotes | Decisões históricas preservadas |

## Decisões e premissas

As decisões respondidas pelo usuário não dependem de nova confirmação individual. As premissas abaixo integram o escopo proposto e ficam aprovadas em conjunto quando esta spec for confirmada.

| Tema | Regra proposta | Fundamento | Situação |
|---|---|---|---|
| Clientes | Sem limite comercial em todos os planos, inclusive os atuais | Resposta explícita do usuário | Confirmada |
| Preço e equipe | Não alterar preços nem limites de equipe | Resposta explícita do usuário | Confirmada |
| Cliente já existente | Preservar o cadastro e informar duplicidade | Resposta explícita do usuário | Confirmada |
| Outros limites | Manter limites de usuários e serviços | Mudança comercial restrita a clientes | Premissa para aprovação |
| Acesso à importação | Administrador da organização; atendentes mantêm os cadastros manuais já permitidos | Importação em massa tem efeito diferente de cadastro individual | Premissa para aprovação |
| Arquivos | CSV UTF-8 e XLSX, um tipo de entidade por envio; até 5 MiB e 5.000 linhas de dados; XLSX com até 64 MiB somados após descompactação ZIP, aprovado no Design em 15/12/2026 | Cobre migração inicial com limite operacional explícito | Premissa para aprovação |
| Erros | Qualquer linha inválida bloqueia a confirmação; duplicidades são exclusões informadas | Evita carga parcial silenciosa | Premissa para aprovação |
| Duplicidade de serviço | Mesmo nome após normalização, dentro da organização | Não existe identificador externo confiável na versão inicial | Premissa para aprovação |
| Preparação | Opcional, retomável, sem redirecionamento obrigatório | Conservar acesso ao produto durante a configuração | Premissa para aprovação |
| Expiração da prévia | 24 horas; arquivos temporários apagados em até 48 horas do envio | Limita retenção e validade de uma decisão sobre dados mutáveis | Premissa para aprovação |
| Limites de requisição | 10 envios/hora e 30 confirmações/minuto por administrador e organização; consultar prévia não consome a cota de envio | Limite operacional separado da capacidade comercial de clientes | Premissa para aprovação |
| Primeiro valor | Primeiro agendamento real marcado como concluído, por organização; pagamento não é requisito | Serviço concluído e recebimento são eventos diferentes | Premissa para aprovação |

**Questões não resolvidas e não registradas:** nenhuma. O Design foi aprovado pelo usuário em 15/12/2026: processamento síncrono com estado persistido, parser OpenSpout `^4.32` com lock inicial 4.32.0 e orçamento de até 15s/128 MiB por operação como gate técnico a medir, não como resultado já obtido.

## P1 — Clientes sem limite comercial

Como administrador, quero manter minha carteira completa sem precisar trocar de plano apenas pelo número de clientes.

- **ACT-01:** QUANDO cadastrar clientes manualmente, pelo agendamento público ou pela importação, ENTÃO o sistema DEVE permitir a operação independentemente da quantidade de clientes, respeitando autenticação, status da organização, validações e limites operacionais do arquivo. Um salão Basic com 100 ou 1.000 clientes pode cadastrar o próximo cliente.
- **ACT-02:** QUANDO aplicar a mudança a uma base existente ou criar novos planos, ENTÃO o sistema DEVE refletir clientes sem limite em catálogo e direitos de uso, inclusive planos personalizados e arquivados que ainda tenham assinantes; DEVE preservar integralmente `price_cents`, prazo de trial, limites de profissionais/usuários/serviços, assinaturas e cadastros. Não deve realizar chamada a gateway ou gerar cobrança por essa mudança.
- **ACT-03:** QUANDO consultar o portal de planos ou editar um plano no super-admin, ENTÃO a interface DEVE apresentar clientes como ilimitados e não oferecer configuração de limite comercial de clientes. O payload de direitos DEVE usar a representação de ilimitado já prevista pelo contrato atual (`null`), preservando uso contabilizado e limites dos demais recursos. Um pedido pela API não deve conseguir reintroduzir limite finito de clientes.

**Teste independente:** salão no limite antigo cadastra novo cliente e continua impedido de exceder o limite de profissionais. Conferir que preços e assinaturas não mudaram.

## P1 — Importar com prévia

Como administrador, quero revisar os cadastros que serão criados antes de confirmar uma migração.

- **ACT-04:** QUANDO iniciar uma importação, ENTÃO o sistema DEVE oferecer modelos CSV/XLSX de clientes e serviços, mostrar campos obrigatórios e permitir um arquivo de cada vez. Deve aceitar CSV UTF-8 com vírgula ou ponto e vírgula e BOM opcional; XLSX usa a primeira folha e informa seu nome. Arquivos acima de 5 MiB, com mais de 5.000 linhas de dados, sem cabeçalho esperado ou de formato não aceito devem ser rejeitados sem criar cadastros. Linhas inteiramente vazias são desconsideradas. XLSX cuja soma dos bytes descompactados das entradas ZIP exceda 64 MiB deve ser rejeitado antes da abertura pelo parser, sem criar cadastros; verificar também bytes efetivamente lidos, sem confiar somente nos tamanhos declarados. Essa guarda adicional foi aprovada pelo usuário com o Design em 15/12/2026.
- **ACT-05:** QUANDO enviar um arquivo aceito, ENTÃO o sistema DEVE apresentar total de linhas consideradas e classificação por linha: criar, duplicidade ou erro, com número da linha e motivo. Prévia não cria nem altera clientes ou serviços. A confirmação permanece bloqueada se houver qualquer erro ou se não houver linha apta a criar.
- **ACT-06:** QUANDO validar clientes, ENTÃO o sistema DEVE exigir nome não vazio de até 255 caracteres e telefone brasileiro de 10 ou 11 dígitos após remover formatação e o prefixo `55` quando o número tiver 12 ou 13 dígitos. E-mail, nascimento e observações são opcionais; e-mail deve ser válido quando informado; nascimento aceita `YYYY-MM-DD` ou `DD/MM/YYYY` com data real. O modelo informa esses formatos. Dados são texto, nunca executados como código ou fórmula.
- **ACT-07:** QUANDO validar serviços, ENTÃO o sistema DEVE exigir nome de até 255 caracteres, duração inteira de 5 a 480 minutos, preço não negativo com no máximo duas casas decimais e percentuais de profissional/salão entre 0 e 100 cuja soma seja 100. Aceita preço como `1234.56` ou `1234,56`, sem separador de milhar. Campo ausente ou inválido gera erro de linha, sem substituir por zero. Importação não cria categorias nem altera a fórmula de comissão.
- **ACT-08:** QUANDO identificar o mesmo telefone normalizado de cliente, ou o mesmo nome de serviço após remover espaços nas pontas, reduzir espaços internos e desconsiderar caixa, ENTÃO o sistema DEVE marcar duplicidade e preservar o registro existente, mesmo se inativo ou excluído logicamente. A comparação ocorre somente na organização atual. Dentro do arquivo, a primeira ocorrência válida é candidata a criação e as seguintes são duplicidades. Não remover acentos na chave de serviço. Ex.: ` Corte  Feminino ` e `corte feminino` colidem; `pé` e `pe` não colidem por esta regra.

**Teste independente:** enviar arquivo com um novo cadastro, um duplicado e um erro. Ver a prévia sem mudanças no banco; corrigir o erro e obter prévia confirmável.

## P1 — Confirmar sem duplicação nem carga parcial

- **ACT-09:** QUANDO confirmar uma prévia válida, ENTÃO o sistema DEVE criar todas as linhas aptas e somente elas em uma operação atômica, preservando as duplicidades. O resumo deve cumprir `linhas consideradas = criadas + duplicidades`, indicar o tipo de entidade e ficar associado à organização e ao administrador que executou a carga. Qualquer falha na gravação desfaz todos os novos cadastros daquela confirmação.
- **ACT-10:** QUANDO repetir a confirmação da mesma prévia após duplo clique, timeout ou resposta perdida, ENTÃO o sistema DEVE retornar o resultado já concluído sem criar novamente os dados. Confirmações simultâneas da mesma prévia só podem produzir uma carga.
- **ACT-11:** QUANDO houver mudança relevante entre prévia e confirmação — duplicidade criada por outra operação ou limite de serviços insuficiente — ENTÃO o sistema DEVE recusar a confirmação sem carga parcial e solicitar atualização da prévia. A checagem de limite de serviços considera todas as linhas aptas de uma vez. Duas importações simultâneas na mesma organização não podem criar cadastros duplicados entre si nem ultrapassar o limite de serviços.
- **ACT-12:** QUANDO confirmar um arquivo sem erros com duas linhas novas e uma duplicada, ENTÃO o resultado DEVE informar duas criadas e uma duplicidade, sem modificar o cadastro original. Reenviar esse mesmo arquivo após a carga deve apresentar três duplicidades e nenhuma linha nova.

**Teste independente:** confirmar, repetir a confirmação e reenviar o arquivo; comprovar contagens, preservação do registro original e rollback em falha intermediária.

## P1 — Preparação guiada e retomável

Como administrador, quero saber o que falta para colocar meu salão em operação e continuar de onde parei.

- **ACT-13:** QUANDO abrir o painel de uma organização ainda não ativada, ENTÃO o sistema DEVE oferecer uma lista com: pelo menos um profissional ativo; um serviço ativo; um dia de funcionamento aberto com intervalo válido; acesso ao link público; primeiro atendimento concluído. Cada item deve levar à tela existente correspondente. Importação é um atalho opcional, não uma condição para conclusão.
- **ACT-14:** QUANDO existirem profissionais, serviços e horários válidos previamente cadastrados, ENTÃO esses itens DEVEM aparecer concluídos sem exigir recadastro. O item de link deve representar “abrir ou copiar link” explicitamente registrado pelo administrador; não deve afirmar que houve compartilhamento real nem visita de consumidor. Sem as três configurações mínimas, o atalho explica o que falta antes de divulgar o link.
- **ACT-15:** QUANDO concluir o primeiro agendamento da organização, ENTÃO o sistema DEVE registrar uma única vez o instante de primeiro atendimento concluído. Cancelados, faltas, cadastros de cliente e lançamentos financeiros isolados não contam. Para organizações com agendamentos já concluídos, o primeiro instante não deve ser inventado: usar o instante histórico de conclusão se houver registro confiável; caso contrário, registrar ativação preexistente com data desconhecida. Não recalcular silenciosamente esse marco ao editar ou excluir o agendamento depois.
- **ACT-16:** QUANDO o administrador ocultar a lista e depois entrar novamente ou trocar de organização, ENTÃO a preferência DEVE persistir para aquela combinação usuário–organização, com ação para reabrir. Ocultar não conclui etapas e não impede acesso à agenda, clientes ou relatórios. Atendentes não recebem o roteiro administrativo.

**Teste independente:** configurar o salão em visitas diferentes, retomar a lista, abrir/copiar link e concluir atendimento; trocar para outra organização sem herdar estado ou preferência.

## P1 — Limites de acesso, privacidade e estados

- **ACT-17:** QUANDO um atendente ou usuário de outra organização tentar enviar, ler, confirmar ou consultar resumo de importação, ENTÃO a operação DEVE ser recusada sem expor linhas, telefones ou existência de cargas de outra organização. Não autenticado recebe 401 nos endpoints JSON; atendente da organização recebe 403; identificador de carga fora do escopo recebe 404. Trocar a organização atual não transfere a propriedade de uma prévia. Permitir no máximo 10 envios de arquivo em janela de 60 minutos e 30 confirmações em janela de 60 segundos por combinação administrador–organização; ao exceder, retornar 429 sem criar carga ou cadastros. Consultar prévia não consome a cota de envio, respeitando os limites gerais da API.
- **ACT-18:** QUANDO uma prévia completar 24 horas sem confirmação, ENTÃO deve expirar e exigir novo envio; a confirmação expirada recebe erro de conflito sem gravar cadastros. Arquivos temporários e conteúdo das linhas devem ser apagados em até 48 horas do envio, mantendo apenas resumo sem dados pessoais. Confirmada e expirada são estados terminais para gravação; falha deve permitir atualização da prévia ou nova tentativa segura, sem duplicar dados.
- **ACT-19:** QUANDO uma carga for confirmada, falhar ou expirar, ENTÃO o sistema DEVE registrar organização, responsável quando disponível, tipo, estado e contagens, sem nomes, telefones, e-mails, conteúdo do arquivo, senhas ou tokens em logs. O resumo não deve se tornar um arquivo permanente com dados pessoais.

## Varredura das dimensões implícitas

| Dimensão | Cobertura |
|---|---|
| Validação e limites | ACT-04, 06, 07; campos opcionais não podem alterar preço, comissão ou consentimento |
| Falha e gravação parcial | ACT-05, 09, 11 |
| Idempotência e duplicidade | ACT-08, 10, 12 |
| Autorização e limites de requisição | ACT-17; 10 envios/hora e 30 confirmações/minuto por administrador–organização |
| Concorrência e ordenação | ACT-10, 11; ordenação de linhas define a primeira ocorrência válida |
| Ciclo de vida e expiração | ACT-15, 16, 18 |
| Observabilidade | ACT-19; marco de ativação em ACT-15 |
| Falha de dependência externa | N/A: carga e roteiro não chamam provedores externos; indisponibilidade de armazenamento local é falha de carga e não produz gravação parcial |
| Integridade de transições | ACT-09, 10, 18; prévia não autoriza mudança de arquivo após sua revisão |

## Matriz de cobertura esperada

Os testes deverão derivar dos resultados acima. Valores esperados são definidos nesta spec, e não calculados copiando a implementação.

| Grupo | Critérios | Evidência mínima |
|---|---|---|
| Capacidade | ACT-01–03 | Clientes acima dos limites antigos; base existente e plano novo; preços e demais limites preservados; portal/admin coerentes |
| Leitura e validação | ACT-04–08 | CSV/XLSX; limite exato e excesso; linha inválida; normalização; duplicidade interna e existente; nenhum cadastro na prévia |
| Confirmação | ACT-09–12 | Contagens fixas; repetição; rollback; concorrência e mudança da prévia; cap de serviços no lote |
| Jornada de preparação | ACT-13–16 | Dados prévios; retomada; ocultar/reabrir; marco único; histórico sem data confiável; organização diferente |
| Isolamento e ciclo de vida | ACT-17–19 | Não autenticado/atendente/outro tenant; expiração com relógio controlado; limpeza de arquivo; logs sem dados pessoais |

## Rastreabilidade e gate de aprovação

Execução parcial: T01–T27 concluídas, T28–T38 pendentes. Cobertura por critério em [tasks.md](tasks.md) e evidências em execution-b1/b2/b3/b4/b5.md. ACT-01 a ACT-19 ainda não receberam validação final da feature inteira; revisões de T22/T23/T24 cobrem apenas seus respectivos escopos.

Antes de Execute: todos os contratos do Design devem estar precisos; testes derivados dos critérios; tarefas atômicas; oferta de agentes se o lote exceder o orçamento da skill. A confirmação desta spec autoriza passar ao Design e aprova as premissas de produto registradas, sem declarar as etapas seguintes concluídas.

## Critérios de sucesso

- Um salão já no limite antigo consegue cadastrar cliente sem mudar de plano ou preço.
- Um administrador importa dados reais pelo modelo, revisa e confirma uma vez, sem sobrescrita ou duplicação por repetição.
- Um salão novo identifica o que falta para operar e alcança o primeiro atendimento concluído com marcos retomáveis.
- Salões existentes não recebem métricas retroativas inventadas nem perdem cadastros ou configurações.
- Os gates derivados desta spec passam e o Verifier independente registra evidência por critério, incluindo o sensor de discriminação previsto pela skill.
