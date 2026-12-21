# 14 — Monitoramento e Incidentes

- **Logs da aplicação:** `storage/logs/laravel.log` (recomendar rotação diária com `LOG_CHANNEL=daily` e `LOG_DAILY_DAYS=14`).
- **Auditoria:** tabela `audit_logs` registra publicações clínicas, autenticações OTP, revogações de sessão e operações sensíveis (sem gravar senhas, tokens ou códigos).
- **Healthcheck:** endpoint leve `/pwa/health` (sem cache).
- **Falhas de fila/notificação:** monitorar `failed_jobs` e `notification_logs`.
- **Webhooks de pagamento:** monitorar `processed_payment_webhooks` e respostas 401/403 (indicativo de assinatura inválida/replay).
- **Resposta a incidentes:** revogar sessões em `/portal/conta` ou via banco (`tutor_portal_sessions`), desativar gateway/WhatsApp em caso de falha externa e acionar restauração conforme documento `16-plano-de-rollback.md`.
