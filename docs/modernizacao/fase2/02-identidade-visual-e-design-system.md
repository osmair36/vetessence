# Fase 2 (Etapa 2) — Proposta de Identidade Visual e Design System Inicial

**Projeto:** Amigo Bicho — Clínica Veterinária & Pet Shop  
**Branch de origem:** `feature/phase2-visual-prototypes`  
**Status:** `APROVADO PELO RESPONSÁVEL DO PROJETO` *(identidade visual, paleta, tipografia, design system e protótipos formalmente aprovados pelo responsável humano em 2026-12-16; a aprovação visual/funcional não implica autorização de deploy em produção)*

---

## 1. Conceito Visual e Posicionamento da Marca

### Conceito Central: **“Cuidado Botânico & Precisão Clínica”**
O novo Amigo Bicho une dois mundos que raramente convivem bem no setor veterinário:
- **Acolhimento natural e humano:** superfícies quentes de linho e areia, luz natural suave, fotografia autêntica de vínculo entre veterinários, tutores e animais.
- **Confiança médica e organização:** hierarquia tipográfica clara, dados clínicos com precisão tabular, badges discretos de status e zero poluição visual.

**O que evitamos deliberadamente:**
- Aparência infantilizada (cores primárias neon, patinhas repetidas em excesso, ilustrações cartunescas genéricas).
- Frieza hospitalar estéril (cinzas azulados rígidos, excesso de branco clínico chapado).
- Excesso de animações ou efeitos artificiais que prejudicam performance em celulares ou distraem o tutor em momentos sensíveis (ex.: consulta de exame ou urgência).

**Integração respeitosa com a marca histórica:**
A logo existente (`logo-amigobicho.png`, com o brasão dourado-âmbar e as figuras afetivas) é preservada como **selo afetivo da clínica**, enquadrada em um container suave (`border-radius: 14px`, borda areia sutil) sobre superfícies linho/verde floresta, harmonizada pelo acento `Âmbar Mel` (`#D4A253`) usado com discrição.

---

## 2. Proposta de Paleta de Cores (Códigos HEX + Justificativa + Contraste WCAG)

### 2.1 Verdes Botânicos — Autoridade Clínica & Natureza (Primária)
| Token CSS | Nome | HEX | Uso Principal | Contraste Verificado (WCAG 2.1) |
|---|---|---|---|---|
| `--ab-forest-900` | Verde Floresta Profundo | `#163026` | Títulos de destaque, hero dark, rodapé, texto de ênfase | **13.33:1** sobre `#FAF8F4` / **14.14:1** com `#FFFFFF` (AAA) |
| `--ab-forest-700` | Verde Botânico Principal | `#264E3F` | Botões primários (CTA), links ativos, ícones de destaque | **9.36:1** sobre `#FFFFFF` (AAA) |
| `--ab-forest-600` | Verde Botânico Hover | `#316350` | Estado `:hover` de botões primários e bordas focadas | **6.93:1** sobre `#FFFFFF` (AA+) |
| `--ab-sage-500` | Verde Sálvia Texto | `#486B58` | Rótulos de categoria e metadados botânicos | **5.97:1** sobre `#FFFFFF` / **5.63:1** sobre `#FAF8F4` (AA+) |
| `--ab-sage-400` | Verde Sálvia Suave | `#7C9A88` | Acentos botânicos, ícones secundários, linhas decorativas | Decorativo / gráfico |
| `--ab-sage-100` | Névoa Sálvia | `#E8EFEA` | Fundo de chips ativos, badges positivos, containers de ícone | Fundo p/ `#163026` (**12.10:1** AAA) |

### 2.2 Neutros Quentes — Respiro Editorial & Leitura Calma (Superfícies)
| Token CSS | Nome | HEX | Uso Principal | Contraste Verificado (WCAG 2.1) |
|---|---|---|---|---|
| `--ab-cream-50` | Linho Off-White | `#FAF8F4` | Fundo padrão global das páginas (Site, Loja e Portal) | Superfície base |
| `--ab-white` | Branco Puro | `#FFFFFF` | Cartões elevados, barra superior, campos de formulário, modais | Superfície elevada |
| `--ab-sand-100` | Areia Natural | `#F2ECE1` | Seções alternadas editoriais, resumo de pedido, cards secundários | Superfície secundária |
| `--ab-sand-200` | Pedra Clara | `#E4DCCE` | Bordas de cartões (`1px`), divisórias, separadores de lista | Borda sutil |
| `--ab-ink-800` | Grafite Botânico | `#232925` | Texto corrido principal (mais suave e legível que `#000`) | **13.99:1** sobre `#FAF8F4` (AAA) |
| `--ab-ink-500` | Cinza Musgo | `#5C6760` | Subtítulos, metadados, rótulos secundários, datas | **5.55:1** sobre `#FAF8F4` / **5.89:1** sobre `#FFFFFF` (AA) |

