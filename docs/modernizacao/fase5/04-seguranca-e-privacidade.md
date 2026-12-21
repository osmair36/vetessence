# Segurança e Privacidade da PWA — Fase 5 (Revisão v1.1.0)

- **Prioridade máxima:** Segurança clínica, financeira e de sessão sempre prevalece sobre conveniência offline.

---

## 1. Garantias Preservadas (Sem Alteração de Regras de Negócio)

- **Autenticação de Tutores:** Exclusivamente OTP via WhatsApp cadastrado (zero senha para tutores).
- **Sessão do Tutor:** Persistência absoluta de **30 dias** no servidor (`TutorPortalSession`) inalterada; a PWA não armazena tokens nem cria bypass de expiração.
- **Autenticação da Equipe / Admin:** Fluxo tradicional por e-mail e senha preservado e isolado.
- **Privacidade Clínica:** `shared_with_tutor` (`NOT NULL DEFAULT false`) e isolamento rigoroso por tutor e filial permanecem intactos.
- **Pagamentos, PIX, Webhooks e WhatsApp:** Nenhuma regra de negócio alterada.

---

## 2. Proteções Específicas da Camada PWA (Incluindo Correção Pós-Revisão)

| Risco | Mitigação Implementada | Evidência de Teste |
|---|---|---|
| **Cache de HTML público com CSRF, carrinho ou estado de sessão (`/`, `/loja`, `/instalar-app`)** | `PUBLIC_CACHE` removido definitivamente em `public/sw.js` (`v1.1.0`); nenhuma resposta `text/html` é aceita em cache em tempo de execução; `PortalNoStoreHeaders` e `PwaController::install()` emitem `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`. | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_public_html_routes_with_csrf_or_session_state_send_no_store_private...`) e `tests/Pwa/service-worker.test.mjs` (Testes 1, 2 e 5). |
| **Vazamento de dados clínicos/pessoais no Cache Storage** | Todas as rotas HTML (`/portal/*`, `/`, `/loja*`, `/admin*`, `/r/*`) são estritamente Network-Only; recusa explícita de `no-store`, `private`, `no-cache`, `Set-Cookie`, `Content-Disposition: attachment` e `text/html`. | `tests/Pwa/service-worker.test.mjs` (Testes 2, 5 e 7). |
| **CSRF ou cookie de sessão na página `/offline`** | Rota `/offline` desacoplada dos middlewares de sessão/cookie/CSRF (`withoutMiddleware`); `isSafeOfflineShellResponse()` no SW rejeita precache caso o HTML contenha `csrf-token`, `_token`, `data-portal-logged-out` ou `Set-Cookie`. | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_offline_page_is_stateless_public_free_of_csrf_cookies...`) e `tests/Pwa/service-worker.test.mjs` (Teste 3). |
| **Cache residual de navegador/proxy em rotas privadas ou redirecionamentos de sessão expirada** | Middleware global `PortalNoStoreHeaders` (`app/Http/Kernel.php`) aplicando `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`, `Pragma: no-cache`, `Expires: 0` em todas as respostas (incluindo `302` de sessão expirada). | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_all_portal_routes_emit_strict_no_store_private_headers...` e `test_expired_portal_session_is_rejected_with_no_store_headers`). |
| **Troca de tutor no mesmo navegador após logout** | `OtpLoginController::destroy()` revoga a sessão no banco, invalida a sessão PHP, apaga o cookie de 30 dias e emite flash `portal_logged_out=true`, acionando `sessionStorage.clear()` e `{ type: 'CLEAR_PRIVATE_STATE' }` no SW. Como `/` e `/loja` não são cacheados, o Tutor B nunca vê estado de sessão ou carrinho do Tutor A. | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_logout_triggers_pwa_cleanup_signal_revokes_access_and_isolates_user_switch_across_portal_and_public_home`) e `tests/Pwa/service-worker.test.mjs` (Teste 8). |
| **Armazenamento indevido no navegador (`localStorage` / `IndexedDB`)** | Nenhum token, código OTP, senha, dado pessoal ou dado clínico é salvo em `localStorage`, `sessionStorage` ou `IndexedDB`. O único dado em `localStorage` é o timestamp não sensível `ab_pwa_install_dismissed_at`. | Revisão de `public/js/pwa.js` e `public/sw.js`. |
| **Duplicidade de pagamentos ou agendamentos após queda de rede** | `sw.js` nunca intercepta métodos `POST`/`PUT`/`PATCH`/`DELETE`; `pwa.js` bloqueia envio offline com aviso explícito e não realiza fila/reenvio automático. | `tests/Pwa/service-worker.test.mjs` (Teste 6). |
