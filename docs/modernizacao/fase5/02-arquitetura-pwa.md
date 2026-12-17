# Arquitetura PWA — Fase 5 (Amigo Bicho / VetEssence)

- **Branch:** `feature/phase5-pwa`
- **Base:** `feature/phase4-tutor-portal-redesign` (`abac5c5`)
- **Princípio Arquitetural:** Zero aplicação paralela, zero API separada, zero banco de dados duplicado. Toda a PWA integra-se diretamente ao monolito Laravel 13 existente.

---

## 1. Visão Geral dos Componentes

```text
Navegador (Android / iOS / Windows / macOS)
 ├── public/manifest.webmanifest          → Identidade instalável + 10 ícones PNG (any + maskable)
 ├── public/img/pwa/*                     → Ícones 72..512px, maskable 192/512px, apple-touch-icon 180px
 ├── public/sw.js                         → Service Worker v1.1.0 (zero cache HTML de sessão/CSRF; apenas estáticos + /offline stateless)
 ├── public/css/pwa.css                   → UI de instalação, atualização e conectividade (zero CDN)
 ├── public/js/pwa.js                     → Controlador de registro SW, install prompt, online/offline, logout
 └── Laravel Backend
      ├── app/Http/Middleware/PortalNoStoreHeaders.php  → Cache-Control: no-store, private global p/ /, /loja*, /instalar-app e /portal/*
      ├── app/Http/Controllers/Public/PwaController.php → GET /offline (stateless/public), GET /instalar-app (no-store), GET /pwa/health (no-store)
      ├── resources/views/public/offline.blade.php      → Página offline estática, pública, 100% zero-CDN
      ├── resources/views/public/install.blade.php      → Guia multiplataforma honesto de instalação
      ├── resources/views/layouts/public.blade.php      → Site + Loja conectados ao manifesto, SW e pwa.js
      └── resources/views/portal/layouts/app.blade.php  → Portal conectado ao manifesto, SW, pwa.js e sinal de logout
```

---

## 2. Fluxos Integrados

1. **Instalação Contextual:**
   - Em navegadores que emitem `beforeinstallprompt` (Chrome/Edge Android, Windows e macOS), `pwa.js` intercepta o evento, exibe convite discreto (suprimido por 14 dias se dispensado) e habilita `#pwa-install-native-btn` em `/instalar-app`.
   - Em Safari iOS/iPadOS, nunca promete instalação automática: orienta explicitamente *Compartilhar → Adicionar à Tela de Início*.
   - Em modo já instalado (`display-mode: standalone` ou `navigator.standalone === true`), oculta convites de instalação.
2. **Atualização Controlada do Service Worker:**
   - `install` realiza precache sem `skipWaiting()` automático para não misturar HTML/CSS/JS incompatíveis em abas ativas.
   - Ao detectar `registration.waiting` ou `updatefound` → `installed`, `pwa.js` apresenta banner de nova versão.
   - Se um formulário mutável estiver com edição em andamento (`isFormDirty`), alerta o usuário antes de recarregar.
   - Somente quando o usuário confirma *"Atualizar agora"*, envia `{ type: 'SKIP_WAITING' }` ao SW e recarrega no `controllerchange`.
3. **Recuperação de Conexão:**
   - Eventos `offline`/`online` + ping real em `GET /pwa/health` (`Cache-Control: no-store`) atualizam o estado visual.
   - Envios de formulários mutáveis (`POST`/`PUT`/`PATCH`/`DELETE`) enquanto `!navigator.onLine` são bloqueados com aviso claro — **sem simular sucesso** e **sem reenvio automático** ao reconectar (evitando pagamentos, pedidos ou agendamentos duplicados).

---

## 3. Avaliação Técnica de Notificações Push (Web Push / VAPID)

### 3.1 Viabilidade e Arquitetura Recomendada
- **Suporte:** Chrome/Edge (Android, Windows, macOS), Firefox, Safari 16.4+ no iOS (exige PWA instalada na Tela de Início).
- **Pré-requisitos operacionais ainda não provisionados:** par de chaves criptográficas **VAPID** (`VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY`), tabela de inscrições (`push_subscriptions`) com consentimento explícito LGPD e revogação automática no logout, e worker de fila ativo em produção.
- **Regra obrigatória de privacidade para futura ativação:**
  - **NUNCA** incluir diagnósticos, nomes de exames, laudos, medicações ou dados pessoais no payload de notificação push nem na tela bloqueada.
  - Utilizar exclusivamente texto genérico: *"Você tem uma atualização no Amigo Bicho. Acesse sua conta para consultar."*
  - Integrar à central existente (`PortalNotificationService`) respeitando opt-in/opt-out para evitar duplicação com WhatsApp.
- **Estado atual:** **Preparação documental concluída; ativação operacional pendente de chaves VAPID e infraestrutura de produção.** Nenhuma notificação push falsa ou simulada foi criada.

---

## 4. Dependências Externas e Desempenho

- **Site Institucional, Loja Pública, `/offline`, `/instalar-app`, `pwa.css`, `pwa.js` e ícones:** **100% locais e livres de CDN** (zero Tailwind Play CDN, zero Font Awesome CDN), operando com carregamento rápido e disponibilidade offline garantida.
- **Portal do Tutor (`portal/layouts/app.blade.php`):** Carrega `amigobicho-design-system.css`, `portal.css`, `pwa.css` e `pwa.js` localmente; mantém Google Fonts com `display=swap` (fallback instantâneo para Georgia/system-ui) e ainda utiliza Tailwind Play CDN / Font Awesome CDN nas 28 views Blade legadas/modernizadas. A eliminação definitiva desses CDNs no Portal depende de compilar o bundle local (`npm ci && npm run production` gerando CSS compilado + webfonts locais em `public/`), preservada como pendência técnica transparente para não comprometer o layout validado da Fase 4.
