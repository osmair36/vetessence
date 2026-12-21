# Diagnóstico Inicial PWA — Fase 5 (Amigo Bicho / VetEssence)

- **Data:** 2026-12-16
- **Branch de trabalho:** `feature/phase5-pwa`
- **Commit base (Fase 4 aprovada):** `abac5c5eb5752675824a84ffbb4a09380afcaf50` (`abac5c5`)
- **Branch `main`:** `905b3eb` (`v1.30.0`, preservada intacta)
- **PR `#2`:** Aberta em Draft (`feature/audit-security-corrections` → `main`), preservada sem merge

---

## 1. Inventário do Estado Atual (Antes da Implementação da Fase 5)

### 1.1 Manifesto PWA (`public/manifest.webmanifest`)
Já existe um manifesto inicial criado na Fase 4, porém com lacunas importantes para instalabilidade real em Android, iOS e Desktop:
- **Presente:** `name`, `short_name`, `description`, `lang`, `start_url` (`/portal/dashboard`), `scope` (`/`), `display` (`standalone`), `orientation`, `background_color` (`#FAF8F4`), `theme_color` (`#163026`), `shortcuts`.
- **Lacunas identificadas:**
  1. **Ícones reutilizam a mesma imagem bruta (`/img/logo-amigobicho.png`, 491 KB) declarada com `sizes: 192x192` e `512x512`**, sem arquivos PNG realmente redimensionados nas resoluções corretas (`72`, `96`, `128`, `144`, `152`, `180`, `192`, `384`, `512`).
  2. **Ausência de ícones `maskable`** com zona de segurança (`>= 20%` de margem em torno do logotipo), necessários para evitar cortes em máscaras circulares/squircle no Android Adaptive Icons.
  3. **Ausência de `<link rel="apple-touch-icon" sizes="180x180">` e `<meta name="apple-mobile-web-app-title">`** nos layouts público e do Portal (essenciais para instalação no Safari iOS).
  4. **Ausência de campo `id`** explícito no manifesto (recomendado pelo Chrome/Edge para identidade estável do app instalado).

### 1.2 Service Worker e Estratégia de Cache
- **`public/sw.js` / `public/service-worker.js`:** **NÃO EXISTEM** no repositório.
- **Página offline dedicada (`/offline`):** **NÃO EXISTE**.
- **Página/fluxo de instalação (`/instalar-app` + convite contextual `beforeinstallprompt` + instruções iOS):** **NÃO EXISTE**.
- **Controle de atualização de versão da PWA:** **NÃO EXISTE**.

### 1.3 Cabeçalhos HTTP de Cache e Segurança de Sessão
- As rotas autenticadas do Portal (`/portal/*` em `routes/portal.php`) usam `RestoreTutorPortalSession` e `auth:tutor`, mas **não aplicam middleware explícito de `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`**, deixando a critério do navegador/proxy decidir cache de back/forward ou restauração de abas após logout.
- `OtpLoginController::destroy()` revoga a sessão no servidor, invalida a sessão PHP e esquece o cookie de 30 dias, mas ainda **não emite sinal para limpeza de estado client-side / Service Worker** no logout.

### 1.4 Dependências Externas e Desempenho
| Área | Assets Locais | Dependências Externas Encontradas | Impacto Offline / Mobile |
|---|---|---|---|
| **Site Público & Loja (`layouts/public.blade.php`)** | `amigobicho-design-system.css`, SVGs inline, imagens em `public/img/` | Google Fonts (`Fraunces` + `Plus Jakarta Sans` com `display=swap` e fallback local Georgia/system-ui) | **Excelente** — zero Tailwind Play CDN e zero Font Awesome CDN; funciona plenamente offline com cache estático. |
| **Portal do Tutor (`portal/layouts/app.blade.php`)** | `amigobicho-design-system.css`, `portal.css` | Tailwind Play CDN (`cdn.tailwindcss.com`), Font Awesome CDN (`cdnjs.cloudflare.com`), Google Fonts | **Ponto de atenção:** `package.json` declara `tailwindcss ^3.1.0`, `laravel-mix 6.0.6` e `@fortawesome/fontawesome-free ^7.2.0`, mas `node_modules/` não está instalado no ambiente atual e as 28 views Blade do Portal dependem de utilitários Tailwind. O shell PWA (`/offline`, `/instalar-app`, `pwa.css`, `pwa.js`) deve ser **100% local e zero-CDN** para operar offline com garantia; a compilação definitiva de Tailwind/FontAwesome do Portal fica documentada com script/pipeline de build sem quebrar o layout atual. |

