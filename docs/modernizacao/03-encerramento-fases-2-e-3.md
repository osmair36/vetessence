# Encerramento Técnico das Fases 2 e 3 — Projeto Amigo Bicho / VetEssence

- **Data de fechamento:** 2026-12-16
- **Repositório:** `https://github.com/osmair36/vetessence`
- **Branch de registro e validação técnica:** `feature/phase4-tutor-portal-redesign` (criada a partir da Fase 3 aprovada em `28ed877`)
- **Branch preservada da Fase 3:** `feature/phase3-site-and-public-store` @ `28ed8772401228c0e05018636dbf2f29689ae2ad`
- **Branch preservada da Fase 2:** `feature/phase2-visual-prototypes` @ `5cf2c515aa24016b1d30563ef28f1a85848ec229`
- **Branch preservada da Fase 1:** `feature/audit-security-corrections` @ `313010c` (PR `#2` aberto em Draft, sem merge)
- **Branch `main`:** `905b3eb` (`v1.30.0`, intacta — nenhuma alteração direta e nenhum merge realizado)

---

## 1. Registro Formal das Aprovações Humanas

Conforme autorização expressa do responsável pelo projeto em 2026-12-16:

| Escopo | Decisão Formal | Detalhamento |
|---|---|---|
| **Fase 2 — Identidade Visual e Protótipos** | **APROVADA** | Paleta cromática (*Floresta Profunda* `#163026`, *Verde Botânico* `#264E3F`, *Verde-Sálvia* `#7C9A88`/`#486B58`, *Linho Quente* `#FAF8F4`, *Areia Suave* `#F2ECE1`, *Terracota* `#9D4F30`/`#B86B4B`), tipografia (`Fraunces` + `Plus Jakarta Sans`), Design System (`public/css/amigobicho-design-system.css`) e protótipos Desktop/Mobile oficialmente aprovados. |
| **Fase 3 — Site Institucional e Loja Pública** | **APROVADA** | Site institucional (`/`), loja pública (`/loja`, `/loja/produto/{id}`, `/loja/carrinho`) e mesclagem transacional/idempotente do carrinho visitante pós-OTP oficialmente aprovados. |
| **Contato Público e Pré-Agendamento** | **DECISÃO OPERACIONAL DEFINITIVA** | Manter exclusivamente os canais oficiais de contato da clínica (WhatsApp, telefone, e-mail, endereço), **sem** implementar formulário fictício nem pré-agendamento público para visitantes não autenticados nesta etapa. Agendamentos continuam seguindo os fluxos autenticados e autorizados do sistema (Portal do Tutor com OTP e fluxo operacional existente). |
| **Fase 4 — Modernização do Portal do Tutor** | **AUTORIZADA** | Autorizada após a conclusão e documentação das pendências técnicas (MySQL 8.0 + PHP 8.4 + regressão Fases 1 e 3) registradas neste documento. |

---

## 2. Distinção Clara de Estágios de Maturidade

Para manter absoluta transparência técnica e governança de engenharia:

1. **Aprovação Funcional e Visual (Fases 2 e 3):** **CONCLUÍDA E APROVADA** pelo responsável pelo projeto.
2. **Validação Automatizada (CI em SQLite e MySQL 8.0 InnoDB):** **CONCLUÍDA E APROVADA EM CI REAL** (`112` testes / `1.161` asserções / `0` falhas / `0` erros / `0` depreciações PHP 8.4 em ambos os bancos).
3. **Homologação Técnica em Ambiente Real:** **PENDENTE** — depende de credenciais e testes integrados contra PSP PIX externo real, WhatsApp Cloud API (Meta) real e validação dedicada em MariaDB caso o servidor de produção utilize MariaDB em vez de MySQL 8.0.
4. **Autorização para Produção / Deploy / Merge em `main`:** **NÃO AUTORIZADA** neste estágio.

---

## 3. Resolução da Pendência 2.1 — Compatibilidade e CI em MySQL 8.0 InnoDB

### 3.1 Estratégia de Validação

