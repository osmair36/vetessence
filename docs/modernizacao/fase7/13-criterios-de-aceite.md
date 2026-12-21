# Critérios de Aceite

Legenda: ✅ comprovado automaticamente · ⚠️ parcial · ⏳ pendente externo · ❌ não atendido

| # | Critério | Estado |
|---|---|---|
| 1 | Branch correta, `main` intacta, sem merge/deploy | ✅ |
| 2 | axe WCAG 2.2 AA sem violações nas 36 rotas | ✅ |
| 3 | Reflow 320 px sem rolagem horizontal (4 rotas) | ✅ |
| 4 | Leitores de tela | ⏳ |
| 5 | Navegação por teclado completa | ⚠️ (parcial) |
| 6 | CWV em laboratório local | ⚠️ (LCP 1,7–2,8 s sob Slow 4G; INP não medido) |
| 7 | Lighthouse/CWV de campo em HTTPS | ⏳ |
| 8 | Paginação de listas extensas do portal | ✅ |
| 9 | Eliminação de consultas de schema repetidas | ✅ |
| 10 | MySQL 8.0 migrations up/down | ✅ |
| 11 | MySQL 8.0 suítes de testes (CI) | ✅ |
| 12 | MariaDB | ⏳ |
| 13 | Privacidade/IDOR/OTP/sessão (testes) | ✅ |
| 14 | Dependências sem vulnerabilidades críticas/altas | ❌ (ver 12, R1/R2) |
| 15 | Backup e restauração | ⚠️ (ver 08) |
| 16 | PWA: SW seguro, sem reload espúrio | ✅ |
| 17 | PWA em dispositivos reais | ⏳ |
| 18 | PIX/PSP e WhatsApp reais | ⏳ |
| 19 | Web Push/VAPID | ❌ não implementado |
| 20 | CI SQLite + MySQL verdes no commit final | ✅ (run #24 em `82d2621`; os commits documentais posteriores devem ser reconferidos) |
