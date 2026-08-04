# Landing Page Rebrand — Neezor

> Contexto e decisões da atualização da landing page (`resources/js/Pages/Welcome.vue`) a partir da
> LP desenvolvida por um terceiro em WordPress/Elementor: `https://tattoo.cactosdev.com.br/neezor-app/`.

## Contexto

Um profissional terceiro desenvolveu uma nova LP para o Neezor em WordPress, publicada num subdomínio
de preview. A tarefa é replicar essa LP dentro do app (`Welcome.vue`), que já tinha uma landing page
funcional própria (Figtree + Playfair Display, paleta `primary/gold/coral/teal`). A LP nova usa uma
direção visual diferente — fontes e paleta de cores próprias — não é um ajuste incremental da LP atual.

## Fase 0 (concluída)

- **Pricing:** os 3 planos em `app/Support/Billing/PlanDefaults.php` foram atualizados para bater com
  o que será exibido na LP: Basic R$59,90, Pro R$149,90, Enterprise R$449,90 (trial mantido em 14 dias).
  A seção de pricing da LP original (WP) tinha valores fictícios (R$49,99 + R$19,99/profissional
  adicional, trial de 7 dias) que não batiam com nenhum plano real — não replicar esses números.
- **Imagens:** baixadas do domínio do terceiro e servidas localmente em `public/images/landing/`
  (evita dependência de um domínio externo em produção). Ver mapeamento de arquivos no histórico do
  PR/commit que introduziu essas imagens.

## Fase 1 (esta etapa) — Tokens de design

Adicionados ao `tailwind.config.js`, **sem alterar os tokens existentes**:

- **Cores** — novo namespace `rebrand.*` (`rebrand.sky`, `rebrand.violet`, `rebrand.magenta`,
  `rebrand.lime`, `rebrand.teal`), cada um com escala 50–900 gerada a partir do hex-base extraído do
  CSS da LP em WP (`#1bc1ff`, `#743eff`, `#f72c8a`, `#a9d204`, `#15dbd5`). É uma paleta mais saturada/
  vibrante que a atual `primary/gold/coral/teal`.
- **Fontes** — `fontFamily['rebrand-sans']` (DM Sans), `fontFamily['rebrand-display']` (Gabarito),
  `fontFamily['rebrand-mono']` (Chivo Mono), carregadas via Google Fonts. A LP atual usa Figtree
  (`sans` global) + Playfair Display (arbitrário, só no Welcome.vue).

**Escopo desta fase: só os tokens.** Nenhum componente fora de `Welcome.vue` deve referenciar
`rebrand.*` ainda — a aplicação visual (Fase 2) fica restrita à landing page.

## TODO — Propagação para o app inteiro (escopo futuro, não iniciado)

Quando o rebrand for aprovado e for a hora de estender a nova identidade visual para o app logado
(dashboard, agenda, clientes, etc.), tratar como projeto à parte:

1. **Levantamento de uso:** `grep -rn "primary-\|gold-\|coral-\|teal-" resources/js` para mapear todo
   componente que referencia os tokens atuais antes de trocar — vários já usam `teal` com hex
   diferente do `rebrand.teal` (`#2DD4BF` vs `#15dbd5`), então é substituição, não merge automático.
2. **Decisão de tema:** o app logado hoje é majoritariamente claro; a LP nova (como a atual) é dark
   (`bg-slate-950` etc.). Definir se o rebrand traz dark mode pro app todo ou só a paleta de cor muda
   mantendo fundo claro — isso muda bastante o escopo.
3. **Migração dos tokens:** depois de aprovado, renomear `rebrand.*` → tokens de primeiro nível
   (substituindo `primary/gold/coral/teal`) numa migração única, e atualizar todos os usos
   levantados no passo 1 — não manter os dois sistemas de cor coexistindo por muito tempo.
4. **Fontes:** decidir se DM Sans/Gabarito substituem Inter Tight/Figtree como fonte padrão do app
   (impacto de peso de carregamento em todas as páginas, não só na LP).
5. Depois da migração, remover os hex antigos de `primary/gold/coral/teal` do `tailwind.config.js`
   junto com o prefixo `rebrand.*` (não deixar os dois nomeados permanentemente).

Este item não tem ticket/spec aberto ainda — abrir um quando o rebrand da LP estiver validado.
