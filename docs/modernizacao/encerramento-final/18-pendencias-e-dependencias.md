# 18 — Pendências e Dependências Externas

| ID | Dependência | Impacto | Ação necessária | Responsável |
|---|---|---|---|---|
| D1 | Credenciais sandbox/produção **PIX PSP / Mercado Pago** | Impede homologação financeira real | Fornecer credenciais e executar testes de cobrança/webhook/estorno | Clínica / Financeiro |
| D2 | Token e WABA **WhatsApp Cloud API (Meta)** | Impede homologação real de envio OTP e avisos | Configurar em *Configurações → Notificações* e validar entrega | Clínica / TI |
| D3 | Domínio **HTTPS** e servidor de produção | Impede instalação PWA real e medição de campo | Provisionar servidor/certificado TLS e executar checklist doc 13 | Infraestrutura |
| D4 | Dispositivos físicos Android/iOS/Desktop + leitores de tela | Impede certificação manual completa WCAG/PWA | Executar roteiro manual em aparelhos reais | QA / Clínica |
| D5 | **Web Push / VAPID** | Recurso não disponível nesta versão | Decidir se entra em roadmap futuro (notificações operam via WhatsApp/e-mail/portal) | Produto |
| D6 | **Backup MySQL** (`mysqldump` + restore) | Não validado em servidor MySQL | Executar drill de restore em homologação MySQL | Infraestrutura |
| D7 | **MariaDB** | Não validado | Validar se vier a ser exigido em produção | Infraestrutura |
| D8 | `laravel-mix` (`devDependencies` npm) | Avisos indiretos apenas em build | Planejar migração futura de Mix para Vite | Engenharia |
| D9 | Branch protection em `main` | Depende de permissão admin no GitHub | Configurar conforme documento `12-ci-e-regressao.md` | Administrador do repo |