O workflow `.github/workflows/phase1-ci.yml` foi expandido com o job paralelo `Testes (PHP 8.4 + MySQL 8.0 InnoDB)`, executando MySQL `8.0.46` nativo com:
- Engine: **InnoDB** (`lockForUpdate()`, transações ACID, integridade referencial de chaves estrangeiras ativa).
- `DB_STRICT_MODE=true` (`STRICT_TRANS_TABLES`, `ONLY_FULL_GROUP_BY`, `NO_ZERO_IN_DATE`, `NO_ZERO_DATE`, `ERROR_FOR_DIVISION_BY_ZERO`).
- Validação explícita de migrations (`migrate:fresh` → `migrate:rollback --step=2` → `migrate`) antes das suítes PHPUnit.
- Sem `continue-on-error`, sem remoção de testes, sem ocultação de falhas ou avisos.

### 3.2 Defeitos Reais Detectados pelo MySQL 8.0 (Invisíveis em SQLite) e Corrigidos

A execução em MySQL 8.0 InnoDB Strict Mode revelou defeitos reais de produção que não se manifestavam em SQLite em memória:

| # | Arquivo | Defeito Real Detectado em MySQL 8.0 | Correção Aplicada | Commit |
|---|---|---|---|---|
| 1 | `app/Http/Controllers/Portal/DashboardController.php` | `weightRecords` ordenava por coluna inexistente `'date'` (`SQLSTATE[42S22] Unknown column 'date'`). | Corrigido para `orderByDesc('measurement_date')` (schema real de `weight_records`). | `3180d64` |
| 2 | `app/Http/Controllers/Portal/ExamController.php` e `resources/views/portal/exams/index.blade.php` | `exams` ordenava e exibia coluna inexistente `'date'` (`SQLSTATE[42S22] Unknown column 'date'`). | Corrigido para `orderByDesc('result_date')->orderByDesc('requested_date')` e fallback na view. | `3180d64` |
| 3 | `app/Services/OnlineOrders/OnlineOrderService.php` e `app/Observers/AuditObserver.php` | Durante requisições autenticadas no Portal (`guard='tutor'`), `auth()->id()` retornava `tutors.id` e inseria em `invoices.user_id` e `audit_logs.user_id` (FK para `users.id`), provocando `SQLSTATE[23000] 1452` (`invoices_user_id_foreign`) sempre que `tutor.id > max(users.id)`. | Substituído por `auth('web')->id()` / `auth('web')->check()`, garantindo que apenas IDs válidos de `users` sejam associados às FKs de usuário interno. | `8eb7fc5` |
| 4 | `tests/Feature/Portal/PortalConsolidationTest.php` | Fixture inseria `'10:30:00'` (8 caracteres) em `appointments.time` (`VARCHAR(5)`), rejeitado por MySQL Strict Mode (`SQLSTATE[22001] 1406`). | Corrigido para `'10:30'` (formato padrão `HH:MM`). | `df7d92a` |
| 5 | `tests/TestCase.php` e `tests/Feature/Portal/PortalSecurityDeepVerificationTest.php` | Estado estático de `BranchContext` vazava entre testes causando violação de FK em InnoDB; inspeção de `NOT NULL` usava apenas `PRAGMA table_info` (SQLite). | `BranchContext::clear()` em `setUp()`/`tearDown()`; inspeção de schema compatível com `PRAGMA table_info` (SQLite) e `information_schema.COLUMNS` (MySQL). | `7950f93`, `3180d64` |

---

## 4. Resolução da Pendência 2.2 — Compatibilidade PHP 8.4 (QR Code)

### 4.1 Diagnóstico de Dependências

- A depreciação PHP 8.4 provinha de `endroid/qr-code` `4.8.5` (usando parâmetros implicitamente anuláveis) e `bacon/bacon-qr-code` `2.0.8`.
- A trava de versão no `composer.json` vinha exclusivamente de `simplesoftwareio/simple-qrcode` (`^4.2`, pacote abandonado e sem uso real — `0` referências em toda a base de código).

### 4.2 Atualização Controlada Executada (`7950f93` e `df7d92a`)

