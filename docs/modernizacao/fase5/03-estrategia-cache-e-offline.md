# Estratégia de Cache, Offline e Recuperação — Fase 5 (Revisão de Segurança v1.1.0)

- **Versão do Service Worker:** `v1.1.0` (`public/sw.js`)
- **Prefixo exclusivo de caches gerenciados:** `ab-pwa-`
- **Cache único gerenciado:** `ab-pwa-static-v1.1.0` (`PUBLIC_CACHE` **removido definitivamente** por decisão de segurança)

---

## 1. Problema Identificado na Revisão Humana e Causa Técnica

Na revisão humana da versão `v1.0.0`, foi identificado que rotas públicas como `/`, `/loja`, `/loja/produto/{id}` e `/instalar-app` utilizam o layout `resources/views/layouts/public.blade.php`, que renderiza conteúdo dependente de sessão:
- `<meta name="csrf-token" content="{{ csrf_token() }}">` e campos `@csrf` em formulários de carrinho;
- Estado de autenticação do tutor (`"Meu Portal"` vs `"Portal do Tutor"` e links para `/portal/dashboard` vs `/portal/login`);
- Quantidade e link do carrinho (`$navCartCount` / `Ver Carrinho (N)`);
- Mensagens flash (`session('status')`) e erros de validação (`$errors`).

Armazenar essas respostas HTML no Cache Storage do Service Worker poderia expor estado de sessão/carrinho de um tutor anterior ou entregar tokens CSRF expirados/de outra sessão no mesmo navegador.

### Solução Implementada (`v1.1.0`)
1. **Remoção completa do cache de páginas HTML públicas (`/`, `/loja`, `/loja/produto/{id}`, `/instalar-app`)** e remoção definitiva de `PUBLIC_CACHE` em `public/sw.js`.
2. **Versão `v1.1.0`:** ao ativar, o Service Worker apaga automaticamente caches legados (`ab-pwa-static-v1.0.0` e `ab-pwa-public-v1.0.0`), mantendo intactos quaisquer caches que não pertençam ao prefixo `ab-pwa-`.
3. **Hardening de `/offline`:** rota configurada como **100% stateless** em `routes/web.php` (sem `StartSession`, sem `EncryptCookies`, sem `VerifyCsrfToken`, sem `Set-Cookie`, sem `csrf-token`, sem dados de tutor ou clínicos), sendo o único HTML elegível ao precache, ainda sujeito à validação de corpo (`isSafeOfflineShellResponse()`) contra `csrf-token`, `_token` e `Set-Cookie`.
4. **Hardening de cabeçalhos HTTP no servidor:** `PortalNoStoreHeaders` e `PwaController::install()` passaram a enviar `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`, `Pragma: no-cache` e `Expires: 0` em **todas** as rotas HTML dependentes de sessão (`/`, `/loja`, `/loja/*`, `/instalar-app`, `/portal`, `/portal/*`).

---

## 2. Política Final de Cache

| Categoria de Recurso | Rotas / Padrões | Estratégia | Cache Utilizado | Comportamento Offline |
|---|---|---|---|---|
| **Estáticos públicos não-HTML** | `/css/*`, `/js/*`, `/img/*`, `/manifest.webmanifest`, `/favicon.ico`, `/amigo-bicho.ico` | **Cache-First** (somente `status === 200`, `type === 'basic'`, `!redirected`, sem `text/html`, sem `no-store`/`private`/`no-cache`/`Set-Cookie`/`attachment`) | `ab-pwa-static-v1.1.0` | Servidos diretamente do cache local. |
| **Página offline estática e stateless** | `/offline` | **Precache + Network-First** (com `credentials: 'omit'` e verificação de ausência de CSRF/`Set-Cookie`) | `ab-pwa-static-v1.1.0` | Disponível integralmente sem internet (100% zero-CDN e zero dados de sessão/usuário). |
| **Páginas HTML públicas com sessão/CSRF** | `/`, `/loja`, `/loja/produto/{id}`, `/instalar-app` | **Network-Only Estrito** (`Cache-Control: no-store, private` no servidor + recusa de HTML no SW) | **NENHUM** | Navegação offline cai exclusivamente na página estática pública `/offline`. |
| **Portal do Tutor, Carrinho, APIs, Admin, Clínico, Financeiro** | `/portal`, `/portal/*`, `/loja/carrinho*`, `/api/*`, `/admin/*`, `/login`, `/logout`, `/livewire/*`, `/sanctum/*`, `/online-store/*`, `/pwa/health`, `/r/*` | **Network-Only Estrito** | **NENHUM** | Navegação offline cai exclusivamente em `/offline`; requisições de dados falham honestamente sem fallback privado. |
| **Mutações HTTP** | `POST`, `PUT`, `PATCH`, `DELETE` | **Bypass total** (não interceptadas pelo SW) | **NENHUM** | Bloqueadas na UI (`pwa.js`) com aviso claro; zero simulação e zero reenvio automático. |

---

## 3. Limitações Conhecidas da Experiência Offline

- Por priorizar rigorosamente a segurança de sessão e a privacidade entre usuários no mesmo dispositivo, **páginas dinâmicas como `/` e `/loja` não ficam disponíveis offline** — quando o dispositivo está sem conexão, qualquer tentativa de navegação exibe a página `/offline` com os canais oficiais da clínica e verificação de retorno da rede.
- Apenas recursos estáticos públicos (CSS, JS, ícones, imagens institucionais, manifesto) e a página `/offline` permanecem armazenados localmente.
