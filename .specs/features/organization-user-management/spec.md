# Convite e Gestão de Usuários da Organização — Spec

> Primeiro item da sequência priorizada na análise de PO desta sessão: convite/gestão de usuários
> → disponibilidade do profissional → agendamento público (o item "religar o scheduler de
> lembretes" saiu da lista — já estava implementado, ver nota abaixo).
>
> Hoje `App\Http\Controllers\Api\OrganizationUserController` só tem `index()` (somente leitura).
> A modelagem multi-tenant (`organization_user` pivot com `role`) já suporta múltiplos usuários por
> organização, mas não existe nenhuma superfície de API/UI para convidar, alterar role ou remover
> um usuário — hoje não há caminho, dentro do produto, para o dono de um salão montar a equipe dele.

- **Branch**: `feature/organization-user-management` (de `develop`)

## Nota de correção (2026-08-01)

Durante a pesquisa desta spec descobri que minha alegação anterior nesta conversa — "o comando de
lembrete de agendamento existe mas nunca é executado" — estava **errada**. `routes/console.php` já
tem `Schedule::command('app:send-appointment-reminders')->dailyAt('08:00')` (Laravel 11+ move
scheduling para lá, não para `app/Console/Kernel.php`, que foi o que eu chequei antes). O sistema de
e-mail transacional também está mais avançado do que o "Known Gap" do `CLAUDE.md` sugere:
`AppointmentConfirmation` já dispara via listener de evento, `MonthlyReport` já é agendado, e existe
precedente de link assinado por e-mail em `ImpersonationMagicLink`. Isso remove um bloqueio técnico
que eu esperava ter que resolver aqui: **convite por e-mail é viável reaproveitando infraestrutura
já validada em produção**, não uma feature nova de zero.

## Decisões do usuário (capturadas na conversa de Specify, 2026-08-01)

1. **Entrega do convite: e-mail transacional com link** — reaproveita o padrão de Mail +
   fila já usado no projeto. Sem fallback de "link copiável" nesta primeira versão.
2. **Somente admin convida, altera role e remove** — attendant continua só com leitura
   (`GET /api/organization/users`, comportamento atual inalterado).
3. **E-mail já cadastrado (em outra organização ou sem nenhuma) → vincula a conta existente** —
   usuário pode pertencer a mais de uma organização (o data model já suporta via pivot; só faltava
   superfície de API). Ver decisão de escopo sobre troca de organização abaixo.
4. **Remoção permitida mesmo com vínculos históricos** (`created_by`, `Professional.user_id`) —
   remover de `organization_user` só revoga acesso, não apaga nem desvincula histórico (mesmo
   princípio já documentado no `CLAUDE.md`: `created_by`/`opened_by`/`closed_by` são autoria, não
   tenant scoping). Bloqueado apenas se for o **último admin** da organização.

## Decisão de escopo adicional (achado durante pesquisa de código)

`UserCurrentOrganizationFinder` (`app/Multitenancy/UserCurrentOrganizationFinder.php`) resolve
`current_organization_id` checando **só o status da organização**, não se o usuário ainda pertence
a ela:

```php
if ($user->current_organization_id) {
    $org = Organization::where('id', $user->current_organization_id)
        ->whereIn('status', ['active', 'trial'])
        ->first();
}
```

Isso é uma lacuna latente hoje inofensiva (não existe nenhum jeito de remover um usuário de uma
organização no produto), mas esta feature é a **primeira** a tornar isso alcançável. Se um usuário
for removido de uma organização que ainda é seu `current_organization_id`, sem correção ele
continuaria sendo autenticado nesse tenant (a `BelongsToOrganization` global scope e as Policies
ainda bloqueiam leitura/escrita de dados, mas o `TenantMiddleware` resolveria um tenant ao qual ele
não pertence mais, em vez de cair no fallback). **G5** abaixo fecha isso explicitamente: remover um
usuário limpa `current_organization_id` se apontava para a organização removida.

Também não existia, até a conversa de Specify, nenhum seletor de organização no produto (usuário
multi-org não tinha como trocar de contexto ativo). **Decisão revista**: como esta feature é a
primeira a tornar "pertencer a mais de uma organização" alcançável de verdade, entrar em produção
sem nenhuma forma de trocar de volta seria um beco sem saída para o cenário exato que a feature
habilita (ex.: profissional convidado para um segundo salão). Entra como história P2 nesta mesma
spec (ver ORGU-06), dimensionada de forma enxuta — um item de menu no header (`AppLayout.vue`,
visível só quando o usuário pertence a mais de uma organização) + um endpoint de troca. Aceitar um
convite continua definindo `current_organization_id` para a organização recém-aceita (o usuário
começa operando nela); voltar para a anterior agora é possível via ORGU-06, não fica mais como gap.

## Problem Statement

Não há, hoje, nenhuma forma de o admin de um salão adicionar um atendente à sua equipe dentro do
produto — apesar do modelo de dados já suportar múltiplos usuários por organização com roles. Isso
bloqueia o caso de uso mais básico de um SaaS B2B multiusuário: montar a equipe.

## Goals

- [ ] **G1** — Admin pode convidar um novo usuário por e-mail, definindo o `role`
      (`admin`/`attendant`) no momento do convite
- [ ] **G2** — Convite é entregue por e-mail transacional com link assinado, expira em 7 dias, e
      pode ser reenviado (invalida o token anterior) ou cancelado enquanto pendente
- [ ] **G3** — Aceitar o convite funciona nos três cenários: (a) e-mail nunca teve conta → cria
      conta no fluxo de aceite; (b) e-mail já tem conta e está logado com aquele e-mail → vincula
      direto; (c) e-mail já tem conta mas não está logado → pede login antes de vincular
- [ ] **G4** — Admin pode alterar o `role` de um membro existente e remover um membro da
      organização, exceto se for o único admin restante
- [ ] **G5** — Remover um usuário que tinha aquela organização como `current_organization_id`
      limpa esse campo (fallback para outra organização do usuário, ou `null` se não houver
      nenhuma) — fecha a lacuna do `UserCurrentOrganizationFinder` descrita acima
- [ ] **G6** — UI: nova seção "Equipe" na página `/empresa` (`Organization.vue`), seguindo o padrão
      de seções empilhadas que a própria página já usa (Logo, Dados Gerais, Endereço) — sem criar
      uma rota nova (correção feita na fase de Design: `Organization.vue` não é uma página em abas
      como `Reports.vue`, então o padrão certo a reaproveitar é o dela mesma)
- [ ] **G7** — Usuário que pertence a mais de uma organização pode trocar a organização ativa via
      um seletor no header (`AppLayout.vue`), fechando o beco-sem-saída que G3/G5 introduzem

## Out of Scope

| Item | Motivo |
| --- | --- |
| Fallback de link copiável sem e-mail | Decisão do usuário: só e-mail transacional nesta versão |
| Convite por qualquer membro (não-admin) | Decisão do usuário: só admin |
| Roles além de `admin`/`attendant` | Não solicitado; o enum atual (`User::isAdmin()`/pivot `role`) já é o universo de valores válidos |
| Bloquear remoção por causa de `Professional` ativo vinculado | Decisão do usuário: remoção é permitida, histórico fica intacto |
| Reenvio automático de convite expirado sem ação do admin | Fora de escopo — reenvio é sempre uma ação explícita do admin (G2) |
| Notificação in-app (`notifications` table) quando o convite é aceito | Não solicitado; pode virar backlog |

---

## User Stories

### P1: Admin convida um novo usuário por e-mail ⭐ MVP

**User Story**: Como admin de uma organização, quero convidar alguém pelo e-mail definindo o role,
para montar minha equipe sem depender de suporte técnico.

**Why P1**: É o requisito central — sem isso a feature não existe.

**Acceptance Criteria**:

1. WHEN um admin envia `POST /api/organization/invitations` com `email` e `role`
   (`admin`/`attendant`) THEN o sistema SHALL criar um registro pendente, gerar um token assinado
   (expira em 7 dias) e enfileirar um e-mail com o link de aceite
2. WHEN o `email` já tem um convite pendente (não aceito, não expirado) para a mesma organização
   THEN o sistema SHALL invalidar o convite anterior e criar um novo (reenvio implícito), não
   duplicar registros pendentes
3. WHEN o `email` já pertence a um usuário que já é membro **desta** organização THEN o sistema
   SHALL rejeitar com erro de validação (já é membro, nada para convidar)
4. WHEN um usuário sem `role = admin` tenta convidar THEN o sistema SHALL retornar 403
5. WHEN `role` não é `admin` nem `attendant`, ou `email` é inválido THEN o sistema SHALL retornar
   422

**Independent Test**: Como admin, `POST /api/organization/invitations` com um e-mail novo deve
retornar 201 e enfileirar um `OrganizationInvitationMail`; repetir a chamada com o mesmo e-mail deve
manter só 1 convite pendente no banco (o token antigo deixa de ser válido).

---

### P1: Convidado aceita o convite ⭐ MVP

**User Story**: Como pessoa convidada, quero abrir o link do e-mail e entrar na organização — seja
criando minha conta na hora, seja usando a conta que já tenho — sem passos desnecessários.

**Why P1**: Sem aceite funcional, o convite enviado em P1 anterior não tem uso prático.

**Acceptance Criteria**:

1. WHEN alguém abre `GET /convite/{token}` com token válido (não expirado, não aceito) THEN o
   sistema SHALL mostrar o nome da organização e o e-mail convidado, com o formulário adequado ao
   estado da conta (novo cadastro vs. login)
2. WHEN o token é inválido, expirado ou já aceito THEN o sistema SHALL mostrar mensagem de erro
   clara, sem vazar detalhes de quem convidou ou de outros convites
3. WHEN o e-mail convidado **nunca teve conta** e o visitante submete nome+senha THEN o sistema
   SHALL criar o `User`, vinculá-lo à organização com o `role` do convite, autenticar a sessão,
   marcar o convite como aceito, e definir `current_organization_id` para a organização recém-
   aceita
4. WHEN o e-mail convidado **já tem conta** e o usuário **já está autenticado com aquele e-mail**
   THEN o sistema SHALL vincular direto (sem pedir senha de novo), marcar aceito, e definir
   `current_organization_id` para a organização recém-aceita
5. WHEN o e-mail convidado **já tem conta** mas o visitante não está autenticado (ou está
   autenticado com e-mail diferente) THEN o sistema SHALL pedir login (com o e-mail do convite
   pré-preenchido) antes de vincular — nunca vincula a uma sessão de e-mail diferente do convite
6. WHEN o convite é aceito por qualquer um dos caminhos acima THEN o sistema SHALL marcar
   `accepted_at`, e o token deixa de servir para qualquer uso subsequente

**Independent Test**: Criar um convite para um e-mail sem conta; acessar `GET /convite/{token}`,
completar nome+senha, confirmar 201/redirect e que o novo usuário aparece em
`GET /api/organization/users` com o role correto. Repetir para um e-mail com conta já existente,
logado e deslogado, confirmando os três comportamentos distintos.

---

### P1: Admin altera role e remove um membro ⭐ MVP

**User Story**: Como admin, quero promover/rebaixar um membro ou removê-lo da organização quando
ele sai da equipe, mantendo o histórico de tudo que ele já lançou intacto.

**Why P1**: Sem isso, um convite aceito por engano ou uma mudança de função fica permanente — não
dá pra corrigir.

**Acceptance Criteria**:

1. WHEN um admin envia `PUT /api/organization/users/{user}` com `role` válido THEN o sistema SHALL
   atualizar o `role` no pivot `organization_user` da organização atual
2. WHEN um admin envia `DELETE /api/organization/users/{user}` THEN o sistema SHALL remover a linha
   do pivot `organization_user` para a organização atual, sem apagar o `User` nem qualquer registro
   que ele criou (`created_by`, `Professional.user_id`, etc. permanecem)
3. WHEN a alteração de role ou a remoção deixaria a organização **sem nenhum admin** THEN o sistema
   SHALL rejeitar com 422 e mensagem clara
4. WHEN o usuário removido tinha `current_organization_id` apontando para a organização da qual foi
   removido THEN o sistema SHALL trocar para outra organização à qual ele ainda pertence, ou `null`
   se não pertencer a nenhuma outra
5. WHEN um usuário sem `role = admin` tenta alterar role ou remover THEN o sistema SHALL retornar
   403
6. WHEN o `{user}` alvo não pertence à organização atual THEN o sistema SHALL retornar 404 (mesmo
   padrão de resolução de rota tenant-scoped já usado no resto do app)

**Independent Test**: Numa organização com 1 admin + 1 attendant, tentar remover o admin deve
retornar 422; promover o attendant a admin e então remover o admin original deve funcionar; após a
remoção, autenticar como o usuário removido e confirmar que `current_organization_id` não aponta
mais para a organização da qual saiu.

---

### P2: Admin cancela um convite pendente

**User Story**: Como admin, quero cancelar um convite enviado por engano antes que seja aceito.

**Why P2**: Importante para higiene, mas não bloqueia o fluxo principal.

**Acceptance Criteria**:

1. WHEN um admin envia `DELETE /api/organization/invitations/{invitation}` para um convite ainda
   pendente THEN o sistema SHALL invalidar o token, e o link do e-mail já enviado deixa de
   funcionar
2. WHEN o convite já foi aceito THEN o sistema SHALL retornar 422 (nada para cancelar)

**Independent Test**: Cancelar um convite pendente e então tentar `GET /convite/{token}` com o
token cancelado deve mostrar o mesmo erro de "inválido" da AC2 da história de aceite.

---

### P3: Lista de convites pendentes na tela de gestão de usuários

**User Story**: Como admin, quero ver quem já foi convidado e ainda não aceitou, para saber se
preciso cobrar ou reenviar.

**Why P3**: Nice-to-have de visibilidade — a feature funciona sem isso (convite existe, só não é
visível numa lista).

**Acceptance Criteria**:

1. WHEN um admin acessa a seção "Equipe" em `/empresa` THEN o sistema SHALL mostrar, junto da lista
   de membros, uma lista separada de convites pendentes (e-mail, role, data de envio)

---

### P2: Usuário troca a organização ativa

**User Story**: Como usuário que pertence a mais de uma organização (ex.: profissional que atende
em dois salões que usam o Neezor), quero trocar qual organização está ativa na minha sessão, para
poder trabalhar em qualquer uma das duas sem precisar de duas contas.

**Why P2**: Consequência direta de ORGU-02/ORGU-03 tornarem multi-organização alcançável — sem
isso, aceitar um segundo convite (ou ser readicionado depois de removido) é um beco sem saída.

**Acceptance Criteria**:

1. WHEN o usuário autenticado pertence a mais de uma organização THEN o `AppLayout.vue` SHALL
   exibir um seletor no header com o nome da organização ativa e as demais organizações do usuário
2. WHEN o usuário pertence a só uma organização THEN o seletor SHALL NÃO aparecer (sem ruído visual
   para o caso comum de hoje)
3. WHEN o usuário escolhe outra organização no seletor THEN o sistema SHALL validar que ele
   pertence a ela (`$user->belongsToOrganization($id)`), atualizar `current_organization_id`, e
   recarregar o contexto da aplicação (nova requisição Inertia, já que `TenantManager` resolve o
   tenant por request)
4. WHEN o usuário tenta trocar para uma organização à qual não pertence (ex.: id manipulado
   diretamente na requisição) THEN o sistema SHALL retornar 403, sem alterar
   `current_organization_id`

**Independent Test**: Usuário com contas em duas organizações troca via seletor e confirma que os
dados exibidos (dashboard, clientes, etc.) passam a ser os da nova organização; tentar trocar para
uma organização de outro tenant via `POST` direto com id manipulado retorna 403.

---

## Edge Cases

- Convite para o próprio e-mail do admin que está convidando → permitido tecnicamente (sem
  necessidade de bloquear; se `email` já é membro, cai na AC3 da primeira história e é rejeitado
  por já ser membro)
- Token de convite usado em request malformado (sem `name`/`password` no cenário de conta nova) →
  422 nos campos faltantes, mesmo padrão de Form Request do resto do app
- Aceite concorrente do mesmo token em duas abas → o segundo aceite SHALL falhar (token já
  consumido), sem duplicar vínculo `organization_user`
- Organização suspensa/trial expirado no momento do convite → convite ainda pode ser criado
  (decisão de billing é ortogonal); o aceite segue as mesmas regras de acesso que qualquer login
  hoje segue (não é escopo desta feature mudar isso)

---

## Requirement Traceability

| Requirement ID | Story | Fase | Status |
| --- | --- | --- | --- |
| ORGU-01 | P1: Convidar usuário | Execute (T3) | Verified |
| ORGU-02 | P1: Aceitar convite | Execute (T4, T8) | Verified |
| ORGU-03 | P1: Alterar role / remover membro | Execute (T5) | Verified |
| ORGU-04 | P2: Cancelar convite pendente | Execute (T3) | Verified |
| ORGU-05 | P3: Lista de convites pendentes na UI | Execute (T7) | Verified |
| ORGU-06 | P2: Trocar organização ativa | Execute (T6, T9) | Verified |

**Coverage:** 6 total, 6 implementados e verificados, 0 não mapeados. Tasks T1-T9 concluídas na
branch `feature/organization-user-management` (T3 executado depois de T4/T5/T6 — dependência real
não mapeada no tasks.md original, ver commit `4af14ba7`). T10 (este commit) fecha o gate final.

---

## Success Criteria

- [x] `composer run test` 100% verde, incluindo novos testes cobrindo convite, os 3 cenários de
      aceite, alteração de role, remoção (com guarda de último admin e limpeza de
      `current_organization_id`) — 1516 passed, 8 skipped
- [x] Nenhum endpoint tenant-scoped desta feature é acessível por usuário com `role = attendant`
      (exceto a leitura já existente em `GET /api/organization/users`) — coberto por teste
      dedicado em cada endpoint (`test_attendant_cannot_*`)
- [x] `npm run check:imports` e `npm run build` passam
- [ ] Smoke test manual: convidar, aceitar (conta nova), aceitar (conta existente logada/deslogada),
      promover, remover — sem nenhum passo manual no banco de dados

**Pendente:** exercitar o fluxo completo visualmente num browser (mesma limitação recorrente já
registrada em AD-009/AD-010 — sem ferramenta de browser disponível nesta sessão).
