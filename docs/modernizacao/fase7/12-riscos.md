# Registro de Riscos

| ID | Sev. | Risco | Estado |
|---|---|---|---|
| R1 | P1 | `composer audit`: 2 críticos + 26 altos em dependências de produção (Laravel 13.9.0 desatualizado, jmespath, guzzle, symfony, commonmark) | Aberto — **bloqueador para produção** até atualizar e regredir |
| R2 | P1 | `tinymce` (alto) e `moment` (moderado) | Aberto |
| R3 | P1 | PIX/PSP e WhatsApp reais não homologados | Aberto (depende de credenciais) |
| R4 | P2 | Web Push/VAPID não implementado | Aberto (funcionalidade ausente) |
| R5 | P2 | Sem testes em dispositivos reais, leitores de tela e Lighthouse HTTPS | Aberto |
| R6 | P2 | `EXPLAIN` feito com tabelas vazias; `Using filesort` em consultas de listagem | Reavaliar com volume real |
| R7 | P2 | MariaDB não validada | Aberto se for adotada |
| R8 | P3 | Prova de restauração de dados alterados só no teste PHPUnit (ver 08) | Aberto |
| R9 | P3 | Navegação por teclado completa não verificada manualmente (Enter/Escape do reagendamento OK no Playwright) | Verificar manualmente |
| R10 | P3 | `APP_DEBUG=true` no `.env` local | Garantir `false` em produção |

Nenhum P0 identificado nas verificações realizadas.
