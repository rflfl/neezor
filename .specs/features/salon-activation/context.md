# Ativação do salão — contexto

**Coletado:** 2026-12-15. **Spec:** [spec.md](spec.md).
**Status:** Aprovado pelo usuário em 15/12/2026, juntamente com a spec e suas premissas.

## Limite da entrega

Clientes sem limite comercial em todos os planos, importação de clientes/serviços com prévia e confirmação, e roteiro opcional até o primeiro atendimento concluído. As demais prioridades permanecem no [programa](../../project/COMPETITIVE_ROADMAP.md).

## Decisões confirmadas pelo usuário

### Política de clientes e planos

- Resposta: **“Clientes ilimitados em todos os planos; manter preços e equipe”.**
- A pergunta explicitava organizações atuais e novos cadastros. A mudança cobre a base existente, e não somente os valores do seeder.
- Não há autorização para reajustar preços nem alterar limites de profissionais.

### Duplicidades na importação

- Resposta: **“Preservar cadastro existente e informar duplicidades”.**
- Não preencher campos vazios, mesclar ou substituir cadastros automaticamente.
- Importação não deve reativar um cadastro excluído/inativo implicitamente.

## Premissas aprovadas em conjunto

- Administrador executa a carga; atendimento manual mantém as permissões atuais.
- Primeira versão com modelos de CSV e XLSX de clientes e serviços, até 5 MiB e 5.000 linhas; no Design aprovado em 15/12/2026, acrescentou-se guarda XLSX de até 64 MiB somados após descompactação ZIP, antes da abertura pelo parser.
- Prévia sem efeitos, erros bloqueiam a carga, duplicidades são exclusões visíveis e confirmação é atômica e repetível com segurança.
- Serviço duplicado é identificado pelo nome normalizado; todos os campos financeiros precisam ser fornecidos e válidos.
- Preparação não bloqueia uso nem redireciona usuário de forma obrigatória; preferência de exibição é por usuário/organização.
- Primeiro atendimento concluído e primeiro recebimento são marcos diferentes; esta versão acompanha o primeiro.
- Prévia expira em 24 horas e o arquivo/conteúdo de linhas é removido em até 48 horas.
- Detalhes completos e resultados esperados constam dos critérios ACT-01 a ACT-19 da spec.

Esses itens foram aprovados em conjunto com o escopo em 15/12/2026. Não precisam de nova confirmação individual; qualquer alteração posterior deve ser refletida na spec.

## Abordagem técnica escolhida em 15/12/2026

O usuário escolheu explicitamente a alternativa 1: processamento síncrono com estado persistido, com viabilidade condicionada à comprovação do orçamento operacional nos limites aprovados. O [Design](design.md) foi integralmente aprovado pelo usuário em 15/12/2026, autorizando preparar Tasks. A aprovação inclui a guarda XLSX de 64 MiB descompactados, OpenSpout `^4.32` com lock inicial 4.32.0 e orçamento de até 15s/128 MiB por operação síncrona como gate mensurável ainda não demonstrado. Não autoriza declarar benchmark ou implementação concluídos.

## Escolhas técnicas em detalhamento

Parser de planilhas, esquema de persistência, locks e estrutura das telas são detalhados no Design; o processamento síncrono com estado persistido já foi escolhido. A inspeção encontrou os modelos, APIs e telas existentes; não foi assumida uma biblioteca de Excel inexistente nas dependências.

O Design deve respeitar isolamento por `organization_id`, importações Vue com casing correto, regras financeiras e as decisões históricas de remover caixa obrigatório e o módulo antigo de pacotes. Novas regras de negócio devem seguir a organização por domínio requerida pelas regras locais.

## Trabalho já presente no checkout

Branch `develop` com alterações anteriores de billing, documentação e pipeline RAG. Essas alterações não foram produzidas por esta fase e não devem ser sobrescritas ou incluídas automaticamente nos commits futuros. Os arquivos novos de planejamento desta entrega são separados dessas alterações.

## Ideias adiadas

Atualização assistida de duplicados, migração de histórico, importação de colunas de concorrentes, WhatsApp, recuperação de agenda, estoque/margem e pagamentos do consumidor: novas entregas após o escopo atual.
