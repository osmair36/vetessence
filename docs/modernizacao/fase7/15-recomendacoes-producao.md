# Recomendações antes de qualquer publicação (exigem autorização humana)

1. Atualizar dependências com `composer audit` crítico/alto (Laravel ≥ versão corrigida, guzzle, symfony, commonmark, jmespath) em branch própria, com regressão completa SQLite + MySQL.
2. Atualizar `tinymce` e `moment` (`npm audit fix` revisado) e reconstruir os assets.
3. Homologar PIX/PSP e WhatsApp Cloud API com credenciais de sandbox.
4. Decidir se Web Push entra no escopo; se sim, implementar e testar.
5. Testar PWA em Android, iOS e desktop sob HTTPS; rodar Lighthouse.
6. Teste manual com NVDA/VoiceOver/TalkBack e revisão do teclado e do teclado em todas as telas.
7. Repetir `EXPLAIN` com volume realista; avaliar índices para os `filesort`.
8. Produção: `APP_ENV=production`, `APP_DEBUG=false`, backup MySQL testado, `DB_STRICT_MODE=true`.
9. Branch protection em `main` exigindo os dois jobs do CI.