### 2.3 Tons Terrosos & Acentos Afetivos (Calor Controlado)
| Token CSS | Nome | HEX | Uso Principal | Contraste Verificado (WCAG 2.1) |
|---|---|---|---|---|
| `--ab-terracotta-800` | Terracota Hover | `#7A3D24` | Estado `:hover` de `.ab-btn-accent` | **8.33:1** com `#FFFFFF` (AAA) |
| `--ab-terracotta-700` | Terracota Profundo | `#8F4B2F` | Texto sobre `--ab-terracotta-100` e links terrosos | **6.53:1** com `#FFFFFF` / **5.64:1** sobre `#F8ECE6` (AA+) |
| `--ab-terracotta-600` | Terracota Ação (AA) | `#9D4F30` | Botão `.ab-btn-accent` e badge `.ab-icon-badge` com texto branco | **5.84:1** com `#FFFFFF` (AA) |
| `--ab-terracotta-500` | Terracota Suave | `#B86B4B` | Uso **estritamente decorativo/gráfico** (bordas, divisórias, ilustrações) | **4.01:1** com `#FFFFFF` — *não usar como fundo de texto branco normal* |
| `--ab-terracotta-100` | Argila Clara | `#F8ECE6` | Fundo suave de destaques terrosos e alertas calorosos | Superfície de acento |
| `--ab-amber-400` | Âmbar Mel | `#D4A253` | Elo cromático com a logo histórica, estrelas, selo de confiança | Decorativo / ícones |

### 2.4 Semântica Clínica & Operacional (Discreta e Acessível)
| Estado | Fundo | Texto | Borda | Exemplos de Uso |
|---|---|---|---|---|
| **Sucesso / Confirmado** | `#E8EFEA` | `#1E4D3B` | `#C7DDD0` | Vacina em dia, PIX pago, consulta confirmada |
| **Atenção / Pendente** | `#FBF3E2` | `#855A10` | `#EFE0BC` | Aguardando PIX, entrega em análise, retorno próximo |
| **Alerta / Urgente** | `#FBEAEA` | `#9B2C2C` | `#F3CACA` | Vacina atrasada, pedido cancelado, erro de validação |
| **Informativo / Clínico** | `#E8F1F5` | `#1F546B` | `#C8DDE8` | Exame com PDF anexado, documento disponível, em preparo |

**Por que esta paleta supera a atual?**
Ela unifica os 4 verdes dissonantes do sistema atual em uma família botânica coesa (`#163026` → `#264E3F` → `#7C9A88` → `#E8EFEA`), aquece o fundo trocando cinza frio por linho (`#FAF8F4`) e areia (`#F2ECE1`), integra a logo dourada sem conflito e mantém contraste rigorosamente acima do mínimo WCAG AA (`≥ 4.5:1`) em todos os textos funcionais.

---

## 3. Tipografia

### 3.1 Par Tipográfico Proposto
- **Tipografia Display / Editorial (Títulos e Destaques):** **`Fraunces`** (variável ótica, pesos `500` e `600`, fallback `Georgia, serif`).
  - *Justificativa:* serifa orgânica contemporânea com terminais suaves que comunica acolhimento, cuidado artesanal e sofisticação clínica — sem parecer jurídica ou datada.
- **Tipografia Principal de Interface (Corpo, Menus, Formulários, Dados):** **`Plus Jakarta Sans`** (pesos `400`, `500`, `600`, `700`, fallback `-apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`).
  - *Justificativa:* clareza excepcional em telas móveis pequenas (`360px`–`390px`), números nítidos com `font-variant-numeric: tabular-nums` para preços (`R$ 150,00`), horários (`09:30`), pesos (`14,2 kg`) e datas clínicas.

