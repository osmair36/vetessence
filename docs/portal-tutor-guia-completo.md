# Portal do Tutor — Guia Técnico, Operacional e de Uso (Amigo Bicho / VetEssence)

Este documento consolida a arquitetura, os controles de segurança/LGPD, a operação administrativa e o uso pelo tutor de todas as **7 fases** do **Portal do Tutor** integrado ao sistema **Amigo Bicho / VetEssence**.

---

## 1. Visão Geral da Arquitetura (7 Fases)

| Fase | Escopo Entregue | Principais Serviços / Controllers / Tabelas |
|---|---|---|
| **Fase 1** | Autenticação exclusiva via OTP no WhatsApp, sessão persistente absoluta de 30 dias, isolamento estrito entre guards `web` e `tutor`, rate limiting, auditoria e Policies base | `TutorOtpService`, `TutorSessionService`, `TutorPortalAuditLogger`, `OtpLoginController`, `RestoreTutorPortalSession`, `config/portal.php`, `tutor_login_codes`, `tutor_portal_sessions` |
| **Fase 2** | "Meus Pets" — listagem, ficha, cadastro pelo tutor com detecção de duplicidade e fila de revisão pela clínica, edição controlada (campos clínicos protegidos), fotos privadas autenticadas e visualização de co-tutores | `PortalPetService`, `PortalPetPhotoService`, `Portal\PetController`, disco `private_pet_photos`, campos `created_via_portal`/`portal_review_status` em `pets` |
| **Fase 3** | Saúde, prontuário eletrônico somente leitura, carteira de vacinação e preventivos (em dia / próximas / atrasadas), visualização/download seguro de PDFs de exames liberados e central de documentos (receitas e certificados sanitários) | `PortalHealthService`, `Portal\{Document,Exam,MedicalRecord,Prescription,Vaccination}Controller`, `shared_with_tutor` em registros clínicos e exames |
| **Fase 4** | Agendamentos e consultas integrados à agenda real (`Appointment`, `VetAvailabilityService`, `OnlineSlotReservation`), confirmação de presença, reagendamento e cancelamento com prazos configuráveis | `PortalAppointmentService`, `Portal\{Appointment,VetAvailability}Controller`, campos `portal_confirmed_at`/`cancelled_by_tutor_at` |
| **Fase 5** | Loja virtual autenticada, carrinho misto persistente (produtos + serviços), checkout unificado reutilizando `OnlineOrderService` (reserva de 30 min, PIX, retirada/entrega com conferência manual) e "Meus Pedidos" | `PortalCartService`, `Portal\{Store,Order}Controller`, `portal_cart_items`, integração direta com `online_orders` e `invoices` |
| **Fase 6** | Central de notificações internas no portal, badge de não lidas, preferências granulares LGPD (`whatsapp_opt_in`, e-mail e categorias) e gatilhos automáticos de eventos | `PortalNotificationService`, `Portal\NotificationController`, `tutor_notifications`, `TutorNotificationPolicy` |
| **Fase 7** | Dashboard definitivo unificado, "Minha Conta e Segurança" (perfil/endereço, sessões ativas com revogação individual/global e troca segura de WhatsApp com OTP), navegação desktop/mobile consolidada e higienização de legado | `PortalAccountService`, `Portal\{Dashboard,Account}Controller`, `resources/views/portal/layouts/app.blade.php` |

---

## 2. Segurança, Isolamento e LGPD

1. **Separação estrita de ambientes:**
   - Equipe administrativa autentica exclusivamente no guard `web` (`App\Models\User`) por e-mail/senha.
   - Tutores autenticam exclusivamente no guard `tutor` (`App\Models\Tutor`) por código OTP de 6 dígitos enviado via WhatsApp. Controllers e views legados de senha do portal foram removidos.
2. **Hardening do OTP e da Sessão:**
   - Códigos OTP expiram em 5 minutos (`config/portal.php`), são armazenados apenas como hash bcrypt, consumidos atomicamente via SQL (`WHERE consumed_at IS NULL`) e nunca registrados em logs.
   - Sessões persistentes usam token criptográfico de 256 bits (`random_bytes(32)`), armazenam apenas SHA-256 no banco, utilizam cookie `HttpOnly` + `SameSite=Lax` + `Secure` em HTTPS e expiram de forma **absoluta** em 30 dias (sem renovação silenciosa).
   - A troca de WhatsApp em **Minha Conta (`/portal/conta`)** exige OTP enviado ao **novo número** com domínio de hash separado (`phone_change:`), bloqueia números vinculados a outro tutor e revoga imediatamente todas as sessões anteriores.
