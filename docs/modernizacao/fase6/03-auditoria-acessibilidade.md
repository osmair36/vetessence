# Fase 6 — Auditoria de Acessibilidade (WCAG 2.2 Nível AA — Linha de Base)

**Referência normativa:** WCAG 2.2 Nível AA  
**Escopo auditado:** Site institucional (`layouts/public.blade.php`, `public/home.blade.php`), Loja Pública (`public/store/*`), PWA (`public/offline.blade.php`, `public/install.blade.php`, `public/js/pwa.js`, `public/css/pwa.css`), Verificação Pública de Receita (`public/verify-prescription.blade.php`), Loja Online WhatsApp (`layouts/online-store.blade.php`) e todas as 24 views e 3 componentes do Portal do Tutor (`portal/layouts/app.blade.php`, `portal/**`, `components/portal/*`, `public/css/amigobicho-design-system.css`, `public/css/portal.css`).

> **Nota de conformidade:** Esta auditoria combina inspeção estática completa de marcação/ARIA/CSS, cálculo matemático de luminância de contraste e verificações automatizadas. **Não substitui** testes manuais com leitores de tela reais (NVDA, JAWS, VoiceOver iOS/macOS, TalkBack Android) em dispositivos físicos, registrados como pendências de homologação operacional.

---

## 1. Pontos Positivos Já Presentes na Linha de Base
- Skip links implementados em `layouts/public.blade.php`, `portal/layouts/app.blade.php` e `public/offline.blade.php`.
- Paleta principal da Fase 2 (`#163026`, `#264E3F`, `#486B58`, `#5C6760`, `#9D4F30`, `#8F4B2F`, `#1E4D3B`, `#855A10`, `#9B2C2C`, `#1F546B`) já atinge >= 4,5:1 sobre `#FFFFFF` e `#FAF8F4`.
- Campo de código OTP em `portal/auth/login.blade.php` possui `inputmode="numeric"`, `autocomplete="one-time-code"` e transferência de foco entre etapas.

---

## 2. Problemas Críticos Identificados

| ID | Critério WCAG 2.2 | Problema | Localizações |
| --- | --- | --- | --- |
| **C1** | 1.3.1, 3.3.2, 4.1.2 | Controles de formulário sem rótulo ou `<label for>` órfão (7 inputs desabilitados sem `id` em pets validados; `<select name="pet_id">` sem label; `#pixCodeInput` sem label; `<label>` de horários sem controle associado) | `portal/medical-records/index.blade.php:23`, `portal/prescriptions/index.blade.php:23`, `portal/orders/show.blade.php:46`, `portal/pets/edit.blade.php:35-123`, `portal/appointments/create.blade.php:92` |
| **C2** | 1.4.3 (Contraste Texto < 4,5:1) | `text-gray-400` (`#9CA3AF` = 2,54:1 em branco), botão `bg-green-600` em `invoices/show` (3,30:1), badge `--ab-amber-400` no eco-banner da Home (3,14–4,42:1), placeholders `--ab-ink-400` (3,47–3,68:1), `opacity-80` em pets inativos (3,63:1), `.footer` `#999` (2,61:1) e `.header p` (3,95:1) em `verify-prescription.blade.php` | `portal.css:840`, `portal/invoices/show.blade.php:61`, `public/home.blade.php:273`, `amigobicho-design-system.css:495`, `portal/pets/index.blade.php:40`, `public/verify-prescription.blade.php:23,95` |
| **C3** | 1.4.11 (Contraste UI < 3:1) | Bordas de campos/botões `--ab-sand-300` (`#D2C7B5` = 1,67:1), `border-gray-300` (`#D1D5DB` = 1,47:1), `#E4DCCE` sobre `#FAF8F4` (1,28:1) e botão ghost em toast PWA escuro (`rgba(250,248,244,0.35)` = 2,95:1) | `amigobicho-design-system.css:369,483,513`, `portal.css:207,537,665`, `pwa.css:153,157` |
| **C4** | 2.4.7, 2.4.11 (Foco Visível e Não Obstruído) | `outline: none` em inputs remove foco em `forced-colors`; links/botões sobre fundos verde-escuros (`.auth-aside`, hero de `public/install.blade.php`, `.ab-offline-ribbon`) herdam contorno verde-escuro (1,0–1,5:1); falta `scroll-padding` para navbar fixa e bottom-nav | `amigobicho-design-system.css:85,490`, `portal.css:670`, `public/install.blade.php:6`, `portal/auth/login.blade.php:32`, `pwa.css:189` |
| **C5** | 1.4.4 (Zoom bloqueado) | `maximum-scale=1` na meta viewport impede zoom em dispositivos móveis na loja WhatsApp | `layouts/online-store.blade.php:5` |
| **C6** | 1.3.1, 2.1.1, 2.4.1, 2.4.7, 4.1.2, 4.1.3 | `verify-prescription.blade.php` sem landmarks (`<header>/<main>/<footer>`), sem skip link, sem `:focus-visible`, `<a href="#" onclick="prompt()">` em vez de formulário, `window.alert()`, botões sem `type="button"` | `public/verify-prescription.blade.php:102-246` |

