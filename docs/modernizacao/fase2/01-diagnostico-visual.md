# Fase 2 (Etapa 1) — Diagnóstico Visual do Sistema Atual

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/phase2-visual-prototypes` (baseada em `feature/audit-security-corrections` / `313010c`)  
**Escopo:** Diagnóstico somente de leitura da arquitetura visual atual — nenhuma tela real foi modificada.

---

## 1. Inventário da Estrutura Visual Atual

O sistema possui atualmente **três experiências visuais distintas** e **uma ausência crítica** (site institucional público):

| Área | Layout / Arquivo Principal | Stack de CSS / Ícones | Tipografia Atual | Paleta / Superfície Atual |
|---|---|---|---|---|
| **1. Site Institucional (`/`)** | *Inexistente* — `routes/web.php:13` redireciona `/` diretamente para `/login` (tela interna da equipe) | N/A | N/A | N/A |
| **2. Sistema Administrativo** | `resources/views/layouts/adminlte.blade.php` (1.838 linhas) | AdminLTE 3.2 (Bootstrap 4) via CDN + FontAwesome **6.4.0** CDN + DataTables + TomSelect | `Source Sans Pro` (Google Fonts) | Sidebar `#051c12` (verde escuro), acento `#d6c38d` (areia), conteúdo branco/cinza Bootstrap |
| **3. Portal do Tutor** | `resources/views/portal/layouts/app.blade.php` + `public/css/portal.css` (224 linhas) | **Tailwind Play CDN** (`cdn.tailwindcss.com`) + FontAwesome **6.5.0** CDN + CSS utilitário local | `font-sans` (fonte padrão do sistema, sem webfont de marca) | `--brand-primary: #455e36` (fallback), fundo cinza frio `bg-gray-50` (`#f9fafb`), bordas `#e5e7eb`, botões misturando `#455e36` e `bg-emerald-600` |
| **4. Loja Online (WhatsApp)** | `resources/views/layouts/online-store.blade.php` (189 linhas) | CSS customizado inline (`--ab-*`) + FontAwesome **5.15.4** CDN | Pilha nativa (`-apple-system`, `Segoe UI`, `Roboto`) | `--ab-primary: #1E7E34` (verde Bootstrap vibrante), fundo `#f4f6f5`, header com gradiente `#1E7E34 → #155d27` |

### Outros recursos visuais identificados
- **Branding dinâmico (`app/helpers.php`):** `branding_css_vars()` injeta `--brand-primary: #1E7E34`, `--sidebar-bg: #132E27`, `--brand-secondary: #F4A261`, `--brand-accent: #E76F51`.
- **Ativos de marca (`public/img/`):** `logo-amigobicho.png` (brasão quadrado amarelo-âmbar `#F6B40E` com ilustrações afetivas de gato e cão e tipografia marrom `#6B4423`), `cabecalho-amigobicho.png`, `logositeft.png`, `amigo-bicho.ico`.
- **Build pipeline (`package.json`):** Laravel Mix `6.0.6` + Tailwind CSS `3.1.0` + Alpine.js `3.15.11` compilando `public/css/app.css` (45 KB) e `public/js/app.js` (7 KB), porém **subutilizado** tanto no Portal (que carrega `cdn.tailwindcss.com` em runtime) quanto na Loja Online (que usa CSS inline isolado).

---

## 2. Inconsistências Visuais Identificadas

1. **Quatro verdes primários conflitantes no mesmo produto:**
   - `#051c12` (sidebar AdminLTE), `#132E27` (`branding_css_vars`), `#455e36` (`portal.css`), `#1E7E34` (Loja Online e default de `branding()`) e `emerald-600` (`#059669`) em CTAs do dashboard do Portal.
2. **Três versões distintas de FontAwesome carregadas via CDN externo:**
   - `5.15.4` na Loja Online, `6.4.0` no AdminLTE e `6.5.0` no Portal do Tutor — além de dependência do `cdn.tailwindcss.com` (que gera flash de estilo, latência mobile e bloqueio em ambientes offline/PWA).
