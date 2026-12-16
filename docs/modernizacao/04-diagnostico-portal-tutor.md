# Fase 4 (Etapa 4.1) — Diagnóstico Completo do Portal do Tutor

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/phase4-tutor-portal-redesign`  
**Base Visual Aprovada (Fase 2):** `#163026` (Verde Floresta), `#264E3F` (Verde Botânico), `#7C9A88`/`#486B58` (Sálvia), `#FAF8F4` (Linho), `#F2ECE1` (Areia), `#9D4F30`/`#B86B4B` (Terracota AA/Decorativo), `Fraunces` + `Plus Jakarta Sans`

---

## 1. Inventário Completo do Portal do Tutor (Estado Atual)

O Portal do Tutor é composto por **29 arquivos Blade** sob `resources/views/portal/`, 1 stylesheet legado (`public/css/portal.css`), 14 controllers dedicados sob `app/Http/Controllers/Portal/` e 1 arquivo de rotas (`routes/portal.php`), todos protegidos por `RestoreTutorPortalSession` + `auth:tutor` (sessão absoluta de 30 dias via OTP WhatsApp).

### Problemas Transversais Identificados no Layout Atual (`portal/layouts/app.blade.php` + `public/css/portal.css`)
1. **Dependência do Tailwind Play CDN (`https://cdn.tailwindcss.com`):** gera flash de estilização, overhead em conexões móveis, dependência externa em modo PWA e impede coerência com os tokens locais (`amigobicho-design-system.css`). *(Nota: mantendo compatibilidade com classes utilitárias já usadas nas 29 views, carregaremos o Design System local `amigobicho-design-system.css` + tokens `portal.css` reescritos para a identidade aprovada da Fase 2 com carregamento local de fontes/tokens, eliminando conflitos cromáticos.)*
2. **Desalinhamento cromático com a Fase 2 e Fase 3:** o Portal atual usa `bg-gray-50` frio, cinzas genéricos (`#e5e7eb`, `#1f2937`), verdes genéricos (`#455e36`, `bg-emerald-600`, `bg-green-600`), azuis padrão (`bg-blue-600`, `text-blue-600`), sem `Fraunces` nem `Plus Jakarta Sans` e sem a superfície Linho (`#FAF8F4`) / Areia (`#F2ECE1`).
3. **Inconsistência entre telas:** algumas telas usam `.portal-card` + `.portal-btn` (`dashboard`, `account`, `invoices`), outras usam classes Tailwind cruas com estilos inline `style="background: {{ $primary }}"` (`pets`, `appointments`, `exams`, `vaccinations`, `store`, `orders`, `notifications`), e `docs/index.blade.php` nem sequer estende o layout principal (duplica `<head>`, navbar e bottom nav com estilos diferentes!).
4. **Acessibilidade e alvos de toque:**
   - Falta link `"Pular para o conteúdo principal"` (`.ab-skip-link`) no layout do Portal.
   - Diversos botões secundários (`px-2.5 py-1.5 text-xs`, chips de filtro `py-1.5`, botões de ação em cartões) têm altura inferior a `44px` no mobile.
   - Contrastes irregulares em textos `text-gray-400` (`#9CA3AF` sobre `#FFFFFF` = `2.54:1`, abaixo de WCAG AA `4.5:1`).
   - Tela de login OTP (`portal/auth/login.blade.php`) renderiza a navbar vazia do layout acima do container full-screen e usa gradiente escuro antigo `#051c12`.
5. **Ausência de metadados PWA básicos no Portal:** sem `<meta name="theme-color" content="#163026">`, `viewport-fit=cover`, nem `manifest.webmanifest` integrando Site, Loja e Portal para instalação na tela inicial.

---

## 2. Mapeamento Detalhado por Tela / Módulo

