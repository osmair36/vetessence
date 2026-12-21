# PWA

- Service Worker: sem cache de HTML de sessão; apenas estáticos públicos e `/offline` validado (10 testes Node passam).
- Correção: `public/js/pwa.js` não recarrega a página na primeira ativação (`clients.claim()`), somente após atualização solicitada pelo usuário (`hadControllerAtBoot` / `updateRequestedByUser`). Verificado em Playwright (1 navegação de frame, controlador ativo, estado `activated`) e por teste Node.
- Rotas do portal e páginas com CSRF enviam `no-store, private` (`Phase5PwaTest`).

## Pendente (exige hardware/HTTPS)
Instalação em Android, iOS e desktop reais, HTTPS de homologação, atualização do SW em produção, volta de conexão, troca de tutor em aparelho real.
