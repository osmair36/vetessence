# Segurança e Privacidade da PWA — Fase 5

- **Prioridade máxima:** Segurança clínica, financeira e de sessão sempre prevalece sobre conveniência offline.

---

## 1. Garantias Preservadas (Sem Alteração de Regras de Negócio)

- **Autenticação de Tutores:** Exclusivamente OTP via WhatsApp cadastrado (zero senha para tutores).
- **Sessão do Tutor:** Persistência absoluta de **30 dias** no servidor (`TutorPortalSession`) inalterada; a PWA não armazena tokens nem cria bypass de expiração.
- **Autenticação da Equipe / Admin:** Fluxo tradicional por e-mail e senha preservado e isolado.
- **Privacidade Clínica:** `shared_with_tutor` (`NOT NULL DEFAULT false`) e isolamento rigoroso por tutor e filial permanecem intactos.
- **Pagamentos, PIX, Webhooks e WhatsApp:** Nenhuma regra de negócio alterada.

---

## 2. Proteções Específicas da Camada PWA

| Risco | Mitigação Implementada | Evidência de Teste |
|---|---|---|
| **Vazamento de dados clínicos/pessoais no Cache Storage** | Blacklist explícita em `public/sw.js` (`/portal*`, `/api*`, `/admin*`, `/loja/carrinho*`, `/r/*`) + recusa de headers `no-store`/`private`/`attachment`. | `tests/Pwa/service-worker.test.mjs` (Testes 2, 4 e 7). |
| **Cache residual de navegador/proxy em rotas privadas ou redirecionamentos de sessão expirada** | Middleware global `PortalNoStoreHeaders` (`app/Http/Kernel.php`) aplicando `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`, `Pragma: no-cache`, `Expires: 0` em `/portal/*` e `/loja/carrinho*`. | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_all_portal_routes_emit_strict_no_store_private_headers...` e `test_expired_portal_session_is_rejected_with_no_store_headers`). |
| **Troca de tutor no mesmo dispositivo após logout** | `OtpLoginController::destroy()` revoga a sessão no banco, invalida a sessão PHP, apaga o cookie de 30 dias e emite flash `portal_logged_out=true`, renderizando `data-portal-logged-out="1"` em `/portal/login`; `pwa.js` executa `sessionStorage.clear()` e envia `CLEAR_PRIVATE_STATE` ao Service Worker. | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_logout_triggers_pwa_cleanup_signal...`) e `tests/Pwa/service-worker.test.mjs` (Teste 5). |
| **Exposição de dados privados na página `/offline`** | `PwaController::offline()` não consulta tutor autenticado, pets ou registros clínicos; serve HTML estático público mesmo quando acessada por usuário autenticado. | `tests/Feature/Pwa/Phase5PwaTest.php` (`test_offline_page_is_public_static...`). |
| **Armazenamento indevido no navegador (`localStorage` / `IndexedDB`)** | Nenhum token, código OTP, senha, dado pessoal ou dado clínico é salvo em `localStorage`, `sessionStorage` ou `IndexedDB`. O único valor gravado em `localStorage` é o timestamp não sensível `ab_pwa_install_dismissed_at` (controle de 14 dias do convite de instalação). | Revisão de `public/js/pwa.js` e `public/sw.js`. |
| **Duplicidade de pagamentos ou agendamentos após queda de rede** | `sw.js` nunca intercepta métodos `POST`/`PUT`/`PATCH`/`DELETE`; `pwa.js` bloqueia envio offline com aviso explícito e não realiza fila/reenvio automático. | `tests/Pwa/service-worker.test.mjs` (Teste 3) e revisão de `public/js/pwa.js`. |
