# Testes, Validação e Plano de Homologação — Fase 5 (Revisão v1.1.0)

---

## 1. Cobertura de Testes Automatizados

### 1.1 PHPUnit — `tests/Feature/Pwa/Phase5PwaTest.php` (`9` testes)
Executado automaticamente no GitHub Actions em **SQLite em memória** e **MySQL 8.0 InnoDB Strict Mode**:
1. Validade integral do `manifest.webmanifest`, metadados obrigatórios, existência física e dimensões PNG reais dos 10 ícones (`72`–`512`, incluindo `maskable` `192`/`512`) e `apple-touch-icon.png` (`180x180`).
2. Presença de `public/sw.js` (`v1.1.0`, sem `PUBLIC_CACHE`, com proteção contra `csrf-token` e `text/html`), `public/js/pwa.js`, `public/css/pwa.css` e integração nos layouts público e do Portal.
3. **Visitante anônimo e Tutor autenticado em `/`, `/loja`, `/loja/produto/{id}` e `/instalar-app`:** comprova presença de CSRF/estado personalizado (`Meu Portal`, contagem de carrinho) e obrigatoriedade de `Cache-Control: no-store, private` + `Pragma: no-cache` em todas essas respostas.
4. **Página `/offline` stateless:** comprova `200 OK`, `Cache-Control: public`, ausência de `Set-Cookie`, ausência de `csrf-token`/`_token`, ausência de dados de tutor, pet, carrinho ou exames — inclusive quando acessada por tutor autenticado.
5. Página `/instalar-app` com orientação honesta por plataforma (`#pwa-install-native-btn` oculto por padrão, instruções manuais iOS Safari) e headers `no-store, private`.
6. Endpoint `/pwa/health` retornando JSON leve (`v1.1.0`) com `Cache-Control: no-store`.
7. Headers rigorosos `Cache-Control: no-store, private` e `Pragma: no-cache` em 15 rotas do Portal do Tutor.
8. **Logout e troca de tutor no mesmo navegador (Portal e `/`):** Tutor A autenticado com item no carrinho acessa `/` e `/portal/dashboard` → realiza `POST /portal/logout` → `/portal/login` emite `data-portal-logged-out="1"` → `/` não exibe mais `"Meu Portal"` nem carrinho do Tutor A → Tutor B autenticado não herda dados nem carrinho do Tutor A.
9. Rejeição de sessão expirada (`TutorPortalSession`) com headers `no-store`.

### 1.2 Testes Executáveis do Service Worker — `tests/Pwa/service-worker.test.mjs` (`8` testes em Node.js)
Executa o código real de `public/sw.js` em sandbox `vm` e inspeciona **efetivamente o conteúdo gravado no Cache Storage**:
1. `install` faz precache apenas de estáticos públicos e `/offline` (jamais `/`, `/loja` ou `/instalar-app`, e sem `skipWaiting` automático); `activate` expurga caches legados `ab-pwa-static-v1.0.0` e `ab-pwa-public-v1.0.0` preservando caches externos.
2. Navegação por 18 rotas HTML (`/`, `/loja`, `/loja/produto/1`, `/loja/carrinho`, `/instalar-app`, `/portal/*`, `/admin`, `/login`, `/r/*`) contendo `csrf-token`, `Meu Portal` e `Ver Carrinho (3)` resulta em **0 entradas** no Cache Storage (mesmo se headers fossem permissivos).
3. Até `/offline` é **recusado** do cache se sua resposta contiver `csrf-token`, `_token` ou `Set-Cookie` (`0` entradas gravadas).
4. Recursos estáticos públicos (`/css/*`, `/js/*`, `/img/*`, `/manifest.webmanifest`) são armazenados em `ab-pwa-static-v1.1.0` e servidos cache-first.
5. Respostas com `no-store`, `private`, `no-cache`, `Set-Cookie`, `Content-Disposition: attachment` ou `Content-Type: text/html` nunca são armazenadas, mesmo sob `/css/*` (`0` entradas gravadas).
6. Métodos `POST`, `PUT`, `PATCH` e `DELETE` passam direto sem interceptação ou cache (`0` entradas gravadas).
7. Navegação offline para `/portal/dashboard`, `/portal/exams`, `/`, `/loja` e `/offline` retorna **exclusivamente** a página estática pública `/offline`.
8. `CLEAR_PRIVATE_STATE` expurga caches não-estáticos `ab-pwa-*` no logout e `SKIP_WAITING` só é acionado mediante mensagem explícita.

### 1.3 Regressão Completa das Fases Anteriores
- **Fase 1 (15 arquivos):** `91` testes, `953` asserções (SQLite + MySQL 8.0 InnoDB).
- **Fase 3 (2 arquivos):** `21` testes, `208` asserções (SQLite + MySQL 8.0 InnoDB).
- **Fase 4 (1 arquivo):** `4` testes, `172` asserções (SQLite + MySQL 8.0 InnoDB).

---

## 2. Checklist Obrigatório de Homologação Manual (Pendente de Ambiente HTTPS + Dispositivos Reais)

- [ ] Testar instalação via `beforeinstallprompt` em Android Chrome físico (HTTPS).
- [ ] Testar instalação manual (*Adicionar à Tela de Início*) e ícone `180x180` em iPhone Safari físico (HTTPS).
- [ ] Testar instalação em janela standalone no Windows Edge/Chrome e macOS Chrome/Safari.
- [ ] Executar modo avião no dispositivo real: confirmar que `/offline` carrega instantaneamente com estilos e ícones locais, que nenhuma página com sessão/CSRF é servida offline e que a reconexão não reenvia operações.
- [ ] Testar login Tutor A → visitar `/` e `/portal/dashboard` → logout → login Tutor B no mesmo celular e validar no DevTools Application/Cache Storage ausência total de HTML de sessão ou dados do Tutor A.
- [ ] Medir Lighthouse PWA / Performance / Accessibility em servidor HTTPS real.