- **Removido:** `simplesoftwareio/simple-qrcode` (`4.2.0`) — zero referências no projeto.
- **Atualizado:** `endroid/qr-code` `4.8.5` → **`6.1.3`** (nativamente compatível com PHP 8.4).
- **Atualizado:** `bacon/bacon-qr-code` `2.0.8` → **`v3.1.1`** (nativamente compatível com PHP 8.4).
- **Adaptado para API v6:** `app/Services/PixService.php` e `app/Services/Payment/Providers/GenericPixPspProvider.php` (`new Builder(writer: new PngWriter(), ..., errorCorrectionLevel: ErrorCorrectionLevel::High, ...)->build()`).
- **Cobertura adicionada:**
  - `tests/Feature/Services/PaymentServiceTest.php::test_pix_service_generates_valid_emv_payload_and_png_qrcode_on_php84` (valida payload EMV, data URI `data:image/png;base64,` e assinatura binária `\x89PNG`).
  - `tests/Feature/Portal/PortalStoreOrdersTest.php` valida geração de `pix_qr_code_base64` PNG pelo fallback `GenericPixPspProvider::renderQrBase64()`.
- **Resultado em PHP 8.4.28 (CI):** **0 depreciações e 0 avisos** em todas as execuções.

---

## 5. Evidências Reais de Regressão (CI GitHub Actions — Separadas por Banco)

- **Workflow Run:** `#12` — `CI — Segurança, Portal do Tutor e Loja Pública`
- **Commit verificado:** `8eb7fc5800466f397510fac0d7e58cfd3a246918` (`8eb7fc5`)
- **URL do Run:** `https://github.com/osmair36/vetessence/actions/runs/49910503992`
- **Status global:** **Success** (`2m 13s`, `0` anotações, `0` avisos, `0` depreciações)

### 5.1 Resultados — SQLite em Memória (PHP 8.4.28)
- **Job URL:** `https://github.com/osmair36/vetessence/actions/runs/49910503992/job/153822098683`
- **Status:** **Success** (`44s`)
- **Suíte Fase 1 (15 arquivos):** `OK (91 tests, 953 assertions)` — `0` falhas, `0` erros, `0` depreciações.
- **Suíte Fase 3 (2 arquivos):** `OK (21 tests, 208 assertions)` — `0` falhas, `0` erros, `0` depreciações.

### 5.2 Resultados — MySQL 8.0.46 InnoDB Strict Mode (PHP 8.4.28)
- **Job URL:** `https://github.com/osmair36/vetessence/actions/runs/49910503992/job/153822099131`
- **Status:** **Success** (`2m 9s`)
- **Validação de migrations (`migrate:fresh` + `rollback --step=2` + `migrate`):** **Success** (`29s`).
- **Suíte Fase 1 (15 arquivos):** `OK (91 tests, 953 assertions)` — `0` falhas, `0` erros, `0` depreciações.
- **Suíte Fase 3 (2 arquivos):** `OK (21 tests, 208 assertions)` — `0` falhas, `0` erros, `0` depreciações.

> **Observação sobre evolução dos números:** Em relação à referência anterior da Fase 1 (`90` testes / `939` asserções), foi adicionado `+1` teste de geração real de QR Code PIX em PHP 8.4 (`PaymentServiceTest`) e asserções adicionais de integridade no checkout PIX (`PortalStoreOrdersTest`), totalizando `91` testes e `953` asserções na Fase 1, mantendo integralmente os `21` testes e `208` asserções da Fase 3 (`112` testes / `1.161` asserções no total). Nenhum teste foi removido.

---

## 6. Pendências Residuais (Não Bloqueadoras para Início da Fase 4)

1. **Integração real com PSP PIX externo:** Os testes validam protocolo, assinatura HMAC-SHA256, janela anti-replay, atomicidade transacional e geração de QR Code via `Http::fake()`; homologação real exige credenciais de sandbox/produção do PSP escolhido pela clínica.
2. **Integração real com WhatsApp Cloud API (Meta):** Envio de OTP e notificações está validado via fakes de HTTP; homologação real exige token permanente, Phone Number ID e templates aprovados na Meta.
3. **MariaDB dedicado (se aplicável):** O CI valida MySQL `8.0.46` InnoDB Strict Mode. Caso o servidor de produção rode MariaDB, recomenda-se adicionar validação específica na etapa de homologação pré-deploy.
4. **PR `#2` e `main`:** Mantidos inalterados até autorização expressa de integração pelo responsável pelo projeto.
