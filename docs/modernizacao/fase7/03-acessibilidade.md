# Acessibilidade (WCAG 2.2 AA)

Ferramenta: `@axe-core/playwright` (tags wcag2a/2aa/21a/21aa/22aa), Chrome headless, base de dados descartável semeada.

## Resultado final (36 rotas)
- Públicas/loja (9): `/`, `/loja`, `/loja/produto/1`, `/loja/carrinho`, `/instalar-app`, `/offline`, `/r/{hash}`, `/portal/login`, `/loja/identificar` — 0 violações.
- Portal do Tutor autenticado por OTP real (22): 0 violações.
- Admin (5): `/login`, `/dashboard`, `/tutors`, `/pets`, `/products` — 0 violações.

## Correções principais
- Rótulos/`autocomplete`/`aria-invalid`/`aria-describedby` em formulários do portal e da loja.
- Alvos de toque de 44 px, contraste (`#5C6760`, `#b0175c` no card de aniversariantes), `fieldset/legend`.
- AdminLTE: `aria-label` em botões, remoção de `role="menu"` inválido, ajuste global de contraste de `.bg-secondary`, `.btn-outline-secondary`, `.bg-teal`, `.page-link`, `code` em `layouts/adminlte.blade.php`.
- Reflow: home (`contact-panel-card`/`contact-channel-box` com `min-width:0`), loja (busca com wrap), marca/chips.

## Não verificado
Leitores de tela (NVDA/JAWS/VoiceOver/TalkBack), navegação manual completa por teclado em todas as telas. O axe cobre só parte dos critérios WCAG. Teclado (Playwright, detalhe da consulta): Enter abre o painel de reagendamento (`aria-expanded="true"`) e Escape o fecha (`aria-expanded="false"`), observado em execuções do script; uma das execuções finais não incluiu esse teste. A navegação completa por teclado segue pendente de verificação manual.
