# Integrações Externas — Estado Honesto

| Integração | Estado |
|---|---|
| PIX / PSP real | **Não homologado.** Sem credenciais. Webhooks validados apenas por testes com HMAC simulado. |
| Mercado Pago | Não testado com conta real. |
| WhatsApp Cloud API (Meta) | **Não homologado.** Sem token/WABA; envio coberto por testes com provedor simulado. |
| Web Push / VAPID | **Não implementado** (nenhuma ocorrência no código). |
| NFS-e/NFC-e/NF-e | Fora do escopo desta etapa. |
| E-mail | `MAIL_MAILER=log` localmente; não testado com SMTP/MailerSend reais. |

Nenhuma chamada financeira ou de mensageria real foi executada.
