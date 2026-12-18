# Revisão independente T23

Base: `73ed596b`, diff local da purga. Escopo ACT-18/19 e T23; não aprova a feature inteira.

## Mapeamento de cobertura

Arquivo principal: `tests/Feature/Activation/PurgeImportsTest.php`.

| Critério/outcome | Evidência |
|---|---|
| Antes de47h retido; exatamente47h purgado, todos estados | :64 `assertSame(0,...purged)`; :65–67 marcador null/arquivo e linha presentes; :72 `assertSame(1,...purged)`; :74–76 arquivo ausente/linhas0/marcador agora |
| Conteúdo transitório removido; resumo preservado | :77–85 path/sheet null, hashes vazios, summary exato e estado terminal; :88 `assertSame($summary, app(ConfirmImportAction::class)->execute(...))` |
| Falha storage inclusive retorno mentiroso | :108 `assertFailed()`; :109 `assertNull(...purged_at)`; :110 rows1; :111 arquivo existe; :112 failures1; :113–114 logs sanitizados; :118 `assertSame(1,...purged)` e :119 marcador presente |
| Falha DB depois de remover arquivo, retry | :134 `assertSame(1,...failures)`; :135 `assertMissing(...)`; :136 rows1; :137 marcador null; :138 backlog1; :139 retry purged1; :140 rows0; :141 marcador presente |
| Órfãos upload/reader e relógio original | :147 `assertStringStartsWith(...uploaded_at->timestamp...)`; :159 `assertSame(3,...purged)`; :160 órfão ausente; :161 recente existe; :162 reader ausente; :163 retry purged0 |
| Cross tenant e organização soft-deleted | :175 `assertSame(2,...purged)`; :176–177 rows0; :178 marcador presente; :179 tenant atual preservado |
| Monitor externo, heartbeat ausente | :184–193 exit nãozero antes heartbeat, sucesso após purga, falha2min e heartbeat não reescrito |
| Escalada47h30 e violação48h/limpeza tardia | :207/209 false antes, :212 true e idade exata:213; :216 deadline true; :222–225 backlog0 mas violação persistida/logcritical |
| Inventário indisponível | :240–245 erro sanitizado, heartbeat anterior intocado, failures1 e healthcritical |
| Scheduler | :310 `assertCount(1,$events)`; :312 `assertSame('* * * * *',$event->expression)`; :313 `assertTrue($event->withoutOverlapping)`; :314 TTL5 |

Mapeamento reverso: :64–88 e :108–141 = retenção/retry/resumo T23; :147–179 = órfãos e isolamento; :184–245 = observabilidade/prazos ACT18/19; :310–314 = scheduler T23. Nenhum teste especulativo identificado.

## Sensor

Bootstrap alternativo em `/tmp/neezor-t23-sensor`, cópia da classe ImportCleanupInventory substitui cutoff47h por48h. Árvore real intocada. PHPUnit filtro test_47h_boundary: cinco falhas na linha72, 25 assertions. Mutante morto; testes distinguem elegibilidade47h do deadline48h.

## Lacunas iniciais

1. Violação que surge DURANTE a execução pode ser mascarada: inicial47h59min, remoção lenta termina após48h, backlog final vazio. Comparar também o relógio final com timestamps dos itens originais e testar avanço no delete.
2. Órfão reader tem happy path, mas falta falha parcial com retry sem estender prazo. Acrescentar cenário de deleteDirectory incompleto e mtime alterado.

Veredito inicial: FAIL até corrigir/comprovar lacunas acima. Gates Full/P serão anexados pelo executor; não presumidos pelo Verifier.

## Reavaliação após correções

PASS de inspeção/sensor no escopo T23. A idade é agora medida ao término de cada item, preservando violação surgida durante IO sem imputar atraso a item já removido cedo. Novo teste :295–297 exige backlog0, deadline_missed true e timestamp persistido; :303–304 exige saúde recuperada sem apagar histórico. Falha parcial de reader comprovada em :269–277: failures1/backlog1, arquivo remanescente, retry remove após mtime alterado sem renovar recibo.

Sensor adicional: cópia de PurgeImportsAction em /tmp/neezor-t23-sensor remove atualização de observedAge após cada item. PHPUnit test_deadline_crossed_during_deletion: falha na linha296, três assertions; mutante morto. Árvore real intocada. O sensor47h→48h anterior também permanece aplicável.

Q ampliado conferido em /tmp/neezor-t23-quick-final.log: 42 passed / 340 assertions, sem falhas. Novas assertions mapeiam estritamente a retry órfão e atraso nunca mascarado (ACT18/T23), fechando os dois gaps iniciais. F e P permanecem evidência separada do executor antes do Done.

## Gates finais do executor

Log `/tmp/neezor-t23-full.log` conferido: 1.828 passed / 7.561 assertions, 7 skips preexistentes, duração98.54s. Executor informou exit0 e Pint exit0. Estes gates são evidência do executor, separada da inspeção independente/sensores. Q42/340 conferido; nenhuma lacuna restante identificada.
