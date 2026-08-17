# Central de Suporte — Neezor

Bem-vindo à documentação de suporte do **Neezor**, a plataforma de gestão para salão de beleza. Aqui você encontra o passo a passo completo de todas as funcionalidades do sistema.

---

## Sumário

1. [Primeiros Passos](#primeiros-passos)
2. [Dashboard](#dashboard)
3. [Notificações](#notificacoes)
4. [Agenda](#agenda)
5. [Clientes](#clientes)
6. [Profissionais](#profissionais)
7. [Serviços](#servicos)
8. [Categorias de Serviços](#categorias-de-servicos)
9. [Categorias de Despesas](#categorias-de-despesas)
10. [Lançamentos Diários](#lancamentos-diarios)
11. [Caixa](#caixa)
12. [Transações de Caixa](#transacoes-de-caixa)
13. [Pacotes de Serviços](#pacotes-de-servicos)
14. [Empresa](#empresa)
15. [Agendamento Online](#agendamento-online)
16. [Assinatura e Plano](#assinatura-e-plano)
17. [Privacidade e LGPD](#privacidade-e-lgpd)
18. [Programa de Fidelidade](#programa-de-fidelidade)
19. [Comissões](#comissoes)
20. [Relatórios](#relatorios)
21. [Dúvidas Frequentes FAQ](#duvidas-frequentes)

---

## Primeiros Passos

Antes de começar a operar o salão no Neezor, é necessário realizar a configuração inicial. Siga o checklist abaixo na ordem indicada.

### Checklist de Configuração Inicial

- [ ] **Cadastrar os serviços** com valores e percentuais de comissão
- [ ] **Cadastrar profissionais** e definir permissões
- [ ] **Cadastrar as primeiras clientes**
- [ ] **Abrir o primeiro caixa** do dia
- [ ] **Realizar o primeiro lançamento** de atendimento

### 1. Cadastrar Serviços

Acesse o menu **Serviços** e clique em "Novo Serviço". Preencha:

- **Nome do serviço**: ex: Corte, Escova, Mechas
- **Categoria**: opcional, para organização
- **Duração**: tempo médio em minutos
- **Valor**: preço de venda ao cliente
- **Percentual da profissional**: quanto a profissional recebe (ex: 40%)
- **Percentual do salão**: o sistema calcula automaticamente o restante (ex: 60%)

> **Importante**: a soma dos percentuais deve ser exatamente 100%.

Serviços podem ser ativados ou inativados a qualquer momento sem perder o histórico.

### 2. Cadastrar Profissionais

Acesse o menu **Profissionais** e clique em "Nova Profissional". Preencha nome, telefone, e-mail e, se desejar, um percentual padrão de comissão. Esse percentual será sugerido automaticamente nos lançamentos, mas pode ser alterado caso a caso.

### 3. Cadastrar Clientes

Acesse o menu **Clientes** e clique em "Nova Cliente". O telefone é obrigatório e deve ser único por salão. O sistema não permite duplicidade de telefone para evitar cadastros repetidos.

### 4. Abrir o Caixa

Acesse o menu **Caixa** e clique em "Abrir Caixa" no início do expediente. Informe o **fundo inicial** (valor em dinheiro disponível no caixa). O caixa precisa estar aberto para que os lançamentos de pagamentos sejam registrados automaticamente.

### 5. Realizar o Primeiro Lançamento

Acesse o menu **Lançamentos** e registre um atendimento: selecione cliente, serviço, profissional, forma de pagamento e confirme. O sistema atualiza o caixa e a comissão automaticamente.

---

## Dashboard

O **Dashboard** é a tela inicial que aparece assim que você faz login. Ele concentra os números mais importantes do dia e do mês para facilitar a tomada de decisão rápida.

### Indicadores Exibidos

| Indicador | O que significa |
|-----------|-----------------|
| **Atendimentos do dia** | Quantidade total de atendimentos registrados hoje (agenda + lançamentos) |
| **Caixa** | Status do caixa: **Aberto** ou **Fechado**. Mostra também o valor em caixa no momento |
| **Faturamento diário** | Soma de todos os atendimentos pagos no dia atual |
| **Comissões do dia** | Total que deve ser repassado às profissionais pelos atendimentos de hoje |
| **Lucro estimado do mês** | Receitas do mês menos comissões e despesas operacionais |

### Alertas Operacionais

O dashboard também exibe alertas como:
- Caixa ainda não aberto no dia
- Atendimentos pendentes de pagamento
- Profissionais sem lançamentos no dia

### Como Usar

1. Faça login no sistema
2. O dashboard carrega automaticamente
3. Verifique se o caixa está aberto
4. Acompanhe o faturamento ao longo do dia
5. Use os números para planejar a agenda do dia seguinte

---

## Notificações

O sino no topo da tela concentra os avisos importantes da sua operação, sem precisar navegar até cada tela para descobrir o que mudou.

### Onde Encontrar

Clique no ícone de sino no cabeçalho, em qualquer página do sistema. Um indicador vermelho aparece sobre o ícone quando há notificações não lidas.

### Como Funciona

1. Clique no sino para abrir a lista de notificações recentes
2. Clique em uma notificação para marcá-la como lida e ser levado à tela relacionada (ex: um agendamento, um lançamento pendente)
3. Use "Marcar todas como lidas" para limpar o indicador de uma vez

> A lista é atualizada automaticamente em segundo plano, então novos avisos aparecem sem precisar recarregar a página.

---

## Agenda

A **Agenda** é o centro da operação do salão. É por aqui que você organiza os horários das clientes e acompanha o status de cada atendimento.

### Visualizações Disponíveis

- **Diária**: hora a hora do dia selecionado
- **Semanal**: visão de toda a semana
- **Mensal**: calendário completo do mês

### Como Agendar um Atendimento

1. Clique no dia desejado no calendário
2. Selecione o **horário** disponível
3. Escolha a **cliente** (busque por nome ou telefone)
4. Selecione o **serviço**
5. Escolha a **profissional**
6. O sistema preenche automaticamente o **valor** e a **regra de comissão**
7. Clique em "Salvar"

O atendimento fica registrado na agenda do dia com status **Agendado**.

### Status dos Atendimentos

| Status | Significado |
|--------|-------------|
| **Agendado** | Horário reservado, cliente ainda não chegou |
| **Confirmado** | Cliente confirmou presença |
| **Em atendimento** | Cliente está sendo atendida no momento |
| **Finalizado** | Serviço concluído |
| **Cancelado** | Atendimento cancelado (não gera comissão) |
| **Faltou** | Cliente não compareceu (não gera comissão) |

### Ações na Agenda

- **Remarcar**: arraste o atendimento para outro horário ou edite a data
- **Cancelar**: mude o status para Cancelado. A comissão é revertida automaticamente se o caixa ainda não foi fechado
- **Encaixe**: adicione um atendimento em horário já ocupado (será exibido com alerta visual)
- **Filtrar por profissional**: use o filtro lateral para ver apenas a agenda de uma profissional específica

> Um atendimento fora do horário de funcionamento do salão ou de um [bloqueio de disponibilidade](#profissionais) da profissional exibe o alerta **"Fora do horário"** no card, para que a equipe reconfirme com a cliente.

### Dicas

- Use a visualização semanal para planejar a semana toda de uma vez
- Atualize o status para "Em atendimento" quando a cliente chegar
- Marque como "Finalizado" imediatamente após o pagamento para manter o caixa atualizado

---

## Clientes

O cadastro de **Clientes** garante que você tenha sempre à mão os dados pessoais e o histórico de atendimentos de quem frequenta o salão.

### Campos do Cadastro

- **Nome completo**
- **Telefone** (obrigatório, deve ser único)
- **E-mail** (opcional)
- **Data de nascimento** (opcional, útil para enviar ofertas de aniversário)
- **Observações** (opcional, ex: alergias, preferências)

### Buscar Cliente

Na tela de Clientes, use a barra de busca para procurar por:
- **Nome**: digite parte do nome
- **Telefone**: digite os números (com ou sem máscara)

### Histórico de Serviços

Ao clicar no nome de uma cliente, você acessa o histórico completo:
- Todos os atendimentos realizados
- Valor total gasto no salão
- Serviços mais frequentes
- Última visita

### Editar Cadastro

Você pode editar os dados pessoais a qualquer momento sem perder o histórico de atendimentos. O telefone só pode ser alterado se não houver outra cliente com o mesmo número.

### Como Evitar Duplicidade

O sistema **impede o cadastro de dois clientes com o mesmo telefone** dentro do mesmo salão. Se tentar cadastrar um telefone já existente, uma mensagem de erro será exibida com o nome da cliente já cadastrada.

---

## Profissionais

A área de **Profissionais** mantém o cadastro de quem realiza os atendimentos no salão. Cada profissional pode ter um percentual padrão de comissão e, se quiser, comissões especiais por serviço.

### Cadastrar uma Profissional

1. Acesse o menu **Profissionais** e clique em "Nova Profissional"
2. Preencha:
   - **Nome** (obrigatório)
   - **Telefone** (opcional)
   - **E-mail** (opcional)
   - **Percentual padrão de comissão** (opcional): sugerido automaticamente nos lançamentos quando o serviço não tem percentual próprio
3. Salve

### Ativar e Inativar

Profissionais inativos não aparecem nas listas de seleção da agenda nem dos lançamentos, mas todo o histórico financeiro e de comissões permanece intacto.

### Histórico da Profissional

Ao abrir o cadastro, o sistema mostra os relacionamentos da profissional:

- **Agendamentos** recentes
- **Lançamentos diários** recentes

Você também pode conferir o **ranking de comissões** na área de **Relatórios**, filtrando pelo nome da profissional.

### Bloqueios de Disponibilidade

Além do [Horário de Funcionamento](#empresa) geral do salão, você pode bloquear horários específicos de uma profissional (ex: folga, consulta médica, férias, curso). Esses bloqueios impedem que a profissional apareça como disponível na agenda e no [agendamento online](#agendamento-online) naquele intervalo.

1. Na lista de **Profissionais**, clique no ícone de bloqueio (relógio) na profissional desejada
2. Clique em "Novo Bloqueio"
3. Preencha:
   - **Data**
   - **Dia inteiro** (marque para bloquear o dia todo) ou informe **horário de início e fim** específicos
   - **Motivo** (opcional, ex: "Férias", "Consulta médica")
4. Salve

> Um agendamento criado fora do horário de funcionamento do salão ou da disponibilidade da profissional (por exemplo, criado manualmente, apesar do bloqueio) exibe um alerta **"Fora do horário"** no card da agenda, para chamar atenção da equipe.

Para remover um bloqueio antes da data, abra a lista de bloqueios da profissional e exclua o registro.

---

## Serviços

O **Catálogo de Serviços** centraliza tudo o que o salão oferece, com valores de venda e regras de repasse para as profissionais.

### Cadastrar um Serviço

1. Acesse **Serviços** e clique em "Novo Serviço"
2. Preencha os campos:
   - **Nome**: nome do serviço (ex: Corte Feminino)
   - **Categorias**: selecione uma ou mais categorias (ex: Corte, Coloração, Tratamento). Veja mais em [Categorias de Serviços](#categorias-de-servicos)
   - **Duração**: tempo médio em minutos (ex: 60)
   - **Valor**: preço cobrado do cliente (ex: R$ 120,00)
   - **% Profissional**: quanto a profissional ganha (ex: 40%)
   - **% Salão**: quanto fica para o salão (ex: 60%)
3. O sistema calcula automaticamente os valores em reais
4. Clique em "Salvar"

### Ativar e Inativar Serviços

- Serviços **ativos** aparecem na agenda e nos lançamentos
- Serviços **inativos** ficam ocultos para novos agendamentos, mas mantêm todo o histórico financeiro
- Use inativação para serviços sazonais ou descontinuados

### Alterar Valores

Você pode alterar o valor de um serviço a qualquer momento. **Importante**: a alteração só afeta atendimentos futuros. Atendimentos já realizados mantêm o valor original para preservar o histórico financeiro.

### Percentuais Específicos

Se uma profissional tiver uma negociação diferente para um serviço específico, você pode alterar o percentual diretamente no lançamento ou no agendamento, sem precisar reconfigurar o serviço no catálogo.

---

## Categorias de Serviços

As **Categorias de Serviços** organizam o catálogo de serviços do salão em agrupamentos lógicos (ex: Cabelo, Manicure, Estética) para facilitar filtros, relatórios e a busca no formulário de lançamento. Cada serviço pode pertencer a **uma ou mais categorias** simultaneamente.

### Onde Encontrar

Acesse o menu **Cadastros** → **Categorias** (submenu) → **Categorias de Serviços**. Você também pode gerenciar pela rota `/categorias-servicos`.

### Cadastrar uma Categoria

1. Clique em "Nova Categoria"
2. Preencha o **Nome** (ex: "Cabelo", "Coloração", "Estética Facial")
3. Salve

> O sistema impede duas categorias com o mesmo nome dentro do mesmo salão. Caso a categoria tenha sido desativada (excluída), o nome é liberado para uso novamente.

### Vincular a um Serviço

No cadastro ou edição de um **Serviço**, selecione uma ou mais categorias no campo **Categorias** (componente de seleção múltipla). O serviço passa a aparecer nos filtros de cada categoria.

### Editar e Excluir

- **Editar**: renomeie a categoria. A alteração reflete imediatamente em todos os serviços vinculados.
- **Excluir**: ao tentar excluir, o sistema informa quantos serviços estão vinculados.
  - Se a contagem for **maior que zero**, a exclusão é **bloqueada** com a mensagem: *"Categoria possui N serviços vinculados. Reatribua antes de excluir."*
  - Se for **zero**, a exclusão é feita e a categoria vai para a lixeira (soft delete), podendo ser restaurada ou ter o nome reutilizado.

### Filtros nos Serviços e Lançamentos

A lista de serviços e os filtros de lançamentos diários suportam a seleção por categoria, permitindo encontrar rapidamente todos os serviços de um mesmo grupo (ex: todos os serviços de "Coloração").

### Categorias Pré-definidas no Cadastro

Ao cadastrar um novo salão, **as categorias de serviço não são criadas automaticamente** — você deve criar as categorias que refletem o seu negócio. Isso permite flexibilidade total (cada salão tem sua própria organização).

---

## Categorias de Despesas

As **Categorias de Despesas** organizam os gastos operacionais do salão (Água, Luz, Aluguel, etc.) e alimentam o **breakdown por categoria** no Relatório de Despesas. Cada despesa pode ser vinculada a **uma ou mais categorias** simultaneamente.

### Onde Encontrar

Acesse o menu **Cadastros** → **Categorias** (submenu) → **Categorias de Despesas**. Você também pode gerenciar pela rota `/categorias-despesas`.

### Categorias Pré-definidas (Padrão do Sistema)

Ao cadastrar um novo salão, o sistema cria automaticamente as **12 categorias padrão** para você já começar a lançar despesas sem fricção:

| Categoria | Uso comum |
|-----------|-----------|
| **Água** | Conta mensal de água |
| **Luz** | Conta de energia elétrica |
| **Aluguel** | Aluguel do salão |
| **Internet** | Plano de internet |
| **Produtos** | Shampoos, condicionadores, produtos para revenda |
| **Materiais** | Luvas, papel alumínio, descartáveis |
| **Salário** | Salário de funcionários fixos |
| **Pró-labore** | Retirada da proprietária |
| **Marketing** | Anúncios, impulsionamento, panfletos |
| **Manutenção** | Consertos, pintura, equipamentos |
| **Impostos** | DAS, ISS, outros impostos |
| **Outros** | Despesas que não se encaixam nas demais |

> As categorias padrão existem em **cada salão separadamente**, garantindo que cada organização tenha sua própria lista.

### Cadastrar uma Categoria Personalizada

1. Clique em "Nova Categoria de Despesa"
2. Preencha o **Nome** (ex: "Treinamentos", "Material de Limpeza")
3. Salve

> O nome deve ser único dentro do seu salão. Categorias desativadas liberam o nome para reuso.

### Vincular a uma Despesa Mensal

No cadastro de uma **Despesa Mensal** (em **Relatórios** → aba **Despesas** → "Nova Despesa"), selecione uma ou mais categorias no campo **Categorias**. A despesa passa a ser contabilizada nos relatórios por categoria.

### Editar e Excluir

- **Editar**: renomeie a categoria. A alteração reflete nos relatórios imediatamente.
- **Excluir**: ao tentar excluir, o sistema informa quantas despesas estão vinculadas.
  - Se a contagem for **maior que zero**, a exclusão é **bloqueada** com a mensagem: *"Categoria possui N despesas vinculadas. Reatribua antes de excluir."*
  - Se for **zero**, a exclusão é feita e a categoria vai para a lixeira (soft delete).

### Relatório por Categoria

Na aba **Despesas** do Relatório, o sistema exibe o **totalizador por categoria** mostrando quanto foi gasto em cada categoria no período selecionado. Categorias desativadas (excluídas) não aparecem nesse totalizador.

---

## Lançamentos Diários

Os **Lançamentos Diários** são a forma rápida de registrar atendimentos realizados, principalmente para:
- Encaixes de última hora
- Atendimentos sem pré-agendamento (walk-ins)
- Rotina operacional corrida no balcão

### Como Lançar um Atendimento

1. Acesse o menu **Lançamentos**
2. Clique em "Novo Lançamento"
3. Selecione a **cliente** (ou cadastre rapidamente uma nova)
4. Escolha o **serviço**
5. Selecione a **profissional**
6. Confirme o **valor** do atendimento
7. O sistema calcula automaticamente a **comissão** da profissional e a **parte do salão**
8. Selecione a **forma de pagamento**:
   - **Dinheiro**
   - **Cartão**
   - **PIX**
   - **Misto** (mais de uma forma)
9. Marque se está **Pago** ou **Pendente**
10. Clique em "Salvar"

### Pagamento Pendente

Se o atendimento for marcado como **Pendente**:
- O valor não entra no caixa imediatamente
- A comissão da profissional é calculada, mas o repasse só deve ser feito após o recebimento
- Você pode filtrar os pendentes e baixá-los posteriormente

### Edição Antes do Fechamento

Lançamentos podem ser editados ou excluídos **até o fechamento do caixa do dia**. Após o fechamento, o registro fica bloqueado para alteração para garantir a integridade financeira.

### Vínculo com Caixa

Se houver um caixa aberto, o sistema associa automaticamente o lançamento ao caixa do dia. Se não houver caixa aberto, o sistema exibe um alerta.

---

## Caixa

O controle de **Caixa** é obrigatório para acompanhar as entradas e saídas do salão ao longo do dia.

### Abrir o Caixa

1. Acesse **Caixa** no início do expediente
2. Clique em "Abrir Caixa"
3. Informe o **fundo inicial** (valor em dinheiro que existe no caixa no momento da abertura)
4. Confirme

> **Atenção**: sem caixa aberto, os recebimentos em dinheiro não serão registrados automaticamente.

### Recebimentos

Durante o dia, os lançamentos de atendimentos pagos alimentam o caixa automaticamente. O sistema separa por forma de pagamento:
- **Dinheiro**: soma ao saldo físico do caixa
- **Cartão**: registrado como receita, mas não entra no saldo físico
- **PIX**: registrado como receita, mas não entra no saldo físico
- **Misto**: cada parte é contabilizada na forma correspondente

### Transações de Caixa

Além dos recebimentos automáticos dos atendimentos, você pode registrar manualmente outras movimentações. No menu **Caixa** (desktop) ou diretamente na página do caixa (mobile), você encontrará as seguintes opções:

| Tipo | Quando usar | Acesso |
|------|-------------|--------|
| **Entrada** | Receita extra (ex: venda de produto, pagamento de dívida antiga) | Menu Caixa → Entradas |
| **Saída** | Pagamento de despesas do dia (ex: entrega de material, lanche) | Menu Caixa → Saídas |
| **Sangria** | Retirada de dinheiro do caixa para segurança ou depósito | Menu Caixa → Sangrias |
| **Suprimento** | Adição de dinheiro ao caixa (ex: troco adicional) | Menu Caixa → Suprimentos |

#### Como Registrar uma Transação

1. Acesse o tipo desejado (Entrada, Saída, Sangria ou Suprimento)
2. Clique em "Nova [Tipo]"
3. Preencha:
   - **Descrição**: o que está sendo registrado
   - **Valor**: em reais
   - **Forma de pagamento**: Dinheiro, PIX, Cartão ou Misto
4. Salve

> **Importante**: transações só podem ser registradas enquanto o caixa estiver **aberto**. O sistema atualiza o saldo esperado automaticamente.

#### Resumo na Página do Caixa

Na página principal do caixa, você visualiza um resumo consolidado:
- **Abertura**: fundo inicial
- **Recebido**: soma de todos os recebimentos + entradas/suprimentos - saídas/sangrias
- **Total Esperado**: o que deveria ter em caixa
- **Transações por tipo**: breakdown de entradas, saídas, sangrias e suprimentos

### Fechar o Caixa

Ao final do expediente:

1. Acesse **Caixa** e clique em "Fechar Caixa"
2. O sistema mostra o **saldo esperado** (fundos iniciais + entradas em dinheiro - saídas em dinheiro)
3. Conte o dinheiro físico e informe o **saldo real contado**
4. O sistema calcula a **diferença** (saldo real - saldo esperado)

#### Se houver divergência

- Se a diferença for diferente de zero, o sistema **exige uma justificativa**
- Exemplos de justificativa: erro de troco, pagamento esquecido de saída, nota rasgada
- A divergência fica registrada no histórico para conferência futura

#### Após o fechamento

- O caixa do dia é **bloqueado** para novas alterações
- Lançamentos não podem mais ser editados ou excluídos
- O relatório do dia fica disponível em **Relatórios**

---

## Transações de Caixa

As **Transações de Caixa** permitem registrar movimentações financeiras que não são atendimentos diretos, como vendas de produtos, pagamentos de despesas pontuais, sangrias e suprimentos.

### Tipos de Transação

| Tipo | Descrição | Efeito no Caixa |
|------|-----------|-----------------|
| **Entrada** | Receita extra (venda de produto, pagamento de dívida antiga) | Aumenta o saldo esperado |
| **Saída** | Pagamento de despesa do dia (material, lanche) | Diminui o saldo esperado |
| **Sangria** | Retirada de dinheiro para segurança ou depósito | Diminui o saldo esperado |
| **Suprimento** | Adição de dinheiro ao caixa (troco extra) | Aumenta o saldo esperado |

### Como Acessar (Desktop)

No menu lateral, clique em **Caixa** para expandir o submenu:
- **Visão Geral**: página principal do caixa
- **Entradas**: lista e cadastro de receitas extras
- **Saídas**: lista e cadastro de pagamentos pontuais
- **Sangrias**: lista e cadastro de retiradas
- **Suprimentos**: lista e cadastro de adições

### Como Acessar (Mobile)

Na página do **Caixa**, quando o caixa estiver aberto, aparecerão 4 botões:
- **+ Entrada** (verde)
- **+ Saída** (vermelho)
- **+ Sangria** (laranja)
- **+ Suprimento** (azul)

Clique no tipo desejado para ir diretamente à página de cadastro.

### Como Registrar

1. Acesse o tipo de transação desejado
2. Clique em "Nova [Tipo]"
3. Preencha:
   - **Descrição**: ex: "Venda de shampoo", "Compra de luvas"
   - **Valor**: em reais
   - **Forma de pagamento**: Dinheiro, PIX, Cartão ou Misto
4. Salve

> **Atenção**: o caixa precisa estar **aberto** para registrar transações. Se estiver fechado, o botão ficará desabilitado.

### Edição e Exclusão

- Transações podem ser editadas ou excluídas enquanto o caixa estiver aberto
- Ao editar, o saldo esperado é recalculado automaticamente
- Ao excluir, o valor é revertido no saldo esperado

---

## Pacotes de Serviços

Os **Pacotes de Serviços** permitem vender ao cliente um conjunto de sessões de um mesmo serviço por um preço único (ex: "Pacote de 5 sessões de Manicure por R$ 200"). Cada pacote comprado mantém o **controle automático de sessões restantes**, garantindo que o cliente use exatamente as sessões contratadas.

### Onde Encontrar

Acesse o menu **Pacotes** (rota `/pacotes`). A área é dividida em duas partes:

- **Modelos de Pacote**: definição dos pacotes que o salão oferece
- **Pacotes Vendidos**: pacotes adquiridos pelos clientes, com sessões restantes

### Criar um Modelo de Pacote

1. Acesse **Pacotes** e clique em "Novo Modelo"
2. Preencha:
   - **Nome**: descrição do pacote (ex: "Manicure - 5 sessões", "Hidratação Mensal")
   - **Quantidade de sessões**: número total de sessões incluídas (ex: 5)
   - **Preço**: valor total cobrado pelo pacote
   - **Ativo**: deixe marcado para que o pacote apareça como opção na hora da venda
3. Salve

> Modelos inativos ficam ocultos para novas vendas, mas continuam disponíveis para os clientes que já compraram.

### Vender um Pacote a uma Cliente

1. Acesse o cadastro da cliente (menu **Clientes** → selecione a cliente)
2. Clique em "Vender Pacote" (ou em **Pacotes** → "Nova Venda")
3. Selecione:
   - **Cliente**
   - **Modelo de pacote**
   - **Forma de pagamento** (Dinheiro, Cartão, PIX ou Misto)
4. Confirme

> **Importante**: o caixa precisa estar **aberto** para registrar a venda. O sistema cria automaticamente uma **transação de caixa do tipo Entrada** com o valor do pacote e adiciona esse valor ao saldo esperado do caixa.

Ao concluir, o sistema gera um registro de **compra de pacote** com a quantidade de sessões totais e restantes (igual ao total no momento da venda).

### Usar uma Sessão do Pacote

Quando a cliente for consumir uma sessão do pacote (em um agendamento ou lançamento), o sistema permite **utilizar a sessão** vinculada à compra:

1. Abra o atendimento (agendamento ou lançamento) da cliente
2. Clique em "Usar Pacote"
3. Selecione a **compra de pacote** da cliente (o sistema lista apenas as que possuem sessões restantes)
4. Confirme

Após o uso:

- A sessão é debitada automaticamente
- O sistema registra um **histórico de uso do pacote**
- A cliente vê o saldo atualizado nas próximas consultas

> Se a cliente não tiver sessões restantes, o sistema exibe a mensagem *"Sem sessões disponíveis neste pacote"* e bloqueia o uso.

### Acompanhar Pacotes da Cliente

No cadastro da cliente, a aba **Pacotes** mostra:

- **Pacotes ativos** (com sessões restantes)
- **Pacotes esgotados** (sessões restantes = 0)
- **Histórico de uso**: data e atendimento que consumiu cada sessão

### Edição e Cancelamento

- **Editar modelo**: alterar nome, preço ou sessões totais afeta apenas **novas vendas**. Compras já feitas mantêm o preço e a quantidade contratada.
- **Cancelar compra**: ao excluir uma venda de pacote, todas as sessões voltam para "0 utilizadas" e a transação de caixa associada também é revertida (enquanto o caixa estiver aberto).

### Pacotes nos Relatórios

Os valores vendidos como pacote aparecem no **faturamento** (a partir da venda) e no **fluxo de caixa**. As sessões consumidas depois **não geram novo lançamento financeiro** — o faturamento já foi reconhecido na venda.

---

## Empresa

A tela **Empresa** reúne os dados cadastrais do salão — informações usadas em recibos, comunicações e no cadastro fiscal, separadas dos seus dados pessoais de usuário.

### Onde Encontrar

No menu lateral, acesse **Conta** → **Empresa** (rota `/empresa`).

### Campos Disponíveis

- **Logo**: imagem do salão (JPG, PNG ou WEBP, até 2MB), exibida no cabeçalho de recibos e comunicações
- **Nome do Salão**
- **CNPJ**
- **Telefone**
- **E-mail de Contato**
- **Endereço completo**: CEP, logradouro, número, complemento, bairro, cidade e UF

### Quem Pode Editar

Apenas usuários com perfil **administrador** podem alterar os dados da empresa. Demais perfis podem visualizar a tela, mas os campos ficam bloqueados para edição.

### Como Atualizar

1. Acesse **Empresa** no menu **Conta**
2. Edite os campos desejados (CNPJ, telefone e CEP têm máscara automática)
3. Para trocar a logo, clique em "Selecionar imagem"; para removê-la, clique em "Remover"
4. Clique em "Salvar"

### Horário de Funcionamento

Ainda na tela **Empresa**, a seção **Horário de Funcionamento** define os dias e horários em que o salão atende. Esse horário é usado para sinalizar agendamentos fora do expediente (veja [Ações na Agenda](#agenda)) e para calcular os horários oferecidos no [agendamento online](#agendamento-online).

1. Para cada dia da semana, marque a caixa para indicar que o salão **abre** naquele dia
2. Se o dia estiver marcado, informe o **horário de abertura** e o **horário de fechamento**
3. Dias desmarcados ficam marcados como "Fechado"
4. Clique em "Salvar"

> Apenas usuários **administradores** podem editar o horário de funcionamento; os demais perfis visualizam a tela somente leitura.

### Equipe

A seção **Equipe**, também na tela **Empresa**, lista todos os usuários com acesso ao salão e permite convidar novos membros.

- **Lista de membros**: mostra nome, e-mail e papel (**Admin** ou **Atendente**) de cada usuário. Administradores podem trocar o papel de um membro ou removê-lo do salão.
- **Convidar Membro**: informe o e-mail e o papel desejado (Admin ou Atendente) e clique em "Convidar". O convidado recebe um link de convite por e-mail; ao aceitar, é automaticamente vinculado ao salão.
- **Convites Pendentes**: lista os convites ainda não aceitos, com a data de envio. Um administrador pode cancelar um convite pendente a qualquer momento.

> Apenas administradores podem convidar, alterar papéis ou remover membros.

---

## Agendamento Online

O **Agendamento Online** é uma página pública onde as clientes marcam horário sozinhas, sem precisar ligar ou falar com a recepção — ideal para divulgar nas redes sociais ou no WhatsApp do salão.

### Onde Fica

A página fica disponível em um link único do seu salão, no formato `neezor.com/agendar/nome-do-seu-salao`. Você encontra e copia esse link na tela **Empresa**, na seção **Link de Agendamento Online** — basta clicar em "Copiar link" e compartilhar com suas clientes (rede social, WhatsApp, Google Meu Negócio, etc.).

### Como a Cliente Agenda

1. A cliente acessa o link do salão e vê o nome/logo do salão, os **serviços ativos** e as **profissionais ativas**
2. Escolhe o **serviço** e a **profissional**
3. Escolhe uma **data**; o sistema mostra apenas os **horários realmente disponíveis**, considerando o [horário de funcionamento](#empresa), os agendamentos já existentes e os [bloqueios de disponibilidade](#profissionais) da profissional
4. Preenche **nome** e **telefone** para identificação
5. Confirma o agendamento

### O Que Acontece no Sistema

- Um novo agendamento é criado automaticamente na **Agenda** do salão, com status **Agendado**
- Se já existir uma cliente cadastrada com o telefone informado, o agendamento é vinculado a ela; caso contrário, um novo cadastro de cliente é criado
- A cliente registra o consentimento de uso dos seus dados (LGPD) ao confirmar o agendamento

> A página de agendamento online é pública e não exige login — apenas os serviços e profissionais **ativos** aparecem para a cliente.

---

## Assinatura e Plano

A tela **Assinatura**, acessível pelo menu **Conta** → **Assinatura** (rota `/billing`), mostra o plano contratado pelo salão e permite gerenciar a assinatura.

### O Que Você Encontra

- **Status da assinatura**: Em trial, Ativa, Pagamento pendente, Cancelada ou Suspensa
- **Uso atual x limites do plano**: barras de uso para clientes, profissionais, usuários e serviços cadastrados em relação aos limites do plano contratado
- **Plano vigente** e **planos disponíveis** para upgrade/downgrade
- **Histórico de cobranças/mudanças de plano**

### Trocar de Plano

1. Acesse **Assinatura** no menu **Conta**
2. Clique em "Trocar de plano" (ou "Assinar", se ainda não houver assinatura ativa)
3. Escolha o novo plano
4. Confirme a mudança

> Uma troca de plano pode ser aplicada imediatamente ou agendada para o início do próximo ciclo, dependendo do tipo de mudança (upgrade ou downgrade). O sistema informa a data em que a mudança entra em vigor.

### Cancelamento

Ao solicitar o cancelamento, a assinatura continua ativa até o fim do período já pago; a tela mostra a **data limite** e permite reverter o cancelamento agendado antes que ele ocorra.

> Em caso de dúvidas sobre cobrança ou pagamento, entre em contato pelo **suporte@neezor.com.br**.

---

## Privacidade e LGPD

O Neezor está em conformidade com a **Lei Geral de Proteção de Dados (LGPD — Lei 13.709/2018)**. Esta seção explica quais dados pessoais o sistema armazena, como eles são usados e quais são os seus direitos.

### Dados Pessoais Coletados

Para operar a plataforma, o Neezor armazena:

| Dado | Origem | Finalidade |
|------|--------|------------|
| **Nome completo** | Cadastro do usuário e das clientes | Identificação no sistema |
| **E-mail** | Cadastro do usuário | Login, recuperação de senha, comunicações operacionais |
| **Telefone** | Cadastro do usuário e das clientes | Identificação única da cliente, contato |
| **Documento (CPF/CNPJ)** | Informado opcionalmente pelo usuário | Emissão de notas fiscais (quando aplicável) |
| **Consentimentos** | Aceite dos Termos de Uso e da Política de Privacidade | Cumprimento da LGPD — registra versão, data, IP e navegador |
| **Logs de acesso** | Sessões autenticadas | Auditoria de segurança |

> Os dados ficam **vinculados ao seu salão (organização)** e isolados de outros salões via tenancy. Cada salão só enxerga os seus próprios dados.

### Onde Atualizar Seus Dados

1. No menu superior, clique no seu avatar
2. Selecione **Configurações** → **Meus Dados**
3. Edite nome, e-mail, telefone ou documento
4. Clique em "Salvar"

Todas as alterações ficam registradas e podem ser revisadas na tela de **Meus Dados**.

> **Atenção**: a tela **Meus Dados** trata apenas dos seus dados pessoais como usuário. Os dados do salão (CNPJ, endereço, telefone comercial, logo) ficam na tela **Empresa** — veja [Empresa](#empresa).

### Exportação dos Seus Dados (Portabilidade)

A LGPD garante o direito de **portabilidade** dos seus dados. O Neezor oferece dois formatos:

- **JSON** (legível por humanos, com formatação): use se quiser revisar todos os seus dados
- **CSV** (pronto para planilha): use se quiser abrir no Excel/Google Sheets

Para exportar:

1. Acesse **Meus Dados**
2. Clique em "Exportar"
3. Escolha o formato (JSON ou CSV)
4. O arquivo é baixado imediatamente

O arquivo contém seus dados pessoais, sua associação ao salão e a data/hora da exportação.

### Termos de Uso e Política de Privacidade

Antes de usar a plataforma, todos os usuários devem aceitar:

- **Termos de Uso** — regras de uso da plataforma
- **Política de Privacidade** — como seus dados são tratados

O sistema registra a **versão aceita**, a **data/hora**, o **endereço IP** e o **navegador** utilizado no momento do aceite.

### Reconsentimento (Atualização de Versão)

Quando os Termos de Uso ou a Política de Privacidade forem atualizados:

1. No próximo login, o sistema detecta a nova versão
2. Você é redirecionado para a tela **"Consentimento necessário"** (rota `/consent-required`)
3. A nova versão é destacada para leitura
4. Clique em "Aceitar" para continuar usando a plataforma
5. O novo consentimento é registrado

> **Importante**: sem o aceite da versão atualizada, as áreas operacionais ficam **bloqueadas**. Você continua logado, mas precisa aceitar antes de usar a agenda, o caixa, etc.

### Direitos do Titular

A LGPD garante ao titular dos dados vários direitos, incluindo:

- **Acesso**: saber quais dados o sistema possui sobre você (use a exportação acima)
- **Correção**: atualizar dados incompletos ou desatualizados (use a tela **Meus Dados**)
- **Portabilidade**: baixar seus dados em formato estruturado (veja exportação acima)
- **Revogação do consentimento**: retirar o aceite dos Termos ou da Política

Para exercer outros direitos (eliminação, oposição, revisão de decisões automatizadas) ou tirar dúvidas sobre tratamento de dados, entre em contato pelo **suporte@neezor.com.br**.

### Segurança e Auditoria

Para proteger seus dados, o Neezor implementa:

- **Autenticação forte** via Laravel Jetstream
- **Isolamento por organização** (multi-tenancy): um salão nunca enxerga os dados de outro
- **Criptografia** de dados sensíveis
- **Logs de auditoria de segurança** registrando tentativas de acesso negado
- **Política de soft delete** que preserva histórico sem perda de integridade

> Em caso de incidente de segurança, a equipe do Neezor segue o procedimento de comunicação previsto na LGPD, notificando os titulares afetados e a ANPD quando aplicável.

---

## Programa de Fidelidade

O **Programa de Fidelidade** permite que suas clientes acumulem pontos a cada atendimento pago e troquem esses pontos por desconto em atendimentos futuros.

### Ativar o Programa

1. No menu superior, acesse **Configurações**
2. Na seção **Programa de Fidelização** (visível apenas para administradores), marque **"Ativar programa de fidelidade"**
3. Informe **quantos pontos a cliente ganha por R$1 gasto** (ex: 1 ponto por real)
4. Clique em "Salvar"

> A regra de pontuação vale para **todo o salão** — não é possível configurar taxas diferentes por serviço ou por cliente.

### Como as Clientes Ganham Pontos

Sempre que um lançamento é marcado como **Pago**, o sistema credita automaticamente `valor do atendimento × pontos por real` à cliente, arredondando para baixo. Se um atendimento pago for editado (mudança de valor) ou excluído, os pontos são ajustados ou estornados automaticamente. Os pontos **não expiram**.

### Consultar o Saldo de uma Cliente

No cadastro da cliente (menu **Clientes** → selecione a cliente), a seção **Fidelização** mostra:
- **Saldo atual de pontos**
- **Histórico de transações**: data, tipo (Ganho, Resgate, Estorno, Reembolso ou Ajuste manual), motivo e quantidade de pontos de cada movimentação

### Resgatar Pontos no Lançamento

Ao registrar ou editar um **Lançamento Diário** para uma cliente com saldo de pontos:

1. Selecione a cliente normalmente
2. O campo **"Pontos a resgatar"** aparece, mostrando o saldo disponível
3. Informe quantos pontos deseja resgatar — o sistema calcula e exibe o **desconto estimado** em tempo real
4. Confirme o lançamento

> O desconto nunca pode ser maior que o valor do atendimento, e a comissão da profissional é calculada sobre o **valor original** (sem o desconto de pontos) — o resgate não reduz a comissão.

### Ajuste Manual de Pontos

Administradores podem adicionar ou remover pontos manualmente de uma cliente (ex: correção de erro, bônus promocional):

1. No cadastro da cliente, clique em **"Ajustar pontos"**
2. Informe a quantidade (positiva para adicionar, negativa para remover) e o **motivo** (obrigatório)
3. Confirme

> O sistema não permite um ajuste que deixe o saldo da cliente negativo.

---

## Comissões

O cálculo de **Comissões** é automático e é parte central do Neezor. Ele garante transparência sobre quanto cada profissional deve receber e quanto fica para o salão.

### Como Funciona

1. Quando um atendimento é lançado, o sistema busca o serviço e seus percentuais
2. Calcula o valor da profissional: `valor do serviço × % da profissional`
3. Calcula o valor do salão: `valor do serviço - valor da profissional`
4. Registra os dois valores no atendimento

### Exemplo Prático

| Serviço | Valor | % Profissional | Valor Profissional | Valor Salão |
|---------|-------|----------------|--------------------|-------------|
| Escova | R$ 80,00 | 40% | R$ 32,00 | R$ 48,00 |
| Corte | R$ 60,00 | 50% | R$ 30,00 | R$ 30,00 |
| Mechas | R$ 200,00 | 35% | R$ 70,00 | R$ 130,00 |

### Acumulado por Profissional

Acesse **Relatórios** e filtre por profissional para ver:
- Total de atendimentos no período
- Valor total de comissões acumuladas
- Serviços mais realizados

### Revisão Antes do Repasse

O sistema permite revisar as comissões antes de efetuar o pagamento à profissional. Você pode:
- Filtrar por período (dia, semana, mês)
- Conferir atendimento por atendimento
- Ajustar valores específicos se houver acordo diferente

### Reversão de Comissão

Se um atendimento for **cancelado** ou **excluído** antes do fechamento do caixa:
- A comissão é automaticamente removida do acumulado da profissional
- O valor volta para o salão
- O histórico do cancelamento fica registrado

> **Importante**: cancelamentos após o fechamento do caixa não revertem comissões automaticamente. Nesse caso, faça um ajuste manual no próximo repasse.

---

## Relatórios

A área de **Relatórios** oferece visão consolidada dos resultados financeiros do salão.

### Navegação por Abas

A tela de Relatórios está organizada em duas abas principais:

1. **Resumo**: visão geral financeira com KPIs, gráficos e rankings
2. **Despesas**: gestão de despesas operacionais do período

### Como Filtrar por Período

No topo da página, selecione:
- **Data Inicial**: início do período desejado
- **Data Final**: fim do período desejado
- Clique em **Filtrar**

> **Dica**: por padrão, o sistema mostra o mês atual. Você pode analisar qualquer período, como um dia específico, uma semana ou trimestres inteiros.

### Aba Resumo

#### KPIs Principais

| Indicador | O que significa |
|-----------|-----------------|
| **Faturamento** | Soma de todos os atendimentos pagos no período |
| **Comissões** | Total que deve ser repassado às profissionais |
| **Despesas** | Soma das despesas operacionais do período |
| **Lucro** | `Faturamento - Comissões - Despesas`. O indicador principal de saúde financeira |

#### Gráficos e Rankings

- **Serviços mais realizados**: ranking dos serviços por quantidade e faturamento
- **Comissões por profissional**: ranking de profissionais por valor de comissão
- **Gráfico de tendência**: evolução do faturamento ao longo dos últimos 7 dias do período

#### Estatísticas do Negócio

- Total de clientes cadastrados
- Profissionais ativos
- Serviços ativos no catálogo

### Aba Despesas

Aqui você gerencia todas as despesas operacionais que afetam o lucro do salão.

#### Como Cadastrar uma Despesa

1. Acesse **Relatórios** → aba **Despesas**
2. Clique em "Nova Despesa"
3. Preencha:
   - **Data**: quando a despesa ocorreu
   - **Categorias**: selecione uma ou mais categorias. O salão já vem com 12 categorias padrão — veja a lista completa em [Categorias de Despesas](#categorias-de-despesas)
   - **Descrição**: detalhe do que foi pago
   - **Valor**: em reais
4. Salve

> **Dica**: despesas cadastradas aparecem automaticamente no cálculo do lucro na aba Resumo. A quebra por categoria é exibida na seção *Despesas por Categoria* do relatório.

#### Edição e Exclusão

- Despesas podem ser editadas ou excluídas a qualquer momento
- Ao excluir, a despesa fica em "lixeira" (soft delete) e pode ser recuperada se necessário

### Resumo por Forma de Pagamento

O relatório mostra a distribuição das receitas:
- Quanto entrou em dinheiro (relevante para o caixa físico)
- Quanto entrou em cartão (relevante para conciliação bancária)
- Quanto entrou em PIX (relevante para conciliação bancária)

### Exportação

Os relatórios podem ser visualizados em tela ou exportados para planilha (quando disponível na versão).

---

## Dúvidas Frequentes — FAQ

### Cadastro e Acesso

**P: Esqueci minha senha. O que fazer?**  
R: Na tela de login, clique em "Esqueci minha senha" e informe seu e-mail. Você receberá um link para redefinição.

**P: Posso ter mais de um usuário no mesmo salão?**  
R: Sim. Cada salão (organização) pode ter vários usuários com diferentes papéis: proprietária, recepcionista e profissional.

**P: Como troco de salão/organização?**  
R: No menu superior direito, clique no nome da organização atual e selecione outra (se você pertencer a mais de uma).

### Agenda

**P: Posso agendar para um horário já ocupado?**  
R: Sim, o sistema permite encaixes. O atendimento será exibido com um alerta visual indicando sobreposição.

**P: O que acontece se eu cancelar um agendamento?**  
R: O status muda para "Cancelado". Se o caixa ainda não foi fechado, a comissão é revertida automaticamente.

**P: Posso alterar a profissional de um agendamento?**  
R: Sim, edite o agendamento e selecione outra profissional. O sistema recalcula a comissão automaticamente.

### Caixa

**P: O que acontece se eu tentar lançar um pagamento sem caixa aberto?**  
R: O sistema exibe um alerta e não associa o recebimento ao caixa. Recomenda-se abrir o caixa antes de começar os atendimentos.

**P: Posso reabrir um caixa já fechado?**  
R: Não. O fechamento de caixa é irreversível para garantir a integridade financeira. Se houver erro, registre a correção no caixa do dia seguinte.

**P: O que é sangria?**  
R: É a retirada de dinheiro do caixa durante o dia, geralmente por segurança ou para fazer depósito. Registre como transação do tipo "Sangria".

### Comissões

**P: Alterei o percentual de um serviço. Os atendimentos antigos mudam?**  
R: Não. Atendimentos já realizados mantêm o percentual e o valor original. Apenas atendimentos futuros usarão o novo percentual.

**P: Uma profissional fez um atendimento com valor promocional. Como lançar?**  
R: No lançamento, altere o valor do atendimento para o valor promocional. O sistema recalcula a comissão proporcionalmente.

**P: O que acontece se o cliente não pagar?**  
R: Marque o atendimento como "Pendente". A comissão é calculada, mas o repasse à profissional deve ser avaliado pela gestão.

### Relatórios

**P: O lucro do mês considera atendimentos pendentes?**  
R: Não. O cálculo de lucro considera apenas atendimentos com status "Pago".

**P: Posso ver o relatório de uma profissional específica?**  
R: Sim. Use o filtro "Profissional" nos relatórios para ver apenas os atendimentos e comissões dela.

**P: Como cadastro uma despesa?**  
R: Na tela de **Relatórios**, clique em "Nova Despesa" e preencha a data, categoria, descrição e valor.

### Performance e Dicas

**P: A agenda está demorando para carregar. O que fazer?**  
R: Use a visualização diária quando possível. A visualização mensal carrega mais dados e pode demorar alguns segundos a mais.

**P: Como evitar erros no fechamento de caixa?**  
R: Registre todas as saídas e sangrias imediatamente. Não deixe para registrar no final do dia.

**P: Posso usar o Neezor no celular?**
R: Sim, o sistema é responsivo e funciona em desktop, tablet e smartphone. O foco operacional é em desktop/tablet no balcão, mas todas as funcionalidades estão disponíveis no celular.

### Transações de Caixa

**P: Qual a diferença entre Entrada, Saída, Sangria e Suprimento?**
R:
- **Entrada**: receita extra que não vem de atendimentos (ex: venda de produto)
- **Saída**: pagamento de despesa pontual em dinheiro (ex: compra de material)
- **Sangria**: retirada de dinheiro do caixa para segurança ou depósito
- **Suprimento**: adição de dinheiro ao caixa (ex: troco extra)

**P: Por que não consigo registrar uma transação?**
R: Verifique se o caixa está aberto. Transações só podem ser registradas com caixa aberto.

**P: As transações aparecem nos relatórios?**
R: Sim. Entradas e suprimentos aumentam o faturamento; saídas e sangrias diminuem o saldo esperado do caixa.

### Relatórios e Despesas

**P: Como vejo o lucro de um período específico?**
R: Em **Relatórios**, selecione as datas de início e fim desejadas e clique em "Filtrar". O card "Lucro" mostra o resultado exato para aquele período.

**P: O que acontece quando eu cadastro uma despesa?**
R: A despesa é salva e automaticamente subtraída do lucro na aba Resumo. Ela também aparece na lista da aba Despesas.

**P: Posso editar uma despesa depois de cadastrada?**
R: Sim. Na aba Despesas, clique no ícone de edição ao lado da despesa. O lucro é recalculado automaticamente.

### Categorias

**P: O que acontece se eu excluir uma categoria que ainda tem serviços/despesas vinculados?**
R: O sistema bloqueia a exclusão e mostra quantos itens estão vinculados. Reatribua esses itens para outra categoria antes de excluir.

**P: Posso recriar uma categoria de serviço/despesa com o mesmo nome depois de excluída?**
R: Sim. A exclusão é lógica (soft delete), o que libera o nome imediatamente para reuso.

**P: As categorias vêm prontas no cadastro?**
R: Apenas as **Categorias de Despesas** vêm com 12 opções pré-definidas (Água, Luz, Aluguel, etc.). As **Categorias de Serviços** você cria conforme o que faz sentido para o seu salão.

**P: Um serviço pode estar em mais de uma categoria?**
R: Sim. Use o campo de seleção múltipla no cadastro/edição do serviço para vincular quantas categorias quiser.

### Pacotes de Serviços

**P: Posso vender um pacote sem caixa aberto?**
R: Não. A venda do pacote registra uma transação de caixa, então o caixa precisa estar aberto.

**P: O que acontece com as sessões se a cliente cancelar a compra?**
R: Ao cancelar a venda do pacote (enquanto o caixa estiver aberto), todas as sessões voltam a "0 utilizadas" e a transação de caixa é revertida.

**P: Como contabilizo o uso de uma sessão de pacote?**
R: Ao abrir o atendimento (agendamento ou lançamento) da cliente, clique em "Usar Pacote" e selecione a compra. O sistema debita a sessão automaticamente.

**P: As sessões usadas aparecem no relatório?**
R: Sim. No cadastro da cliente, a aba "Pacotes" mostra o histórico de cada sessão utilizada (data e atendimento).

**P: Posso alterar o preço de um modelo de pacote depois de vendido?**
R: Você pode alterar o modelo, mas **compras já feitas mantêm o preço contratado**. Apenas vendas futuras usarão o novo preço.

### Privacidade e LGPD

**P: Quais dados pessoais o Neezor armazena?**
R: Nome, e-mail, telefone, documento (quando informado) e registros de consentimento. Esses dados ficam vinculados à sua conta e ao seu salão (organização). Veja mais em [Privacidade e LGPD](#privacidade-e-lgpd).

**P: Como atualizo meus dados pessoais?**
R: No menu superior, acesse **Configurações** → **Meus Dados**. Você pode editar nome, e-mail, telefone e documento. A alteração é registrada e fica disponível para auditoria.

**P: Posso exportar uma cópia dos meus dados?**
R: Sim. Em **Meus Dados**, clique em "Exportar". Você pode baixar um arquivo **JSON** (completo, legível por humanos) ou **CSV** (pronto para abrir em planilha). O arquivo inclui seus dados pessoais e sua associação ao salão.

**P: O que acontece se os Termos ou a Política de Privacidade forem atualizados?**
R: Você verá a tela **"Consentimento necessário"** no próximo acesso, com a nova versão destacada. Basta revisar e clicar em "Aceitar" para registrar o novo consentimento. Sem esse aceite, as áreas operacionais ficam bloqueadas.

**P: Posso revogar o consentimento?**
R: O sistema registra consentimentos de aceite dos Termos de Uso e da Política de Privacidade. Para revogação ou exercício de outros direitos previstos na LGPD (acesso, correção, portabilidade, eliminação), entre em contato pelo **suporte@neezor.com.br** — a equipe orientará sobre o procedimento aplicável.

### Notificações

**P: O que aparece nas notificações?**
R: Avisos sobre eventos relevantes da sua operação, como agendamentos e lançamentos que precisam de atenção. Clique no sino no topo da tela para ver a lista.

**P: Como sei se tenho notificações novas?**
R: Um indicador vermelho aparece sobre o ícone de sino quando há notificações não lidas.

### Empresa

**P: Qual a diferença entre "Meus Dados" e "Empresa"?**
R: **Meus Dados** guarda suas informações pessoais como usuário (nome, e-mail, telefone, documento). **Empresa** guarda os dados do salão em si (CNPJ, endereço, telefone comercial e logo), usados em recibos e comunicações.

**P: Quem pode editar os dados da empresa?**
R: Apenas usuários com perfil **administrador**. Outros perfis podem visualizar a tela, mas os campos ficam bloqueados.

**P: Qual o tamanho máximo da logo?**
R: 2MB, nos formatos JPG, PNG ou WEBP.

### Equipe e Horário de Funcionamento

**P: Como convido outra pessoa para acessar o salão?**
R: Na tela **Empresa**, seção **Equipe**, informe o e-mail e o papel (Admin ou Atendente) e clique em "Convidar". A pessoa recebe um link de convite por e-mail.

**P: Qual a diferença entre os papéis Admin e Atendente?**
R: Administradores têm acesso completo, incluindo edição de dados da empresa, horário de funcionamento, equipe e assinatura. Atendentes operam a agenda, o caixa e os lançamentos, mas não alteram configurações administrativas.

**P: Para que serve o Horário de Funcionamento?**
R: Ele define os dias e horários em que o salão atende, usado para calcular os horários oferecidos no agendamento online e para sinalizar agendamentos fora do expediente na agenda.

### Agendamento Online

**P: Onde encontro o link de agendamento online do meu salão?**
R: Na tela **Empresa**, seção **Link de Agendamento Online**, com um botão para copiar. O link segue o formato `neezor.com/agendar/nome-do-seu-salao`, baseado no identificador do seu salão.

**P: A cliente precisa ter cadastro para agendar online?**
R: Não. Se o telefone informado já pertencer a uma cliente cadastrada, o agendamento é vinculado a ela; caso contrário, um novo cadastro é criado automaticamente.

**P: Quais horários aparecem disponíveis para a cliente escolher?**
R: Apenas os horários dentro do horário de funcionamento do salão, sem conflito com outros agendamentos e sem bloqueios de disponibilidade da profissional escolhida.

### Assinatura e Plano

**P: Onde vejo o plano contratado e os limites do meu salão?**
R: Em **Assinatura** (menu Conta), você vê o status da assinatura, o uso atual (clientes, profissionais, usuários, serviços) comparado aos limites do plano, e o histórico de cobranças.

**P: Posso trocar de plano a qualquer momento?**
R: Sim. Em **Assinatura**, clique em "Trocar de plano". A mudança pode valer imediatamente ou a partir do próximo ciclo, dependendo se é upgrade ou downgrade.

**P: O que acontece se eu cancelar a assinatura?**
R: A assinatura continua ativa até o fim do período já pago. A tela **Assinatura** mostra a data limite e permite reverter o cancelamento antes que ele ocorra.

### Programa de Fidelidade

**P: Preciso configurar algo para as clientes começarem a ganhar pontos?**
R: Sim. Um administrador precisa ativar o programa e definir quantos pontos valem R$1 em **Configurações**. Enquanto estiver desativado, nenhum ponto é gerado.

**P: Os pontos expiram?**
R: Não, o saldo de pontos não tem prazo de validade.

**P: O resgate de pontos afeta a comissão da profissional?**
R: Não. A comissão é sempre calculada sobre o valor original do atendimento, antes do desconto de pontos.

**P: Uma cliente pode ficar com saldo negativo de pontos?**
R: Não. Tanto o resgate no lançamento quanto o ajuste manual são bloqueados se resultarem em saldo negativo.

### Segurança

**P: Quem pode fechar o caixa?**
R: Apenas usuários com perfil de **proprietária** ou **gerente** podem fechar o caixa. Recepcionistas e profissionais não têm essa permissão.

**P: Quem pode alterar percentuais de comissão?**
R: Apenas a **proprietária** pode alterar percentuais de serviços já criados.

**P: Meus dados estão seguros?**
R: Sim. O Neezor usa autenticação via Laravel Jetstream, validação de acesso por organização, proteção de rotas, criptografia de dados sensíveis e registros de auditoria para tentativas de acesso indevido.

**P: O sistema registra tentativas de acesso negado?**
R: Sim. O Neezor mantém um log de auditoria de segurança. Toda vez que o sistema nega acesso a um recurso (ex: usuário de outro salão tentando ver uma categoria), o evento é registrado para investigação.

---

## Precisa de mais ajuda?

Se não encontrou a resposta para sua dúvida aqui, entre em contato com o suporte técnico pelo e-mail **suporte@neezor.com.br** ou fale com a responsável pela gestão do sistema no seu salão.
