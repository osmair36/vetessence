# Autenticação OTP do Portal do Tutor (Fase 1)

## Visão geral da arquitetura

O Portal do Tutor utiliza autenticação exclusiva por **código OTP de 6 dígitos enviado via WhatsApp**, sem senha para tutores, com **sessão persistente de 30 dias absolutos** totalmente isolada da autenticação administrativa da equipe (`guard: web`).

### Componentes principais

- **Configuração centralizada:** `config/portal.php` (TTL do OTP, máximo de tentativas, cooldown de reenvio, rate limits independentes por telefone e IP, TTL absoluto da sessão de 30 dias, nome/flags do cookie e template padrão).
- **Serviços:**
  - `App\Services\Portal\TutorOtpService` — solicitação, normalização, verificação de duplicidade, envio real via provedor WhatsApp, validação atômica em transação e mascaramento seguro do número.
  - `App\Services\Portal\TutorSessionService` — emissão de tokens criptográficos (`random_bytes(32)`), hash SHA-256 no banco, cookie `HttpOnly`/`SameSite=Lax`/`Secure` em HTTPS, revogação individual/global e limpeza periódica.
  - `App\Services\Portal\TutorPortalAuditLogger` — registro em `audit_logs` de todos os eventos de autenticação sem gravar códigos OTP ou tokens em texto puro.
- **Middleware:** `App\Http\Middleware\RestoreTutorPortalSession` — restaura a sessão do tutor a partir do cookie persistente respeitando a expiração absoluta de 30 dias (sem prorrogação por atividade) e revoga a sessão `web` caso haja troca de perfil.
- **Policies base:** `PetPolicy`, `AppointmentPolicy`, `InvoicePolicy` e `MedicalRecordPolicy` registradas em `AuthServiceProvider` para proteção por propriedade do tutor.
- **Manutenção automática:** Comando `php artisan portal:prune-auth` agendado diariamente às 04:00 em `App\Console\Kernel`.

## Configuração antes da ativação em produção

1. Configure um provedor WhatsApp em **Configurações > Notificações (aba WhatsApp)**.
2. Para **WhatsApp Cloud API (Meta)**:
   - Ative **Usar Modelos Oficiais Aprovados (Templates)**;
   - Informe o nome do template de autenticação aprovado no campo **Template de Autenticação OTP (Portal do Tutor)** (`whatsapp_otp_template`, padrão `tutor_login_otp`);
   - O slot `tutor_login_otp` (categoria `AUTHENTICATION`) também está disponível no catálogo de exportação de modelos do `MetaWhatsAppTemplateService`.
3. Em produção, publique o portal exclusivamente por **HTTPS** e configure `SESSION_SECURE_COOKIE=true`.
4. Faça backup do banco SQLite e execute `php artisan migrate --force` (executa as migrations aditivas `tutor_login_codes`, `tutor_portal_sessions` e os índices `phone_normalized`/`phone_secondary_normalized` com backfill automático).

> Se a Cloud API estiver selecionada sem o modo de templates habilitado, o sistema **não** tenta envio em texto livre fora da janela de 24h: invalida o código gerado, registra `portal_otp_send_failed` na auditoria e exibe uma mensagem segura ao tutor.

## Política de segurança aplicada

- **OTP:** 6 dígitos aleatórios (`random_int`), validade de 5 minutos, uso único com **consumo atômico em transação SQL**, hash `bcrypt` armazenado no banco e invalidação automática de códigos anteriores do mesmo tutor.
- **Força bruta e abuso:** Rate limiting independente por **telefone normalizado** (padrão 3/60s na solicitação, 5 na validação) e por **IP** (padrão 10/60s na solicitação, 20 na validação), intervalo mínimo de reenvio de 60 segundos e invalidação/bloqueio temporário após 5 tentativas incorretas.
- **Anti-enumeração e unicidade:** Resposta pública genérica para telefones inexistentes ou duplicados; números compartilhados por mais de um tutor nunca autenticam automaticamente.
- **Normalização real de telefones:** Índices `phone_normalized` e `phone_secondary_normalized` mantidos automaticamente pelo `Tutor` garantem correspondência exata com números cadastrados com ou sem máscara brasileira (ex.: `(44) 99910-2641`).
- **Sessão persistente de 30 dias absolutos:** Token de 256 bits (`bin2hex(random_bytes(32))`), somente hash SHA-256 persistido, `HttpOnly`, `SameSite=Lax`, `Secure` em HTTPS, `expires_at` nunca estendido por atividade, revogação imediata no logout e suporte a revogação global (`revokeAllForTutor`).
- **Isolamento estrito:** Tutores não podem logar por e-mail/senha em `/login`; funcionários mantêm login por senha; sessões de `web` e `tutor` nunca coexistem no mesmo navegador.

## Checklist de validação

- Executar `php artisan migrate --force`.
- Executar `vendor/bin/phpunit tests/Feature/Modules/PortalAuthTest.php`.
- Confirmar aprovação do template `AUTHENTICATION` (`tutor_login_otp`) na conta Meta WABA da clínica e validar o recebimento em aparelho físico.
- Confirmar acesso via HTTPS com `SESSION_SECURE_COOKIE=true`.