### 3.2 Escala Tipográfica Responsiva (`clamp()` / Mobile-First)
| Nível | Família | Tamanho Desktop | Tamanho Mobile | Peso | Line-Height |
|---|---|---|---|---|---|
| Display Hero (`h1`) | `Fraunces` | `3.25rem` (52px) | `2.125rem` (34px) | `500` | `1.12` |
| Título de Página (`h1` app) | `Fraunces` | `2rem` (32px) | `1.625rem` (26px) | `500` | `1.2` |
| Título de Seção (`h2`) | `Fraunces` | `1.5rem` (24px) | `1.35rem` (21.6px) | `500` | `1.25` |
| Subtítulo / Card Title (`h3`) | `Plus Jakarta Sans` | `1.0625rem` (17px) | `1rem` (16px) | `600` | `1.35` |
| Corpo Padrão | `Plus Jakarta Sans` | `0.95rem` (15.2px) | `0.9375rem` (15px) | `400` | `1.6` |
| Metadado / Label | `Plus Jakarta Sans` | `0.8125rem` (13px) | `0.8125rem` (13px) | `500` | `1.4` |
| Micro Badge / Nav Mobile | `Plus Jakarta Sans` | `0.75rem` (12px) | `0.6875rem` (11px) | `600` | `1.2` |

---

## 4. Diretrizes de Fotografia e Ilustração

- **Fotografia (prioridade sobre ilustrações):**
  - Luz natural quente (manhã/fim de tarde), fundos limpos em madeira clara, linho, pedra ou verde botânico suave.
  - Animais relaxados, saudáveis e em interação afetuosa com veterinários ou tutores — nunca imagens clínicas invasivas ou fotos genéricas de banco de imagens com fundo branco artificial recortado.
  - Enquadramento com área de respiro (espaço negativo) nos banners para legibilidade perfeita da tipografia sobreposta.
  - Aspect ratios padronizados: `16:9` (Hero), `4:3` (Serviços e Destaques), `1:1` (Produtos na Loja e Avatares de Pets).
- **Ilustrações e Elementos Gráficos:**
  - Uso contido: apenas traços botânicos sutis em estados vazios (*empty states*) ou selos de confiança; evitar mascotes cartunescos dispersos pela interface.

---

## 5. Biblioteca de Componentes (Design System Inicial)

