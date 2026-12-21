# 06 — Homologação de Acessibilidade (WCAG 2.2 AA)

- **Scanner automatizado (`@axe-core/playwright`, tags wcag2a/2aa/21a/21aa/22aa):**
  - 9 rotas públicas/loja: **0 violações** — APROVADO.
  - 22 rotas do Portal do Tutor autenticado via OTP real: **0 violações** — APROVADO.
  - 5 rotas AdminLTE (`/login`, `/dashboard`, `/tutors`, `/pets`, `/products`): **0 violações** — APROVADO.
- **Reflow 320 px (equivalente a zoom 400%):** `0 px` de rolagem horizontal em `/`, `/loja`, `/portal/login` e `/offline` — APROVADO.
- **Sidebar 3D (Opção A):** texto escuro `#24110b` sobre coral (`#e07a5a`) e `#1f1402` sobre âmbar (`#d19a1f`), botão `3D ligado/desligado` com `aria-pressed`, anel `:focus-visible`, `prefers-reduced-motion` e `prefers-contrast`.
- **Atalho de login no topo do site público:** `aria-label` e `title` adicionados em `.ab-brand`.

## Verificações manuais pendentes
| Tecnologia / Critério | Estado |
|---|---|
| NVDA / JAWS / VoiceOver / TalkBack | BLOQUEADO POR DEPENDÊNCIA EXTERNA (requer leitores/dispositivos reais) |
| Navegação manual completa sem mouse em 100% das telas | PARCIAL (foco e Enter/Escape testados pontualmente em Playwright) |
| Zoom 200%/400% manual em dispositivos físicos | PARCIAL (320 px validado em Chrome headless) |