3. **Autorização por Propriedade (Policies):**
   - Todas as entidades expostas no portal (`Pet`, `Appointment`, `Invoice`, `MedicalRecord`, `Prescription`, `HealthCertificate`, `PetExamResult`, `PetExamAttachment`, `OnlineOrder`, `TutorNotification`, `TutorPortalSession`) validam posse do tutor autenticado.
4. **Armazenamento Privado e Backup:**
   - Fotos de pets (`private_pet_photos`) e PDFs de exames (`private_exam_results`) ficam em `storage/app/private` fora de `public/`, servidos exclusivamente por rotas autenticadas e autorizadas.
   - **Importante:** a rotina de backup da clínica deve incluir tanto o banco de dados quanto o diretório `storage/app/private`.
5. **Consentimento e Auditoria:**
   - Envios automáticos por WhatsApp respeitam `Tutor::canReceiveAutoWhatsApp()` (`whatsapp_opt_in === true` + telefone válido).
   - Eventos críticos (`portal_otp_*`, `portal_session_*`, `portal_account_updated`, `portal_phone_changed`, alterações de preferências LGPD) são registrados em `audit_logs`.

---

## 3. Guia Operacional para a Equipe da Clínica

1. **Configuração do WhatsApp Cloud API (Meta):**
   - Acesse **Configurações → Notificações → WhatsApp**, informe `Access Token`, `Phone Number ID` e `WABA ID`, ative o modo de templates e configure/exporte o template `tutor_login_otp` (categoria `AUTHENTICATION`).
   - Consulte detalhes específicos do fluxo OTP em [docs/portal-tutor-otp.md](portal-tutor-otp.md).
2. **Revisão de Pets Cadastrados pelo Portal:**
   - Pets criados pelo tutor recebem o selo de revisão pendente em **Cadastros → Pets**, podendo ser revisados e aprovados com 1 clique pela equipe.
3. **Liberação de Exames e Prontuários:**
   - Exames anexados na ficha do pet só aparecem no Portal quando marcados como **Liberado no Portal do Tutor** (`shared_with_tutor = true`), gerando aviso automático na central do tutor.
4. **Loja Online e Conferência de Entrega:**
   - Marque **"Disponibilizar para pedidos/agendamento pelo WhatsApp"** nos produtos e serviços elegíveis.
   - Pedidos de entrega aguardam aprovação do endereço pela equipe em **Financeiro → Pedidos Online** antes da emissão do PIX (Opção A).
5. **Higiene Agendada:**
   - O comando `php artisan portal:prune-auth` limpa códigos OTP e sessões antigas expiradas/revogadas.

---

## 4. Guia Rápido do Tutor

- **Acesso:** acesse `/portal/login`, informe seu WhatsApp com DDD e digite o código de 6 dígitos recebido. Seu dispositivo permanecerá conectado por até 30 dias.
- **Início (`/portal/dashboard`):** visão unificada de pets, alertas de vacinas, próximas consultas, pedidos recentes, exames liberados e notificações.
- **Meus Pets (`/portal/pets`):** cadastre novos pets, atualize foto/dados permitidos e acompanhe a linha do tempo de saúde em **Saúde**.
- **Consultas (`/portal/appointments`):** agende novos horários, confirme presença, reagende ou cancele dentro dos prazos da clínica.
- **Documentos (`/portal/documentos`):** visualize, baixe ou imprima resultados de exames em PDF, receitas e certificados sanitários liberados.
- **Loja e Pedidos (`/portal/loja` e `/portal/pedidos`):** monte carrinho misto de produtos e serviços, acompanhe o status em tempo real e pague via PIX.
- **Notificações e Preferências (`/portal/notificacoes` e `/portal/preferencias`):** acompanhe avisos e ajuste suas preferências de comunicação LGPD.
- **Minha Conta e Segurança (`/portal/conta`):** atualize e-mail/endereço, troque seu WhatsApp com validação por código e encerre sessões em outros dispositivos.
