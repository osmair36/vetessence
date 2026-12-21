# 08 — Homologação do PWA

- **Manifesto e ícones (`any` e `maskable`):** validados por `Phase5PwaTest` — APROVADO.
- **Política de cache segura (`public/sw.js`):** 10/10 testes Node (`tests/Pwa/service-worker.test.mjs`), garantindo que nenhum HTML com CSRF/sessão/dados clínicos é armazenado, `/offline` é estático, `CLEAR_PRIVATE_STATE` limpa caches no logout e `public/js/pwa.js` **não** dispara reload espúrio na primeira ativação (`hadControllerAtBoot` / `updateRequestedByUser`) — APROVADO.
- **Cabeçalhos `no-store, private`:** validados em todas as rotas do portal e páginas com sessão — APROVADO.
- **Instalação/atualização em Android Chrome, iOS Safari, Edge/Chrome Desktop e macOS Safari sob HTTPS real:** **BLOQUEADO POR DEPENDÊNCIA EXTERNA** (requer dispositivos físicos e domínio HTTPS).
- **Web Push / VAPID:** **NÃO EXECUTADO** (funcionalidade não implementada no código).
