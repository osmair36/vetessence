# Testes, Validação e Plano de Homologação — Fase 5

---

## 1. Cobertura de Testes Automatizados

### 1.1 PHPUnit — `tests/Feature/Pwa/Phase5PwaTest.php` (`8` testes)
Executado automaticamente no GitHub Actions em **SQLite em memória** e **MySQL 8.0 InnoDB Strict Mode**:
1. Validade integral do `manifest.webmanifest`, metadados obrigatórios, existência física e dimensões PNG reais (via `getimagesize`) dos 10 ícones (`72`–`512`, incluindo `maskable` `192`/`512`) e `apple-touch-icon.png` (`180x180`).
2. Existência de `public/sw.js`, `public/js/pwa.js`, `public/css/pwa.css` e integração nos layouts público e do Portal (`manifest.webmanifest`, `apple-touch-icon.png`, skip-link).
3. Página `/offline` pública, estática, zero-CDN, acessível e comprovadamente livre de dados de tutor, pet ou exame — inclusive quando acessada autenticado.
4. Página `/instalar-app` honesta quanto a plataformas (`#pwa-install-native-btn` oculto por padrão, instruções manuais iOS Safari, aviso explícito de privacidade offline).
5. Endpoint `/pwa/health` retornando JSON leve com `Cache-Control: no-store`.
6. Headers rigorosos `Cache-Control: no-store, private` e `Pragma: no-cache` em 15 rotas do Portal do Tutor.
7. Fluxo completo de logout (`POST /portal/logout`), emissão do sinal client-side `data-portal-logged-out="1"`, bloqueio pós-logout e isolamento total na troca de tutor no mesmo dispositivo.
8. Rejeição de sessão expirada (`TutorPortalSession`) com headers `no-store`.

### 1.2 Testes Executáveis do Service Worker — `tests/Pwa/service-worker.test.mjs` (`7` testes em Node.js)
Executa o código real de `public/sw.js` em sandbox `vm` com APIs `caches`, `fetch`, `Request`, `Response` e `self`:
1. Precache de estáticos públicos no `install` (sem `skipWaiting` automático) e limpeza exclusiva de caches `ab-pwa-*` antigos no `activate`, preservando caches não relacionados.
2. Bloqueio absoluto de cache para 15 rotas privadas/clínicas/financeiras/auth/API (`/portal/*`, `/loja/carrinho`, `/api/*`, `/admin`, `/login`, `/r/*`), mesmo se headers fossem permissivos.
3. Bypass total para mutações `POST`, `PUT`, `PATCH`, `DELETE`.
4. Fallback estrito para `/offline` estático em navegação offline para rota privada (`/portal/exams`).
5. Estratégia Network-First com fallback offline em página pública `/` e purga de `ab-pwa-public-*` ao receber `CLEAR_PRIVATE_STATE` no logout.
6. Atualização controlada (`SKIP_WAITING`) acionada apenas mediante mensagem explícita.
7. Recusa de armazenamento de respostas com `no-store`, `private` ou `Content-Disposition: attachment`.

### 1.3 Regressão Completa das Fases Anteriores
- **Fase 1 (15 arquivos):** `91` testes, `953` asserções (SQLite + MySQL 8.0 InnoDB).
- **Fase 3 (2 arquivos):** `21` testes, `208` asserções (SQLite + MySQL 8.0 InnoDB).
- **Fase 4 (1 arquivo):** `4` testes, `164` asserções (SQLite + MySQL 8.0 InnoDB).

---

## 2. Evidências Visuais (Capturas Reais Desktop 1440px e Mobile 500px)

- `docs/modernizacao/fase5/screenshots/01-pwa-offline-desktop.png`
- `docs/modernizacao/fase5/screenshots/02-pwa-instalar-desktop.png`
- `docs/modernizacao/fase5/screenshots/03-pwa-offline-mobile.png`
- `docs/modernizacao/fase5/screenshots/04-pwa-instalar-mobile.png`

---

## 3. Checklist Obrigatório de Homologação Manual (Pendente de Ambiente HTTPS + Dispositivos Reais)

- [ ] Testar instalação via `beforeinstallprompt` em Android Chrome físico (HTTPS).
- [ ] Testar instalação manual (*Adicionar à Tela de Início*) e ícone `180x180` em iPhone Safari físico (HTTPS).
- [ ] Testar instalação em janela standalone no Windows Edge/Chrome e macOS Chrome/Safari.
- [ ] Executar modo avião no dispositivo real: abrir `/`, tentar acessar `/portal/dashboard` (deve cair em `/offline`), reconectar e confirmar retorno sem reenvio automático.
- [ ] Testar login Tutor A → logout → login Tutor B no mesmo celular e validar no DevTools Application/Cache Storage ausência total de dados do Tutor A.
- [ ] Medir Lighthouse PWA / Performance / Accessibility em servidor HTTPS real.
