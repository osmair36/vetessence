# Fase 3 — Site Institucional e Loja Virtual Pública Integrada

**Projeto:** Amigo Bicho / VetEssence (`osmair36/vetessence`)  
**Branch:** `feature/phase3-site-and-public-store` (baseada em `feature/phase2-visual-prototypes` / `5cf2c51`)  
**Status:** `PRONTO PARA REVISÃO — AGUARDANDO APROVAÇÃO HUMANA`

---

## 1. Resumo da Entrega

A **Fase 3** transforma a raiz pública (`/`) e a vitrine comercial (`/loja`) do Amigo Bicho na nova identidade visual aprovada na Fase 2 (**Verde Floresta `#163026`, Verde Botânico `#264E3F`, Sálvia `#7C9A88`, Linho `#FAF8F4`, Areia `#F2ECE1`, Terracota `#B86B4B`**, `Fraunces` + `Plus Jakarta Sans`), utilizando **100% de dados reais do banco** e reutilizando integralmente o backend de catálogo, estoque, reservas, OTP WhatsApp e faturamento PIX já existente (zero segunda loja, zero duplicação financeira).

---

## 2. Arquivos Criados e Modificados

### Assets & Design System Local (sem dependência de Tailwind Play CDN)
- `public/css/amigobicho-design-system.css`
- `public/img/editorial/hero-clinic.jpg`
- `public/img/editorial/pet-spa.jpg`
- `public/img/editorial/store-editorial.jpg`

### Backend (Reutilização Integral de `OnlineCatalogService`, `PortalCartService` e `OnlineOrderService`)
- `app/Services/Public/GuestCartService.php` — carrinho híbrido de visitante em sessão com validação estrita de estoque e preço no servidor (`OnlineCatalogService`) e mesclagem automática para `PortalCartItem` após login OTP.
- `app/Http/Controllers/Public/PublicSiteController.php` — home institucional (`GET /`) alimentada por `Branch::active()`, veterinários ativos (`is_veterinarian = true`, CRMV formatado), serviços e produtos destaque `available_online = true`.
- `app/Http/Controllers/Public/PublicStoreController.php` — catálogo público (`/loja`), detalhe de produto (`/loja/produto/{product}`, retornando `404` para itens internos/não-online), carrinho híbrido (`/loja/carrinho`), ações de adicionar/atualizar/remover e handoff seguro para login OTP (`/loja/carrinho/finalizar`).
- `app/Http/Controllers/Portal/Auth/OtpLoginController.php` — mescla automaticamente `GuestCartService::mergeIntoTutorCart($request, $tutor)` logo após verificação OTP e regeneração de sessão, redirecionando via `intended` diretamente para `/portal/cart`.
- `routes/web.php` — rota `GET /` (`home`) e rotas públicas sob `/loja` posicionadas acima das rotas de token `/loja/{token}` (preservando integralmente os links WhatsApp existentes).

### Views Blade Compartilhadas (Mobile-First + Bottom Nav)
- `resources/views/layouts/public.blade.php`
- `resources/views/public/home.blade.php`
- `resources/views/public/store/index.blade.php`
- `resources/views/public/store/product.blade.php`
- `resources/views/public/store/cart.blade.php`

### Testes Automatizados
- `tests/Feature/Public/PublicSiteAndStoreTest.php` **(novo — 4 testes E2E)**
- `tests/Feature/ExampleTest.php` — atualizado para refletir `GET /` retornando `200 OK` (home institucional).

---

## 3. Evidências Reais de Testes Executados

```powershell
$env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; .\installer\runtime\php\php.exe vendor/bin/phpunit `
  tests/Feature/Public/PublicSiteAndStoreTest.php `
  tests/Feature/ExampleTest.php `
  tests/Feature/Portal/PortalSecurityDeepVerificationTest.php `
  tests/Feature/Portal/PortalSecurityAuditPhase1Test.php `
  tests/Feature/Portal/PortalConsolidationTest.php `
  tests/Feature/Portal/PortalNotificationsTest.php `
  tests/Feature/Portal/PortalStoreOrdersTest.php `
  tests/Feature/Portal/PortalAppointmentsTest.php `
  tests/Feature/Portal/PortalHealthTest.php `
  tests/Feature/Portal/PortalPetsTest.php `
  tests/Feature/Portal/PortalExamsTest.php `
  tests/Feature/Portal/PortalMedicalRecordsTest.php `
  tests/Feature/Portal/PortalPrescriptionsTest.php `
  tests/Feature/Modules/PortalAuthTest.php `
  tests/Feature/OnlineOrders/OnlineOrdersEndToEndTest.php `
  tests/Feature/PetExamResultsPdfTest.php `
  tests/Feature/Services/PaymentServiceTest.php
```

- **Resultado real obtido:** **`OK (95 tests, 985 assertions)`** — **`0` falhas, `0` erros, `0` PHPUnit Deprecations** (`Time: 01:34.081`).
- **Cenários validados na Fase 3:**
  1. Home institucional (`/`) renderiza dados reais da clínica, veterinários ativos com CRMV, serviços e produtos online, ocultando veterinários inativos e produtos internos (`available_online = false`).
  2. Loja pública (`/loja`) permite busca, filtro por categoria e detalhe de produto (`/loja/produto/{id}`), retornando `404` para produtos internos/inativos/expirados.
  3. Carrinho de visitante ignora tentativa de adulteração de preço (`unit_price = 0.01`), bloqueia quantidade acima do estoque disponível, calcula taxa fixa de entrega no servidor, redireciona para login OTP preservando o carrinho, e após verificação OTP mescla automaticamente os itens em `portal_cart_items` e direciona para `/portal/cart`.
  4. Tutor já autenticado no Portal adiciona diretamente em `portal_cart_items` a partir da Loja Pública e é direcionado ao carrinho unificado do Portal.
  5. **Regressão zero:** todos os 90 testes de segurança da Fase 1 (incluindo links `/loja/{token}`, privacidade clínica, concorrência e webhooks PIX) continuam 100% aprovados.

---

## 4. Próximo Ponto de Controle

- A **Fase 4 (Redesenho do Portal do Tutor com o novo Design System)** NÃO foi iniciada.
- `main` (`905b3eb`), `feature/audit-security-corrections` (`313010c`) e PR `#2` (Draft) permanecem intactas e sem merge.
