# 05 — Homologação Funcional

| Fluxo | Evidência automatizada | Estado |
|---|---|---|
| Autenticação OTP, sessão 30d, revogação, troca de número | `PortalAuthTest`, `PortalConsolidationTest` | APROVADO |
| Pets, foto, aprovação pela equipe, desativação | `PortalPetsTest` | APROVADO |
| Central de saúde, prontuários, exames PDF, receitas, vacinas | `PortalHealthTest`, `PortalMedicalRecordsTest`, `PortalExamsTest`, `PortalPrescriptionsTest`, `PetExamResultsPdfTest` | APROVADO |
| Agendamento, disponibilidade, antecedência, reagendamento, cancelamento | `PortalAppointmentsTest`, `PortalSecurityDeepVerificationTest` | APROVADO |
| Loja pública, carrinho visitante, fusão transacional pós-OTP | `PublicSiteAndStoreTest` | APROVADO |
| Loja do portal, pedidos retirada/entrega, estoque, PIX simulado | `PortalStoreOrdersTest`, `OnlineOrdersEndToEndTest` | APROVADO |
| Notificações e preferências | `PortalNotificationsTest` | APROVADO |
| Contas admin e seeders seguros | `AdminAccountSecurityTest` | APROVADO |
| Sidebar 3D (ligado/desligado/colapsado) + Fase 4 (`.menu-3d`) | Verificação visual Playwright (Chrome headless) | APROVADO |
| Fluxos manuais ponta a ponta por perfil no navegador (vet/recep/fin) | Não executados manualmente fora das telas auditadas | PARCIAL |
