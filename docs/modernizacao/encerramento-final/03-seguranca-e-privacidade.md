# 03 — Segurança e Privacidade (incluindo LGPD)

## Correção crítica realizada (§3)
- `config/demo.php`: `enabled` e `accounts` retornam `false` / `[]` em `APP_ENV=production` ou quando `DEMO_MODE` não é `true`. Nenhuma senha padrão `'password'` ou `'super123'` permanece no código.
- `database/seeders/DemoUserSeeder.php`: exclusivo para ambiente não produtivo com `DEMO_MODE=true`; usa `firstOrCreate` (nunca redefine senhas existentes); gera senha aleatória de 24 caracteres se `DEMO_USER_PASSWORD` estiver vazia.
- `database/seeders/UserSeeder.php` e `DatabaseSeeder.php`: bloqueiam criação de usuários demonstrativos em produção e não sobrescrevem credenciais.
- `app/Console/Commands/CreateSuperAdminCommand.php`: comando `php artisan app:create-super-admin` com senha oculta (mín. 12 caracteres) ou `--generate` (CSPRNG 24 caracteres), atribuição do papel `super-admin` e recusa em sobrescrever contas existentes.
- Coberto por `tests/Feature/Security/AdminAccountSecurityTest.php` (6 testes, 23 asserções, OK).

## Invariantes preservadas (§8.1)
- Tutores: autenticação exclusiva por OTP WhatsApp; sessão absoluta de 30 dias.
- Equipe: e-mail e senha; bloqueio de tutor na API `/api/v1/login`.
- Privacidade clínica: `shared_with_tutor NOT NULL DEFAULT 0` em prontuários, receitas, certificados, exames legados e `pet_exam_results`.
- Downloads de exames PDF: streaming autorizado, isolamento entre tutores e unidades.
- Webhooks PIX: fail-closed, HMAC, timestamp, anti-replay transacional (`processed_payment_webhooks`).
- Concorrência: `slot_lock_key` + lock transacional em agendamentos e reservas online.
- Service Worker: sem cache de HTML de sessão/CSRF/dados clínicos.

## LGPD (§8.2)
- Minimização: mensagens externas e offline não expõem prontuários nem dados financeiros.
- Consentimento: opt-in explícito de WhatsApp (`whatsapp_opt_in`) respeitado em notificações.
- Auditoria: `audit_logs` registra publicações clínicas e eventos de sessão OTP sem armazenar tokens/códigos em texto puro.
- *Nota:* revisão jurídica formal de Política de Privacidade e Termos de Uso não foi executada (depende de responsável jurídico da clínica).