| # | Módulo / Tela | View(s) Blade | Rota(s) | Dependências Backend | Problemas Atuais | Melhorias Visuais / UX / A11y (Fase 4) |
|---|---|---|---|---|---|---|
| 1 | **Layout Base & Navegação** | `portal/layouts/app.blade.php` | Todas autenticadas | `PortalNotificationService`, `PortalCartItem`, `branding()` | Fundo cinza frio, sem `Fraunces`/`Plus Jakarta Sans`, sem skip-link, sem `theme-color`/manifest PWA, badges e nav com cores genéricas | Unificar com `amigobicho-design-system.css` + `portal.css` botânico (`#FAF8F4`, navbar translúcida linho, bottom nav mobile com safe-area, skip-link, badge terracota AA `#9D4F30`, atalho rápido para Site/Loja) |
| 2 | **Login OTP WhatsApp** | `portal/auth/login.blade.php` | `portal.login`, `portal.login.code`, `portal.login.verify` | `OtpLoginController`, `TutorOtpService`, `TutorSessionService`, `PortalRedirectSanitizer` | Gradiente `#051c12` destoante, `text-gray-400` de baixo contraste, falta link claro de retorno ao site público/loja | Experiência editorial acolhedora em Linho/Floresta (`#163026`/`#FAF8F4`), selo da logo, feedback claro das 2 etapas OTP, alvos `48px+`, link de retorno ao site, preservando 100% do fluxo OTP e sessão de 30 dias |
| 3 | **Dashboard do Tutor** | `portal/dashboard/index.blade.php` | `portal.dashboard` | `DashboardController` (pets, consultas, vacinas, exames publicados, pedidos, faturas, notificações) | Mistura de 6 cores saturadas nos KPIs (`blue`, `green`, `orange`, `emerald`, `indigo`, `yellow`), botões pequenos `py-1.5` nos pets | Hero de boas-vindas com `Fraunces`, alerta de vacinas com semântica discreta, KPIs botânicos unificados com `tabular-nums`, cards de pets/consultas/pedidos/exames/notificações em superfícies Linho/Branco com alvos `44px+` |
| 4 | **Meus Pets (Lista, Ficha, Novo, Editar)** | `portal/pets/{index,show,create,edit}.blade.php` | `portal.pets.*` | `PetController`, `PortalPetService`, `PetPolicy` | Inline `color-mix`, `text-gray-400` em rótulos, botões de rodapé pequenos, formulários sem estilo unificado | Cards botânicos elevados, selos semânticos (`Ativo`, `Em validação`, `Inativo`), ficha organizada com atalho direto para Linha do Tempo de Saúde e Documentos, formulários com `.ab-input`/`.ab-select` `48px` e aviso claro de campos protegidos |
| 5 | **Saúde & Linha do Tempo** | `portal/pets/health.blade.php` | `portal.pets.health` | `PetController::health`, `PortalHealthService` | Filtros pequenos `py-1.5`, cores genéricas, falta destaque visual para privacidade/publicação clínica | Chips de filtro `44px` roláveis horizontalmente, indicadores vacinais padronizados, linha do tempo editorial com selo claro de registros liberados pela clínica |
| 6 | **Consultas e Agendamentos** | `portal/appointments/{index,create,show}.blade.php` | `portal.appointments.*`, `portal.vet-availability.*` | `AppointmentController`, `PortalAppointmentService`, `VetAvailabilityController` | Botões de slots e ações com estilos genéricos, cores azuis/cinzas frias | Grade de horários com alvos `44px+` e estado selecionado em `#264E3F`, badges semânticos suaves, confirmação/reagendamento/cancelamento claros preservando 100% das travas de concorrência |
| 7 | **Vacinas e Preventivos** | `portal/vaccinations/index.blade.php` | `portal.vaccinations.index` | `VaccinationController`, `PortalHealthService` | Cards de resumo com ring padrão Tailwind e filtros pequenos | Indicadores de status semânticos suaves (`Em dia`, `Próximas`, `Atrasadas`), chips `44px`, CTA acessível para agendar reforço |
| 8 | **Exames e Laudos PDF** | `portal/exams/index.blade.php` | `portal.exams.index`, `portal.exams.attachments.{view,download}` | `ExamController`, `ExamAttachmentService`, `ExamPolicy` | Botões `Visualizar`/`Baixar PDF` menores que `44px`, `text-gray-400` em tamanhos de arquivo | Cards de exames liberados com destaque para anexos PDF seguros, botões `44px`, visualização e download preservando auditoria e autorização estrita |
| 9 | **Prontuários e Receitas** | `portal/medical-records/{index,show}.blade.php`, `portal/prescriptions/index.blade.php` | `portal.medical-records.*`, `portal.prescriptions.*` | `MedicalRecordController`, `PrescriptionController` | Layout frio e rótulos `text-gray-400` | Tipografia editorial legível para condutas/orientações ao tutor, destaque botânico para `portal_summary` e download de receita PDF com CRMV |
| 10 | **Central de Documentos** | `portal/documents/index.blade.php` | `portal.documents.index`, `portal.documents.certificate.download` | `DocumentController` | Filtros e botões `py-2` inconsistentes com a loja | Barra de filtros unificada, cards uniformes para laudos PDF, receitas, certificados sanitários e faturas |
| 11 | **Loja Integrada & Carrinho** | `portal/store/{index,cart}.blade.php` | `portal.store.*`, `portal.cart.*`, `portal.checkout.store` | `StoreController`, `PortalCartService`, `OnlineCatalogService`, `OnlineOrderService` | Visual destoante da Loja Pública (Fase 3), inputs de quantidade/data pequenos, discrepância de cores | Alinhamento visual total com a Loja Pública da Fase 3 (mesma família de cards, preços em `Fraunces tabular-nums`, chips e botões `44px+`), mantendo 100% da validação de preço/estoque e checkout PIX no servidor |
| 12 | **Pedidos & Faturas** | `portal/orders/{index,show}.blade.php`, `portal/invoices/{index,show,_pix,pdf}.blade.php` | `portal.orders.*`, `portal.invoices.*` | `OrderController`, `InvoiceController`, `PaymentService` | `invoices` ainda usa links `text-blue-600`, bloco PIX destoa da paleta; `pdf.blade.php` é impressão e permanece preservado | Alinhamento visual completo dos cards de pedido, QR Code PIX com botão copiar acessível (`44px+`) e faturas em `tabular-nums`, preservando `invoices/pdf.blade.php` e toda a lógica de pagamento/webhook intacta |
| 13 | **Notificações & Preferências LGPD** | `portal/notifications/{index,preferences}.blade.php` | `portal.notifications.*`, `portal.preferences.*` | `NotificationController`, `PortalNotificationService` | Filtros pequenos, switches simples sem destaque | Central com filtros `44px`, destaque suave em não lidas (`#E8EFEA`), cartões de consentimento LGPD claros preservando integralmente `whatsapp_opt_in` e registro de consentimento |
| 14 | **Minha Conta, Segurança & Manual** | `portal/account/show.blade.php`, `portal/docs/index.blade.php` | `portal.account.*`, `portal.docs.*` | `AccountController`, `DocController`, `TutorSessionService` | `docs/index.blade.php` duplica layout inteiro com cores azuis/cinzas; `account/show.blade.php` mistura estilos | Conta com cartões botânicos para dados, sessões ativas (30 dias) e troca segura de WhatsApp OTP; `docs/index.blade.php` harmonizado à identidade visual da Fase 2 |