---

## 2. Classificação de Recursos: Offline vs Conexão Obrigatória

### 2.1 Permitido no Cache Offline (Exclusivamente Público e Não Sensível)
- Página estática `/offline` (zero dados de usuário, zero dados clínicos).
- Guia de instalação `/instalar-app` (conteúdo público institucional).
- Manifesto `manifest.webmanifest` e ícones PNG em `public/img/pwa/*`.
- CSS e JS estáticos locais (`amigobicho-design-system.css`, `portal.css`, `pwa.css`, `pwa.js`).
- Logotipo (`logo-amigobicho.png`, `logo-default.png`) e fotografias editoriais públicas (`hero-clinic.jpg`, `pet-spa.jpg`, `store-editorial.jpg`).
- Páginas institucionais estritamente públicas (`/`, `/loja`) via estratégia **Network-First com fallback controlado** e sinalização clara caso exibidas offline (nunca misturando carrinho/sessão privada).

### 2.2 Proibido no Cache Storage (Network-Only Estrito)
- **Todas** as rotas sob `/portal/*` (Dashboard, Pets, Saúde, Prontuários, Exames, Receitas, Vacinas, Documentos, Consultas, Loja do Portal, Carrinho do Portal, Pedidos, Faturas, Notificações, Conta, Login OTP, Logout).
- **Todas** as rotas sob `/api/*`, `/admin/*`, `/login`, `/logout`, `/livewire/*`, `/sanctum/*`, `/online-store/*`, `/loja/carrinho`, `/r/*`.
- Qualquer requisição não-`GET` (`POST`, `PUT`, `PATCH`, `DELETE`).
- Qualquer resposta com `Cache-Control: no-store` ou `private`, `Content-Disposition: attachment`, `Set-Cookie` em rotas sensíveis, redirecionamentos (`3xx`) ou erros (`4xx`/`5xx`).

---

## 3. Compatibilidade de Navegadores e Plataformas (Análise Prévia)

| Plataforma / Navegador | Suporte `beforeinstallprompt` | Service Worker & Cache API | Particularidades para a Fase 5 |
|---|---|---|---|
| **Android — Chrome / Edge** | **Sim** (nativo em HTTPS / `localhost`) | **Sim** | Exige ícones `192px`/`512px` + `maskable`, `manifest.webmanifest` válido e SW com listener `fetch`. |
| **iOS / iPadOS — Safari** | **Não** | **Sim** (com restrições de cota/evicção) | Instalação manual via *Compartilhar → Adicionar à Tela de Início*; exige `apple-touch-icon` `180x180`, `apple-mobile-web-app-capable` e orientação visual dedicada (nunca prometer instalação automática). |
| **Windows — Chrome / Edge** | **Sim** | **Sim** | Suporta instalação em janela standalone com `theme_color` `#163026`. |
| **macOS — Chrome / Edge / Safari 17+** | Chrome/Edge: **Sim** · Safari: **Não** (via *Arquivo → Adicionar ao Dock*) | **Sim** | Orientação explícita por navegador na tela `/instalar-app`. |

---

## 4. Problemas Encontrados a Resolver na Fase 5

1. Gerar ícones PNG reais e nítidos em todas as resoluções recomendadas (`72`, `96`, `128`, `144`, `152`, `180`, `192`, `384`, `512`) e ícones `maskable` (`192`, `512`) sem distorção.
2. Implementar `public/sw.js` com política rigorosa de privacidade (whitelist explícita de estáticos/públicos + blacklist obrigatória de todas as rotas privadas/clínicas/financeiras + cleanup seguro de caches antigos por prefixo `ab-pwa-`).
3. Implementar `PortalNoStoreHeaders` middleware aplicando `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private` em todas as rotas autenticadas do Portal e sinal de limpeza pós-logout em `OtpLoginController::destroy()`.
4. Criar páginas públicas `/offline` e `/instalar-app` 100% livres de CDN e sem dados de usuário.
5. Criar `public/js/pwa.js` e `public/css/pwa.css` gerenciando registro do SW, banner contextual de instalação com supressão temporária ao dispensar, banner de nova versão sem interromper formulários em andamento, monitoramento online/offline com bloqueio seguro de envios offline e limpeza pós-logout.
6. Documentar e avaliar Web Push (VAPID, privacidade absoluta na tela bloqueada, sem simulação de envio real).
7. Implementar testes automatizados completos (PHPUnit em SQLite + MySQL 8.0 + verificação Node da lógica de segurança do Service Worker) e toda a documentação exigida em `docs/modernizacao/fase5/`.
