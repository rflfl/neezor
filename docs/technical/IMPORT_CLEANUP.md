# Limpeza e monitoramento das importações

A purga remove conteúdo privado, não os clientes/serviços importados nem o resumo
idempotente de uma carga confirmada. O upload original define os prazos: a prévia
expira em 24h; arquivo e linhas ficam elegíveis para limpeza em 47h; retenção
máxima de 48h. Refresh não reinicia nenhum prazo.

## Execução

Aplicar as migrations pelo processo normal de deploy antes de habilitar os comandos.
A tabela global `import_cleanup_status` guarda somente timestamps e contadores
operacionais. Ela não contém conteúdo de importação nem credenciais.

```bash
php artisan imports:purge
php artisan imports:check-cleanup
```

`imports:purge` está registrado no scheduler a cada minuto, com mutex de 5 minutos.
O cron/serviço que executa `php artisan schedule:run` deve estar operacional. O
comando não cria cron, serviço nem integração externa no ambiente.

A limpeza percorre todos os salões, incluindo organizações excluídas logicamente.
Bloqueia apenas o registro da carga. Só marca `purged_at` depois de verificar a
remoção do arquivo e das linhas. Se o arquivo saiu e o banco falhou, a próxima
execução aceita o arquivo já ausente e retenta a remoção das linhas. Os estados
não confirmados terminam em `expired`; `confirmed` e seu resumo permanecem.
Nome da folha, caminhos e hashes também são apagados da carga.

Novos uploads e diretórios privados do leitor XLSX incluem o timestamp original
no nome aleatório. O parser recebe esse timestamp também no refresh. Assim,
uma queda entre armazenamento e publicação no banco, ou uma remoção parcial do
workspace, não estende a retenção mesmo que o `mtime` mude. Uploads publicados
anteriores continuam usando `uploaded_at` do banco. Para órfãos antigos sem
carimbo, só há o timestamp do filesystem; não é possível reconstruir uma data
de recebimento que nunca foi registrada. Conferir esse inventário no rollout,
sem considerar seu `mtime` uma prova retrospectiva do prazo original.

## Monitoramento independente obrigatório no rollout

Invocar `php artisan imports:check-cleanup` a cada minuto por um monitor
**fora do scheduler Laravel**. Um evento agendado dentro do próprio scheduler
não detectaria sua parada. O monitor deve observar o exit code e encaminhar os
logs abaixo ao canal operacional configurado; para detectar indisponibilidade
do host/cron, o mecanismo de supervisão precisa continuar operando fora deles.
Não há serviço de alertas externo provisionado por este código.

- Heartbeat ausente: sem execução concluída, ou último `completed_at` há pelo
  menos 2 minutos. A checagem não atualiza o heartbeat.
- Falha de remoção ou inventário: `import.cleanup_failed`, nível error, desde a
  primeira ocorrência. A execução retorna exit code 1 e permanece elegível para retry.
- Backlog: quantidade elegível e idade, em segundos, do item mais antigo;
  inclui arquivos órfãos e workspaces XLSX.
- Item com 47h30 ou mais: `import.cleanup_overdue`, nível critical. A checagem
  também retorna falha quando observa essa condição.
- Item com 48h ou mais: `deadline_missed=true`. A execução registra a violação
  mesmo que consiga remover tudo, inclusive se o prazo foi cruzado durante a
  própria remoção. `last_deadline_missed_at` fica persistido após recuperação.

Os eventos `import.purged`, `import.cleanup_heartbeat` e `import.cleanup_health`
contêm somente IDs, tipo/estado, contagens, códigos e timestamps operacionais.
Não encaminhar arquivos, valores de linhas, nomes, telefones, e-mails, caminhos
ou mensagens de exceção para o monitor.

## Recuperação

1. Restaurar o acesso ao banco/disco e a execução do scheduler. Verificar espaço
   e permissões do armazenamento privado. Não alterar timestamps para esconder atraso.
2. Executar `imports:purge`; falhas parciais são retentadas e resumos confirmados
   continuam recuperáveis. Não limpar o heartbeat manualmente para obter status verde.
3. Executar `imports:check-cleanup` e confirmar backlog vazio e heartbeat recente.
   Uma execução tardia pode retornar 1 mesmo depois de limpar tudo: isso registra
   o prazo violado, não pede para recriar arquivos removidos. A próxima execução
   limpa pode voltar a status saudável; o evento e o timestamp da violação permanecem.
4. Registrar e investigar qualquer violação de 48h. Scheduler/armazenamento
   indisponíveis podem violar a retenção; o início em 47h é margem para retries,
   não garantia de sucesso em caso de indisponibilidade.