3. **Ausência de fachada institucional e loja pública unificada:**
   - Um visitante que acessa a raiz (`/`) cai na tela de login administrativo (`/login`), perdendo completamente a oportunidade de apresentar a clínica, especialidades, corpo clínico, catálogo público e entrada acolhedora para o Portal do Tutor.
4. **Duplicação perceptiva entre Loja Online (`/loja/{token}`) e Loja do Portal (`/portal/store`):**
   - Visualmente parecem dois sistemas diferentes (header verde gradiente + CSS `.ab-*` vs navbar branca + Tailwind CDN), embora compartilhem os mesmos produtos, serviços, estoque e pedidos no backend.
5. **Contraste estético com a logo histórica da marca:**
   - A logo afetiva em amarelo-âmbar (`logo-amigobicho.png`) aplicada diretamente sobre fundos cinza-frio (`#f9fafb`) e verdes saturados (`#1E7E34` / `#059669`) cria ruído cromático em vez de harmonia. Em superfícies naturais de **linho off-white, areia quente e verde floresta profundo**, a marca histórica se integra com sofisticação.
6. **Hierarquia tipográfica e densidade visual genéricas:**
   - Uso exclusivo de fonte sans-serif genérica do sistema no Portal e na Loja, com cartões uniformes de borda cinza fria, falta de fotografia editorial e badges muito coloridos (misturando `blue`, `indigo`, `cyan`, `yellow`, `emerald`, `amber`, `orange`, `red` na mesma tela).

---

## 3. Pontos Fortes a Preservar (Sem Reescrita Desnecessária)

- **Arquitetura Laravel 13 + Blade + Livewire 3 + Alpine.js + Tailwind CSS** já estruturada e validada com 90 testes automatizados na Fase 1.
- **Mecanismo `branding()` / `branding_css_vars()`** já existente em `app/helpers.php` — pode evoluir para emitir os novos *design tokens* sem quebrar a personalização da clínica nem o AdminLTE.
- **Fundação mobile-first já iniciada em `public/css/portal.css`:** alvos de toque de `48px` (`--portal-touch-min`), `safe-area-inset-bottom`, *bottom navigation* mobile e estrutura semântica (`role="status"`, `aria-label`, `aria-current`).
- **Separação limpa entre equipe (`web` / AdminLTE) e tutores (`tutor` / Portal + Loja):** permite modernizar Site Institucional, Loja Pública e Portal do Tutor sobre uma camada visual única (compilada localmente via Tailwind/CSS tokens) preservando integralmente o painel operacional AdminLTE e todas as regras de segurança da Fase 1.

---

## 4. Oportunidades de Modernização (Foco da Fase 2)

1. **Sistema Visual Compartilhado (`Amigo Bicho Design System`):** um único conjunto de tokens CSS (`design-tokens.css` / extensão futura no `tailwind.config.js`) cobrindo Site Institucional, Loja Virtual Pública e Portal do Tutor.
2. **Direção Editorial Premium e Natural:** substituir cinzas frios e verdes saturados por **verde floresta profundo, verde sálvia, linho off-white, areia e terracota suave**, combinados à serifa contemporânea (`Fraunces`) para títulos e sans-serif legível (`Plus Jakarta Sans`) para interface e dados clínicos.
3. **Experiência Mobile-First Real (preparada para PWA):** navegação inferior enxuta (5 itens), filtros por *chips* horizontais, *drawers* de carrinho fluidos, cartões escaneáveis com alvos de toque ≥ 44–48px e leitura confortável de prontuários e receitas em telas de `375px`–`390px`.
4. **Jornada Integrada em 3 Camadas:** Visitante descobre a clínica e explora a loja pública → adiciona itens ao carrinho ou solicita agendamento → identifica-se via **OTP WhatsApp** (sem senha) quando entra no checkout/Portal → acompanha saúde, exames publicados, vacinas, consultas e pedidos no mesmo idioma visual.
