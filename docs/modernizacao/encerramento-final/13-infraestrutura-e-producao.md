# 13 — Infraestrutura e Produção

Requisitos mínimos para publicação pública (fora da rede local):
- **Runtime:** PHP `8.4` (extensões `pdo_mysql`/`pdo_sqlite`, `mbstring`, `gd`, `bcmath`, `intl`, `xml`, `zip`, `ctype`, `fileinfo`, `openssl`, `curl`), Composer 2, Node 20+.
- **Servidor web:** Nginx ou Apache com **HTTPS válido (TLS 1.2+)** apontando exclusivamente para `public/`.
- **Variáveis de ambiente obrigatórias:**
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `APP_KEY=` (gerado com `php artisan key:generate`)
  - `DEMO_MODE=false`
  - `DB_CONNECTION=mysql` + `DB_STRICT_MODE=true` (se MySQL 8.0 InnoDB)
  - `SESSION_SECURE_COOKIE=true`
  - Credenciais reais de WhatsApp Cloud API, PSP PIX / Mercado Pago e e-mail.
- **Processos em segundo plano:** worker de fila (`php artisan queue:work`) e scheduler (`php artisan schedule:run` a cada minuto).
- **Permissões:** `storage/` e `bootstrap/cache/` graváveis pelo usuário do servidor web; `storage/app/private/` e `storage/app/backups/` fora de `public/`.
- **Primeiro administrador:** executar `php artisan app:create-super-admin` (nunca criar senha padrão).
