# 16 — Plano de Rollback

1. Ativar modo de manutenção: `php artisan down`.
2. Reverter o código para a tag anterior estável (ex.: `v1.30.0` ou `v1.31.2`).
3. Reinstalar dependências da tag anterior (`composer install --no-dev --optimize-autoloader`).
4. **Banco de dados:**
   - Se necessário restaurar dados, utilizar **exclusivamente o backup pré-implantação** (nunca executar rollback destrutivo sem backup).
   - *Atenção:* a migration `2026_12_15_170000` mantém a política de privacidade clínica (`shared_with_tutor NOT NULL DEFAULT 0`) intencionalmente irreversível em `down()`.
5. Limpar e recriar caches (`php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache`).
6. Reiniciar workers (`php artisan queue:restart`) e executar `php artisan up`.
7. Validar integridade de login, agenda, exames PDF e financeiro.