---

## 3. Problemas Sérios Identificados

| ID | Critério WCAG 2.2 | Problema | Localizações |
| --- | --- | --- | --- |
| **S1** | 3.3.1, 4.1.2 | Ausência de `aria-invalid="true"` e `aria-describedby` vinculados às mensagens de erro por campo | Formulários do Portal e Loja Pública |
| **S2** | 1.3.1, 2.4.6 | Hierarquia de cabeçalhos quebrada (`<h4>` no footer público; duplo `<h1>` em `portal/docs/index`; `<h2>` antes de `<h1>` em `portal/auth/login`; `<h3>` hardcoded em `empty-state`, `medical-records/index`, `prescriptions/index`, `invoices/_pix`, `exams/index`) | `layouts/public.blade.php`, `components/portal/empty-state.blade.php`, `portal/docs/index.blade.php`, `portal/auth/login.blade.php`, e subpáginas clínicas |
| **S3** | 2.1.1, 2.4.3, 4.1.2, 4.1.3 | Painéis de reagendamento/cancelamento sem `aria-expanded`/`aria-controls`/`Escape`/gestão de foco; botões de horário sem `aria-pressed` e lista sem `aria-live`; QR PIX com payload bruto no `alt` e `window.alert()` em faturas; "Copiar PIX" sem anúncio em live region | `portal/appointments/show.blade.php`, `portal/appointments/create.blade.php`, `portal/store/cart.blade.php`, `portal/invoices/_pix.blade.php`, `portal/invoices/show.blade.php`, `portal/orders/show.blade.php` |
| **S4** | 2.1.1, 2.4.3, 4.1.3 | Live regions aninhadas em `#ab-pwa-stack`; `#ab-offline-ribbon` inserido antes do `.ab-skip-link`; toasts PWA sem fechamento por tecla `Escape` | `public/js/pwa.js:57,75,80-117` |
| **S5** | 2.5.8 / 2.5.5 | Alvos de toque abaixo de `44×44px` em botões/links móveis (incluindo "Alterar número" ~16px em `portal/auth/login.blade.php:202` e vários `min-h-[36px]`/`min-h-[40px]`/`py-2`) | `portal/auth/login.blade.php`, `portal/dashboard/index.blade.php`, `portal/pets/*`, `portal/documents/index.blade.php`, `portal/exams/index.blade.php`, `portal/store/cart.blade.php`, `components/portal/page-header.blade.php`, `public/home.blade.php:184` |
| **S6** | 1.3.5 | Campos de dados pessoais (e-mail, nascimento, CEP, endereço, cidade, estado, telefone) sem atributo `autocomplete` | `portal/account/show.blade.php`, `portal/store/cart.blade.php` |
| **S7** | 1.1.1 | Mais de 50 ícones Font Awesome e símbolos decorativos sem `aria-hidden="true"` em subpáginas legadas do Portal e na Home | `portal/{appointments,invoices,medical-records,notifications,orders,pets,prescriptions}/*`, `public/home.blade.php` |

---

## 4. Problemas Moderados Identificados

- **M1 (2.4.1):** `<main id="conteudo-principal">` sem `tabindex="-1"` em `layouts/public.blade.php`, `portal/layouts/app.blade.php` e `public/offline.blade.php`.
- **M2 (1.3.1, 2.5.3, 4.1.2):** `portal-user-pill` sem `aria-current="page"` e com `aria-label` divergente do nome visível; chips de filtro da loja/vacinas sem `aria-current`; breadcrumb da loja sem `<ol><li>`.
- **M3 (1.1.1, 2.4.4):** `alt` redundante em logos ao lado do nome textual da clínica; links repetitivos genéricos ("Detalhes", "Ver", "Saúde", "Ficha", "Baixar PDF", "OK") sem contexto no `aria-label`; links `target="_blank"` sem aviso "(abre em nova aba)"; link duplicado na miniatura de produto na loja.
- **M4 (1.3.1, 3.2.2):** Checkboxes de `notifications/preferences.blade.php` sem `<fieldset><legend>` e input hidden dentro de `<label>`.
- **M5 (CLS/Performance):** Imagens editoriais, logos, fotos de pets e QR codes sem `width`/`height`, `loading="lazy"`, `decoding="async"` e `fetchpriority="high"`.
- **M6 (2.3.3):** `@media (prefers-reduced-motion: reduce)` não incluía `animation-iteration-count: 1 !important` e `.fa-spin { animation: none !important; }` para interromper spinners infinitos.