Todos os componentes abaixo estão implementados em [design-tokens.css](file:///c:/Amigo%20Bicho/docs/modernizacao/fase2/prototypes/design-tokens.css) e demonstrados ao vivo no catálogo de componentes e nos protótipos navegáveis:

1. **Botões (`min-height: 44px` inclusive em `.ab-btn-sm` / `50px` em `.ab-btn-lg`):**
   - **Primário (`.ab-btn-primary`):** fundo `#264E3F`, texto `#FFFFFF` (**9.36:1** AAA), raio `12px`, hover `#163026` (**14.14:1** AAA), sombra sutil verde-floresta.
   - **Secundário (`.ab-btn-secondary`):** fundo `#F2ECE1`, texto `#163026` (**12.03:1** AAA), borda `1px solid #E4DCCE`, hover `#E8EFEA`.
   - **Contorno (`.ab-btn-outline`):** fundo transparente, borda `1.5px solid #264E3F`, texto `#264E3F`.
   - **Terroso / Destaque Comercial (`.ab-btn-accent`):** fundo `#9D4F30` (`--ab-terracotta-600`), texto `#FFFFFF` (**5.84:1** AA), hover `#7A3D24` (`--ab-terracotta-800`, **8.33:1** AAA).
   - **Ghost / Terciário (`.ab-btn-ghost`):** transparente, texto `#414B45`, hover `#F2ECE1`.
   - **Desabilitado (`:disabled` / `[aria-disabled="true"]`):** opacidade `0.55`, `cursor: not-allowed`, sem elevação ou troca de fundo no hover.
2. **Cartões (`.ab-card`):**
   - Fundo `#FFFFFF`, borda `1px solid #E4DCCE`, raio `20px` (editorial/portal) ou `16px` (itens de loja/lista), padding interno `20px`–`24px`, elevação suave em repouso (`0 2px 10px rgba(22, 48, 38, 0.04)`) e elevação sutil no hover (`0 10px 28px rgba(22, 48, 38, 0.08)`).
3. **Campos de Formulário (`.ab-input`, `.ab-select`):**
   - Altura mínima `48px` (conforto de toque mobile), fundo `#FFFFFF`, borda `1.5px solid #DDD4C4`, raio `12px`, foco com anel suave `0 0 0 4px rgba(38, 78, 63, 0.14)` e borda `#264E3F`. Rótulo sempre acima do campo (nunca depender apenas de placeholder).
4. **Menus e Navegação:**
   - **Desktop:** topbar translúcida (`rgba(250, 248, 244, 0.92)` + `backdrop-filter: blur(12px)`), altura `76px`, divisória `1px solid #E4DCCE`, máx. 5–6 links claros + ação primária + acesso rápido ao carrinho/notificações/conta.
   - **Mobile (Mobile-First / PWA):** barra superior enxuta (`60px`, logo + busca/notificações/carrinho) + **Bottom Navigation fixa** (`5 itens`: Início, Pets, Saúde/Consultas, Loja, Conta/Pedidos) respeitando `env(safe-area-inset-bottom)`.
5. **Badges & Chips (`.ab-badge`, `.ab-chip`):**
   - Formato pílula (`9999px`), tipografia `12px` semibold, cores semânticas suaves (nunca saturadas) e ponto indicador (`6px`) para leitura rápida de status.

---

## 6. Ícones, Espaçamento, Bordas e Sombras

- **Iconografia:** migração planejada (Fase 3) para **Lucide Icons** (SVG inline com `stroke-width="1.75"`, `stroke-linecap="round"`), eliminando as 3 versões concorrentes de FontAwesome via CDN e garantindo nitidez em telas Retina e modo offline PWA.
- **Escala de Espaçamento (base `4px`):**
  - `4px` (`--sp-1`), `8px` (`--sp-2`), `12px` (`--sp-3`), `16px` (`--sp-4`), `20px` (`--sp-5`), `24px` (`--sp-6`), `32px` (`--sp-8`), `48px` (`--sp-12`), `64px` (`--sp-16`), `88px` (`--sp-22` para seções editoriais do site).
- **Raios de Borda:**
  - `8px` (micro-elementos/tags), `12px` (botões e inputs), `16px` (cards compactos e miniaturas), `20px` (cards principais), `28px` (banners hero e containers editoriais), `9999px` (pílulas e avatares).
- **Sombras (tintadas em verde floresta, nunca preto duro):**
  - `--ab-shadow-xs`: `0 1px 2px rgba(22, 48, 38, 0.05)`
  - `--ab-shadow-sm`: `0 4px 14px rgba(22, 48, 38, 0.06)`
  - `--ab-shadow-md`: `0 12px 32px rgba(22, 48, 38, 0.09)`
  - `--ab-shadow-lg`: `0 20px 48px rgba(22, 48, 38, 0.14)`

---

## 7. Diretrizes de Responsividade, Mobile-First e Acessibilidade (WCAG 2.1 AA)

- **Breakpoints padrão:** Mobile base `< 640px` (`375px`–`390px` como referência primária), Tablet `640px`–`1023px`, Desktop `≥ 1024px` (`max-width: 1200px` para Site/Loja e `1160px` para Portal).
- **Alvos de toque:** mínimo `44px × 44px` em ícones e `48px` em botões, inputs e itens de bottom navigation.
- **Acessibilidade obrigatória:**
  - Contraste mínimo `4.5:1` em texto normal e `3:1` em texto grande/componentes (validado na paleta acima).
  - Foco visível de teclado (`:focus-visible` com outline `#264E3F`, nunca `outline: none` sem substituto).
  - Respeito a `@media (prefers-reduced-motion: reduce)` desabilitando transições animadas.
  - Landmarks semânticos (`<header>`, `<nav>`, `<main>`, `<section>`, `<footer>`), `aria-current="page"` e mensagens de status com `role="status"` / `role="alert"`.
- **Preparação para PWA (Fase futura):**
  - Assets CSS/fontes/ícones compilados localmente (sem depender de `cdn.tailwindcss.com`), `viewport-fit=cover`, cores de `theme-color: #163026`, *bottom navigation* estilo app nativo e estados vazios/carregamento claros.

---

## 8. Compatibilidade com a Arquitetura Laravel Existente

A implementação futura (a partir da Fase 3, após aprovação) **não exige reescrever o backend**:
- Os mesmos tokens de [design-tokens.css](file:///c:/Amigo%20Bicho/docs/modernizacao/fase2/prototypes/design-tokens.css) serão incorporados ao `tailwind.config.js` e compilados localmente via pipeline existente (`resources/css/app.css` → `public/css/`), removendo a dependência de `cdn.tailwindcss.com`.
- **Site Institucional (`/`), Loja Pública (`/loja`) e Portal do Tutor (`/portal`)** compartilharão o mesmo layout base Blade + componentes `<x-ab.*>` + Alpine.js/Livewire 3.
- **AdminLTE** permanecerá preservado para a equipe operacional, recebendo apenas harmonização opcional de tokens via `branding_css_vars()`.
- **Todas as regras de segurança da Fase 1** (privacidade `NOT NULL DEFAULT false`, OTP WhatsApp 30 dias absolutos, isolamento de guards, concorrência de agenda e webhooks PIX transacionais) permanecem 100% intactas.
