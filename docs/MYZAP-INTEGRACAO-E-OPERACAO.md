# MyZap 2.0 Integrado ao Amigo Bicho — Guia Técnico, Operação e Validação

## 1. Arquitetura e Isolamento
- **Fluxo:** `Amigo Bicho (Laravel 13 / PHP 8.4)` → `HTTP 127.0.0.1:3333` → `MyZap 2.0 (Node.js v24.24.0 LTS)` → `WPPConnect 2.4.8` → `Chrome for Testing 159.0.8154.112` → `WhatsApp`.
- **Isolamento total por instalação:**
  - Diretório exclusivo: `{app}\myzap\` (`runtime\node`, `runtime\browser`, `node_modules`, `tokens`, `logs`, `staging`, `files-received`).
  - Segredos exclusivos gerados localmente via CSPRNG na primeira inicialização (`myzap\scripts\gerar-env.js`): `TOKEN` (48 hex), `SESSION_KEY` (48 hex) e `SESSION_NAME=AmigoBicho_<8_hex>`.
  - Nenhum arquivo `.env`, sessão (`tokens/`), QR Code ou log é empacotado no instalador ou versionado no Git.
  - Nenhum vínculo, acesso ou compartilhamento com instalações externas (como Helpdesk).
- **Segurança de rede e mídia:**
  - Bind estrito em `127.0.0.1` + validação de `req.socket.remoteAddress` (`127.0.0.1`, `::1`, `::ffff:127.0.0.1`). A porta `3333` nunca é exposta na rede local nem chamada diretamente pelo navegador.
  - Todas as rotas protegidas (`/session/*`, `/shutdown` e rotas de envio) exigem **ambos** `apitoken` e `sessionkey` validados com `crypto.timingSafeEqual`.
  - `GET /health` retorna apenas estado mínimo sem segredos ou QR Code.
  - `logQR: false` permanente; QR Code temporário é limpo automaticamente ao conectar ou após expiração (90s) e nunca é gravado em log nem enviado via webhook.
  - `myzap/lib/media-guard.js` + `MyZapClient::enviarArquivo()` bloqueiam URLs remotas arbitrárias (anti-SSRF) e path traversal: anexos locais são copiados para `myzap/staging/`, validados por extensão/tamanho (limite 16 MB), enviados e removidos no bloco `finally`.
  - `WEBHOOK_URL` permanece vazio por padrão (nenhuma porta pública exposta).

## 2. Empacotamento Offline (Sem Dependências Externas em Execução)
- **Node.js portátil:** `v24.24.0` LTS (`win-x64`), validado por SHA-256 oficial (`SHASUMS256.txt`).
- **Dependências npm de produção:** `263` pacotes instalados via `npm ci --omit=dev` (com remoção de `url-exists`/`async-get-file`), `npm ls --depth=0 --omit=dev` limpo e `npm audit --omit=dev` com **0 vulnerabilidades**.
- **Navegador empacotado:** Chrome for Testing `159.0.8154.112` (`win64`) em `myzap\runtime\browser\chrome-win64\chrome.exe`, com verificação SHA-256 (`15213AFBF51B58D415731AD42D53FAC7E2151B534C4325C2B14C5899E9CA9F31`).
- **Validação obrigatória pré-build:** `myzap\verificar-build.ps1` e `installer\build-installer.ps1` falham imediatamente caso falte qualquer runtime, dependência, ou caso existam segredos/sessões/logs na árvore de build.

## 3. Instalação, Atualização, Backup e Recuperação
- **Instalação nova (Windows 10/11):**
  1. Execute `AmigoBicho-Instalador-v1.39.0.exe` como administrador no computador servidor.
  2. O instalador copia PHP 8.4 portátil, Laravel + `vendor`, MyZap 2.0 + Node LTS + `node_modules` + Chrome for Testing.
  3. `installer\instalar.bat` aplica permissões graváveis apenas nas pastas de dados (`database`, `storage`, `bootstrap\cache`, `myzap\tokens`, `myzap\logs`, `myzap\staging`, `myzap\files-received`), gera `myzap\.env` exclusivo com CSPRNG e define `notification_whatsapp_provider = myzap` quando não houver provedor prévio.
  4. `iniciar.bat` sobe o MyZap antes do Laravel, aguarda `127.0.0.1:3333/health` (até 15s) e inicia o servidor web na porta única `8181`.
  5. Para parear o WhatsApp: clique no botão vermelho **Status da Conexão — Desconectado** na barra superior (à esquerda do sino **Lembretes**) → abre `/configuracoes/notificacoes?tab=whatsapp` → clique em **Conectar WhatsApp** e leia o QR Code no celular da clínica.
- **Terminais em rede:** apenas o servidor Windows executa o MyZap; os terminais acessam o Amigo Bicho via navegador em `http://<IP-DO-SERVIDOR>:8181`.
- **Atualização:** execute o novo instalador sobre a mesma pasta. `database\database.sqlite`, `.env`, `myzap\.env` e `myzap\tokens\` são preservados automaticamente, com backup automático pré-migração em `storage\app\backups\`.
- **Encerramento e Desinstalação:** `parar.bat` e o desinstalador encerram exclusivamente os PIDs registrados pelo Amigo Bicho (`storage\logs\server.pid`, `myzap\logs\myzap.pid`, `myzap\logs\supervisor.pid`) — nunca utilizam `taskkill /IM php.exe` ou `node.exe`. Na desinstalação interativa, o usuário escolhe se deseja preservar (padrão) ou remover os dados locais.
- **Backup e Recuperação:** faça cópia periódica de `database\database.sqlite` e `storage\app\`. Em caso de troca de máquina, restaure o banco e gere uma nova sessão WhatsApp (nunca copie `myzap\tokens\` ou `myzap\.env` entre clientes diferentes).
