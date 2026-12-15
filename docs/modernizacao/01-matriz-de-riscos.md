# Fase 1 — Matriz de Riscos e Mitigações

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/audit-security-corrections`  
**Atualizado em:** 15/12/2026

---

## Matriz Consolidada de Riscos

| ID | Domínio | Risco Identificado | Gravidade Inicial | Status Após Fase 1 | Mitigação Aplicada / Evidência | Risco Residual |
|---|---|---|---|---|---|---|
| **R-01** | Privacidade Clínica | `shared_with_tutor` com `default(true)` e `NULL` aceito como autorizado em prontuários, receitas e certificados | **CRÍTICA** | **RESOLVIDO** | Migration `2026_12_15_170000` (default `false`, `shared_at`, `shared_by`, reversão de registros sem `shared_by`), Policies exigindo `=== true`, `PortalPublicationController` auditado. Coberto em `PortalSecurityAuditPhase1Test`. | Baixo (depende apenas de procedimento da equipe ao publicar) |
| **R-02** | Exames & SoftDeletes | Exames legados expostos sem publicação e `withoutGlobalScopes()` expondo `PetExamResult`/`PetExamAttachment` soft-deleted | **CRÍTICA** | **RESOLVIDO** | `exams.shared_with_tutor` (default `false`) + `ExamPolicy`; substituição total de `withoutGlobalScopes()` por `withoutBranch()` no Portal e Policies + checagem `!trashed()`. Coberto em `PortalSecurityAuditPhase1Test` e `PetExamResultsPdfTest`. | Mínimo |
| **R-03** | Pagamentos & Webhooks | Bypass via `GET ?payment_id=`, aprovação simulada em `MercadoPagoProvider` sem credenciais, falta de HMAC e lock transacional | **CRÍTICA** | **RESOLVIDO** | Removido disparo em GET; bloqueado `simulatedVerifyWebhook()`; validação HMAC `x-signature`; `DB::transaction()` + `lockForUpdate()` em `PaymentService`; `throttle:60,1`. Coberto em `PortalSecurityAuditPhase1Test` e `PaymentServiceTest`. | Baixo (em produção, exige configuração de `webhook_secret` no gateway cadastrado) |
| **R-04** | Concorrência Agenda | Duplo agendamento / dupla reserva simultânea de horário | **ALTA** | **RESOLVIDO** | `slot_lock_key` com índice `UNIQUE` em `appointments` e `online_slot_reservations` + `Cache::lock` + `DB::transaction()` com `lockForUpdate()`. Coberto em `PortalSecurityAuditPhase1Test`. | Baixo (em múltiplos servidores web, recomenda-se driver de cache compartilhado Redis/Database para `Cache::lock`) |
| **R-05** | Concorrência Estoque | Baixa duplicada ou estoque negativo em `DeductStockOnPaid` | **ALTA** | **RESOLVIDO** | `DB::transaction()` + `Product::lockForUpdate()` + idempotência por `stock_movements.idempotency_key` + bloqueio de saldo negativo com log. Coberto em `PortalSecurityAuditPhase1Test` e `OnlineOrdersEndToEndTest`. | Mínimo |
| **R-06** | Pipeline Notificações | Envio externo síncrono na requisição HTTP e `failed.database` hardcoded como `mysql` | **ALTA** | **RESOLVIDO** | `DispatchPortalExternalNotificationJob` (`ShouldQueue`, 3 tentativas, backoff, LGPD re-check, idempotência) + `config/queue.php` respeitando `DB_CONNECTION=sqlite`. Coberto em `PortalSecurityAuditPhase1Test` e `PortalNotificationsTest`. | Baixo (para execução assíncrona real em produção, configurar `QUEUE_CONNECTION=database` e worker contínuo/agendado) |
| **R-07** | Auth API & IDOR | `POST /api/v1/login` aceitando senha para conta exclusivamente `tutor` e sem throttle dedicado | **MÉDIA-ALTA** | **RESOLVIDO** | Bloqueio HTTP 403 para perfis exclusivamente `tutor` + `throttle:10,1` + matriz completa de testes IDOR em 12 recursos do Portal. Coberto em `PortalSecurityAuditPhase1Test`. | Mínimo |
| **R-08** | Frontend, CDN & PWA | Tailwind/FontAwesome via CDN no Portal, sem PWA e sem site institucional em `/` | **MÉDIA** | **PLANEJADO (Fases 2–6)** | Fora do escopo corretivo da Fase 1; será tratado nas Fases 2 (Design System), 3 (Site + Loja Pública), 4 (Portal) e 5 (PWA). | Controlado |
| **R-09** | Integrações Externas | Credenciais reais da WhatsApp Cloud API (template `AUTHENTICATION`) e PSP PIX Dinâmico em produção | **OPERACIONAL** | **PENDÊNCIA DE AMBIENTE** | Código pronto e validado com `Http::fake()`; nunca simulado como entrega/pagamento real. Exige configuração das credenciais da clínica em homologação/produção. | Operacional |

---

## Critério de Saída da Fase 1
- **Riscos críticos conhecidos sem correção:** **0 (zero)**.
- **Riscos altos conhecidos sem correção:** **0 (zero)**.
- **Migrations reversíveis validadas:** **100%** (testado `migrate` → `rollback --step=1` → `migrate` em SQLite isolado).
