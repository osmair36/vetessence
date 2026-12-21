# Segurança e Privacidade

## Invariantes das Fases 1–6 verificados por testes (SQLite local e CI SQLite/MySQL)
Prontuários/exames privados por padrão (`shared_with_tutor NOT NULL DEFAULT 0`), isolamento entre tutores (IDOR), login do tutor somente por OTP, sessão persistente de 30 dias, webhooks PIX fail-closed com anti-replay, concorrência de horários, estoque idempotente, cache do Service Worker sem HTML de sessão.

## Auditoria de dependências (não corrigida nesta fase)
**`composer audit` (produção, `composer.lock`): 137 avisos em 20 pacotes — 2 críticos, 26 altos, 88 médios, 21 baixos.**
- Críticos: `laravel/framework` (instalado 13.9.0; aviso de bypass do guard de API por token, corrigido na 13.27.0) e `mtdowling/jmespath.php` (<2.9.1).
- Altos relevantes: `laravel/framework` (DoS JSON, validação numérica, CRLF em regra de e-mail), `guzzlehttp/guzzle`, `league/commonmark`, `symfony/http-foundation`, `http-kernel`, `mime`, `filesystem`.
- Não foi executado `composer update`: atualização ampla exige janela própria, testes de regressão e autorização.

**`npm audit --omit=dev`:** `moment` 2.29.2–2.30.1 (moderado, GHSA-4p3w-j4w9-5jqw) e `tinymce` 8.5.1–8.9.2 (alto, GHSA-mf2p-h6hf-fcwm); correção disponível via `npm audit fix`, não aplicada.

## Outros
- `.env` local usa `APP_DEBUG=true`: checklist de produção exige `APP_DEBUG=false`, `APP_ENV=production`.
- Web Push/VAPID: ausente do código.
- Revisão manual de logs e pentest não realizados.
