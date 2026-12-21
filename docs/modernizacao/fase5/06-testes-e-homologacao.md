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

### 1.3 Reconciliação Histórica e Evidências Reais de CI (GitHub Actions)

> **Esclarecimento sobre a evolução dos números de testes:**
> - **Run `#15`** (`13fb6d3`, `v1.0.0`, antes da correção de segurança de cache): `124` testes PHPUnit (`1.541` asserções) por job + `7` testes Node.js SW no job SQLite (`https://github.com/osmair36/vetessence/actions/runs/49923430051`).
> - **Commit `897eddba` (`v1.1.0`)**: adicionou `+1` teste PHPUnit (`+52` asserções) para rotas HTML públicas com CSRF/sessão e `+1` teste Node.js SW validando recusa de `/offline` caso contenha CSRF/`Set-Cookie`, elevando os totais para **`125` testes PHPUnit (`1.593` asserções)** por job e **`8` testes Node.js SW** (executados somente no job SQLite).

#### Execução A — Run `#16` (Commit técnico `897eddba6544df865c948aa03df1c4445989af98`)
- **URL do Run:** `https://github.com/osmair36/vetessence/actions/runs/49947726030`
- **Branch / Status / Duração / Anotações:** `feature/phase5-pwa` · `Success` · `3m 52s` · `0` anotações (`0` falhas, `0` erros, `0` avisos, `0` depreciações PHP 8.4)
- **Job 1 — `Testes (PHP 8.4 + SQLite)`** (`succeeded`, `51s`): `https://github.com/osmair36/vetessence/actions/runs/49947726030/job/153951539483`
  - Fase 1 (`15` arquivos): `OK (91 tests, 953 assertions)` (`21.790s`)
  - Fase 3 (`2` arquivos): `OK (21 tests, 208 assertions)` (`1.775s`)
  - Fase 4 (`1` arquivo): `OK (4 tests, 172 assertions)` (`1.266s`)
  - Fase 5 PHPUnit (`Phase5PwaTest.php`): `OK (9 tests, 260 assertions)` (`1.400s`)
  - **Subtotal PHPUnit (Job 1 SQLite):** `125` testes, `1.593` asserções (`0` falhas, `0` erros, `0` depreciações)
  - Fase 5 Node.js Service Worker (`node --test tests/Pwa/service-worker.test.mjs`): **`8 / 8 pass` (`0` fail)** (`709.12ms`)
- **Job 2 — `Testes (PHP 8.4 + MySQL 8.0 InnoDB)`** (`succeeded`, `3m 49s`): `https://github.com/osmair36/vetessence/actions/runs/49947726030/job/153951539022`
  - `Verify full migrations up/down compatibility on MySQL 8.0` (`35s`): `migrate:fresh` OK, `rollback --step=2` OK, re-`migrate` OK · `SQL_MODE=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` · `ENGINE=InnoDB`
  - Fase 1 (`15` arquivos): `OK (91 tests, 953 assertions)` (`1m 02s`)
  - Fase 3 (`2` arquivos): `OK (21 tests, 208 assertions)` (`29.986s`)
  - Fase 4 (`1` arquivo): `OK (4 tests, 172 assertions)` (`43.921s`)
  - Fase 5 PHPUnit (`Phase5PwaTest.php`): `OK (9 tests, 260 assertions)` (`33.495s`)
  - **Subtotal PHPUnit (Job 2 MySQL 8.0):** `125` testes, `1.593` asserções (`0` falhas, `0` erros, `0` depreciações)
  - **Testes Node.js SW no Job 2:** **Não executados neste job** (executam apenas no Job 1).

#### Execução B — Run `#17` (Commit documental `0900b0a7886346baa60992e0ad62a8930e17b727`)
- **URL do Run:** `https://github.com/osmair36/vetessence/actions/runs/49950182965`
- **Branch / Status / Duração / Anotações:** `feature/phase5-pwa` · `Success` · `3m 40s` · `0` anotações (`0` falhas, `0` erros, `0` avisos, `0` depreciações PHP 8.4)
- **Job 1 — `Testes (PHP 8.4 + SQLite)`** (`succeeded`, `49s`): `https://github.com/osmair36/vetessence/actions/runs/49950182965/job/153959829126`
  - Fase 1 (`15` arquivos): `OK (91 tests, 953 assertions)` (`20.808s`)
  - Fase 3 (`2` arquivos): `OK (21 tests, 208 assertions)` (`1.727s`)
  - Fase 4 (`1` arquivo): `OK (4 tests, 172 assertions)` (`1.255s`)
  - Fase 5 PHPUnit (`Phase5PwaTest.php`): `OK (9 tests, 260 assertions)` (`1.379s`)
  - **Subtotal PHPUnit (Job 1 SQLite):** `125` testes, `1.593` asserções (`0` falhas, `0` erros, `0` depreciações)
  - Fase 5 Node.js Service Worker (`node --test tests/Pwa/service-worker.test.mjs`): **`8 / 8 pass` (`0` fail)** (`579.98ms`)
- **Job 2 — `Testes (PHP 8.4 + MySQL 8.0 InnoDB)`** (`succeeded`, `3m 35s`): `https://github.com/osmair36/vetessence/actions/runs/49950182965/job/153959829474`
  - `Verify full migrations up/down compatibility on MySQL 8.0` (`37s`): `migrate:fresh` OK, `rollback --step=2` OK, re-`migrate` OK · `SQL_MODE=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` · `ENGINE=InnoDB`
  - Fase 1 (`15` arquivos): `OK (91 tests, 953 assertions)` (`1m 05.451s`)
  - Fase 3 (`2` arquivos): `OK (21 tests, 208 assertions)` (`30.977s`)
  - Fase 4 (`1` arquivo): `OK (4 tests, 172 assertions)` (`30.836s`)
  - Fase 5 PHPUnit (`Phase5PwaTest.php`): `OK (9 tests, 260 assertions)` (`31.216s`)
  - **Subtotal PHPUnit (Job 2 MySQL 8.0):** `125` testes, `1.593` asserções (`0` falhas, `0` erros, `0` depreciações)
  - **Testes Node.js SW no Job 2:** **Não executados neste job** (executam apenas no Job 1).

> **Observação de contagem sem duplicidade:** A suíte consolidada da base atual possui **`125` testes PHPUnit (`1.593` asserções)** (executados em ambos os bancos SQLite e MySQL 8.0 InnoDB, não somados entre jobs) e **`8` testes Node.js do Service Worker** (executados exclusivamente no Job 1).

---

## 2. Checklist Obrigatório de Homologação Operacional (Pendente — Não Concluído)

- [ ] Homologação em dispositivos físicos Android, iOS e desktop (Windows e macOS).
- [ ] Testes em ambiente real com **HTTPS** válido.
- [ ] Verificação prática de instalação, atualização de versão, modo offline, retorno da conexão, logout e troca de tutor no mesmo dispositivo.
- [ ] Avaliação e eventual substituição/compilação local das dependências externas de CDN do Portal (Tailwind Play CDN e Font Awesome CDN).
- [ ] Homologação real do provedor PIX externo (PSP) com credenciais reais.
- [ ] Homologação real da integração WhatsApp Cloud API (Meta) com credenciais e templates aprovados.
- [ ] Configuração e teste de notificações Push (Web Push) com credenciais **VAPID** e payload genérico sem dados clínicos.
- [ ] Homologação dedicada em **MariaDB** caso esse banco venha a ser adotado em produção.
