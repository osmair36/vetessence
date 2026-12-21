# 09 — Pagamentos (PIX) e WhatsApp / OTP

| Integração | Testes automatizados | Homologação real/sandbox |
|---|---|---|
| PIX Dinâmico (PSP externo) | APROVADO (`PaymentServiceTest`, `OnlineOrdersEndToEndTest`, `PortalSecurityDeepVerificationTest`: HMAC, timestamp, anti-replay, retry transacional) | **BLOQUEADO POR DEPENDÊNCIA EXTERNA** (sem credenciais do PSP) |
| Mercado Pago | APROVADO (checkout e rejeição de webhook não autenticado) | **BLOQUEADO POR DEPENDÊNCIA EXTERNA** (sem credenciais sandbox/produção) |
| WhatsApp Cloud API (Meta) | APROVADO (`PortalAuthTest`, `OnlineOrdersEndToEndTest`: OTP, opt-in, falhas do provedor) | **BLOQUEADO POR DEPENDÊNCIA EXTERNA** (sem token/WABA) |
| E-mail (SMTP / MailerSend) | APROVADO com driver de teste | **BLOQUEADO POR DEPENDÊNCIA EXTERNA** (local usa `MAIL_MAILER=log`) |

Nenhuma cobrança financeira real nem envio de mensagem em massa foi realizado.