---

## 3. Componentes Reutilizáveis Planejados (Fase 4)

Criaremos componentes Blade leves sob `resources/views/components/portal/` para eliminar duplicação visual e garantir acessibilidade consistente em todas as telas sem criar arquitetura paralela:
- `<x-portal.page-header>`: breadcrumb de retorno, eyebrow opcional, título em `Fraunces`, subtítulo e slot de ações (`44px+`).
- `<x-portal.empty-state>`: estado vazio acolhedor com ícone botânico, mensagem clara e ação opcional.
- `<x-portal.status-badge>`: badges semânticos com contraste WCAG AA garantido (`success`, `warning`, `danger`, `info`, `sand`, `terra`).

---

## 4. Invariantes Obrigatórias de Segurança e Negócio

- **Autenticação:** OTP WhatsApp + sessão absoluta de 30 dias inalterados.
- **Privacidade clínica:** somente registros explicitamente publicados (`shared_with_tutor = true`) permanecem visíveis; nenhuma query ou policy será enfraquecida.
- **Isolamento entre tutores:** 100% das Policies/Gates e escopos de pet/fatura/pedido/notificação preservados.
- **Financeiro / PIX / Estoque:** 100% delegado aos serviços existentes (`PortalCartService`, `OnlineOrderService`, `PaymentService`, `PixService`).
- **Banco e Aplicação:** aplicação única Laravel 13, banco único, zero duplicação de backend.
