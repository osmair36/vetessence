# 15 — Plano de Implantação

1. **Pré-implantação:** backup completo do banco e de `storage/app/private/exam-attachments`; confirmar `APP_ENV=production`, `APP_DEBUG=false`, `DEMO_MODE=false`.
2. **Janela de manutenção:** `php artisan down`.
3. **Código e dependências:** checkout da tag aprovada → `composer install --no-dev --optimize-autoloader` → `npm ci` → `npm run build:portal`.
4. **Banco de dados:** `php artisan migrate --force` (seed operacional sem usuários demo: `php artisan db:seed --force`). Em instalação nova, criar o primeiro admin com `php artisan app:create-super-admin`.
5. **Caches:** `php artisan config:cache`, `route:cache`, `view:cache`, `queue:restart`.
6. **Saída de manutenção:** `php artisan up`.
7. **Verificação pós-deploy:** testar `/`, `/loja`, `/portal/login`, `/pwa/health`, `/login`, headers `no-store`, webhook sandbox e backup diário.

*(No Windows local, o instalador `AmigoBicho-Instalador-v1.32.0.exe` automatiza cópia, PHP 8.4 portátil, permissões e preservação de `database.sqlite`/`.env` via `onlyifdoesntexist`.)*
