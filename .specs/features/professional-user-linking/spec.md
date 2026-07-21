# Professional↔User Linking Specification

## Problem Statement

`professionals` has no relation to `users` — it's a pure organization-scoped record (name, phone,
comissão padrão). This blocked the permission rule originally wanted for the Professional
Performance Dashboard (v0.5.5): "attendant vê só o próprio desempenho". This feature adds the
missing link and applies it to that one dashboard. See `.specs/project/STATE.md` AD-005 and
Deferred Ideas.

## Goals

- [x] Admin pode vincular um `Professional` a um usuário `attendant`/`admin` já existente na
      organização, editando o registro do profissional
- [x] `GET /api/reports/professionals-performance` retorna só a linha do próprio profissional
      quando quem chama é um usuário `attendant` vinculado a um `Professional`; admin continua
      vendo todos, como hoje

## Out of Scope

| Feature                                                    | Reason                                                              |
| ------------------------------------------------------------ | ---------------------------------------------------------------------- |
| Criar usuário attendant + Professional juntos num fluxo de convite | Pedido explicitamente fora do escopo agora — vínculo é feito editando um Professional existente |
| Restringir outras telas (agenda, lançamentos) por profissional vinculado | Só o Dashboard de Desempenho está no escopo desta versão            |
| Permitir que o próprio attendant edite seu vínculo             | Só admin edita o campo `user_id` do Professional (mesma policy de `update` hoje) |
| Notificar o usuário quando é vinculado a um Professional        | Fora do escopo — sem e-mails transacionais implementados ainda (Known Gap) |

---

## User Stories

### P1: Admin vincula um usuário a um profissional ⭐ MVP

**User Story**: Como admin, quero associar um usuário da minha equipe (attendant) a um registro de
`Professional` existente, para que esse usuário veja apenas seus próprios dados no Dashboard de
Desempenho.

**Why P1**: Sem o vínculo em si, a regra de permissão não tem como funcionar.

**Acceptance Criteria**:

1. WHEN o admin edita um `Professional` e seleciona um usuário da organização atual THEN o sistema
   SHALL salvar `professionals.user_id` apontando para esse usuário
2. WHEN o admin tenta vincular um usuário que já está vinculado a outro `Professional` na mesma
   organização THEN o sistema SHALL rejeitar com erro de validação (422), pois cada usuário só pode
   estar vinculado a um profissional por organização
3. WHEN o admin remove o vínculo (envia `user_id: null`) THEN o sistema SHALL desvincular sem
   apagar o `Professional` ou o `User`
4. WHEN um usuário que não pertence à organização atual é enviado como `user_id` THEN o sistema
   SHALL rejeitar com erro de validação (422)
5. WHEN o admin abre o formulário de edição do profissional THEN o sistema SHALL oferecer um
   dropdown com os usuários da organização atual (nome, e-mail, papel) via novo endpoint
   `GET /api/organization/users`

**Independent Test**: Criar 2 usuários (1 attendant, 1 admin) e 1 professional; vincular o
attendant via `PUT /api/professionals/{id}`; conferir persistência e rejeição de vínculo duplicado.

---

### P2: Attendant vinculado vê só seu próprio desempenho

**User Story**: Como attendant vinculado a um Professional, quero que o Dashboard de Desempenho
mostre só minhas próprias métricas, não as de toda a equipe.

**Why P2**: É a motivação original do vínculo, mas depende do P1 existir primeiro.

**Acceptance Criteria**:

1. WHEN um usuário com papel `admin` na organização chama `GET
   /api/reports/professionals-performance` THEN o sistema SHALL retornar todos os profissionais
   ativos (comportamento inalterado de v0.5.5)
2. WHEN um usuário com papel `attendant` vinculado a um `Professional` (`professionals.user_id =
   auth()->id()`) chama o mesmo endpoint THEN o sistema SHALL retornar apenas a linha desse
   profissional
3. WHEN um usuário `attendant` SEM vínculo a nenhum `Professional` chama o mesmo endpoint THEN o
   sistema SHALL retornar uma lista vazia (não erro), já que não há profissional correspondente

**Independent Test**: Criar attendant vinculado a Professional A e outro Professional B sem
vínculo; logar como o attendant vinculado e conferir que só A aparece na resposta.

---

## Edge Cases

- WHEN o `Professional` vinculado é soft-deleted THEN o attendant SHALL ver lista vazia (mesmo
  comportamento de "sem vínculo válido"), sem erro
- WHEN dois usuários tentam ser vinculados ao mesmo `Professional` simultaneamente (race) THEN a
  unicidade SHALL ser garantida por índice único de banco em `(organization_id, user_id)`, não só
  validação de aplicação
- WHEN `user_id` aponta para um usuário de outra organização (multi-tenant) THEN a validação SHALL
  rejeitar antes de chegar ao banco (AC1.4)

---

## Requirement Traceability

| Requirement ID | Story                                    | Phase        | Status  |
| --------------- | ------------------------------------------ | ------------ | ------- |
| LINK-01         | P1: Vincular usuário ao editar Professional | Implementing | Verified |
| LINK-02         | P1: Rejeitar vínculo duplicado               | Implementing | Verified |
| LINK-03         | P1: Desvincular (`user_id: null`)            | Implementing | Verified |
| LINK-04         | P1: Rejeitar usuário de outra organização    | Implementing | Verified |
| LINK-05         | P1: Endpoint de listagem de usuários da org  | Implementing | Verified |
| LINK-06         | P2: Admin vê todos no dashboard (inalterado) | Implementing | Verified |
| LINK-07         | P2: Attendant vinculado vê só o próprio       | Implementing | Verified |
| LINK-08         | P2: Attendant sem vínculo vê lista vazia      | Implementing | Verified |

**Coverage:** 8 total, 8 mapped to inline execution plan, 0 unmapped.

**Status:** Shipped 2026-07-21. `composer run test` (1428 passed, 8 skipped), `npm run check:imports`, `npm run build` all green. Pendente: exercitar o dropdown "Usuário vinculado" visualmente num browser (sem ferramenta de browser disponível nesta sessão).

---

## Success Criteria

- [x] `professionals.user_id` nullable, FK `nullOnDelete`, índice único `(organization_id, user_id)`
- [x] Vínculo duplicado e usuário de outra organização são rejeitados com 422
- [x] Dashboard de Desempenho filtra corretamente por papel (`isAdmin`) e vínculo
- [x] `npm run check:imports`, `npm run build`, e `composer run test` verdes
