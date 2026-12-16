# Encerramento Técnico da Etapa de Desenvolvimento — Fase 5 (PWA)

- **Data:** 2026-12-16
- **Branch:** `feature/phase5-pwa` (criada a partir da Fase 4 aprovada `abac5c5`)
- **Status atual:** **Pronta para revisão humana** (implementação concluída e testes automatizados aprovados; homologação em dispositivos reais/HTTPS e integrações externas permanecem pendentes; **NÃO autorizada para produção nem merge em `main`**).

---

## 1. Distinção Transparente de Estágios

| Dimensão | Situação |
|---|---|
| **Implementação técnica (código, manifesto, ícones, SW, offline, instalação, headers de segurança, documentação)** | **Concluída** na branch `feature/phase5-pwa`. |
| **Testes automatizados (SQLite + MySQL 8.0 InnoDB + Node.js Service Worker)** | **Aprovados em CI real** (ver Run final do GitHub Actions no relatório consolidado). |
| **Testes manuais em dispositivos físicos (Android, iOS, Windows, macOS em HTTPS)** | **Pendentes de homologação** (apenas renderização headless Chrome desktop/mobile validada neste ambiente). |
| **Homologação externa (PSP PIX real, WhatsApp Cloud API real, VAPID Web Push, MariaDB se aplicável)** | **Pendentes** de credenciais e ambiente de homologação. |
| **Merge em `main` / Deploy / Produção** | **NÃO AUTORIZADOS** — `main` permanece intacta em `905b3eb` e PR `#2` permanece aberta em Draft. |

---

## 2. Limitações Conhecidas e Próximos Passos Recomendados (Mediante Aprovação)

1. **Dependências CDN no Portal do Tutor:** Enquanto Site Público, Loja Pública, `/offline`, `/instalar-app` e o shell PWA (`pwa.css`, `pwa.js`) são 100% locais e zero-CDN, o layout do Portal do Tutor ainda carrega Tailwind Play CDN e Font Awesome CDN. Recomenda-se compilar localmente via `npm ci && npm run production` em etapa dedicada antes da ida à produção.
2. **Web Push (VAPID):** Arquitetura e regra de privacidade (mensagem genérica sem dados clínicos na tela bloqueada) documentadas; ativação operacional pendente de provisionamento de chaves VAPID e fila dedicada.
3. **Homologação em HTTPS real:** Service Workers e `beforeinstallprompt` exigem HTTPS válido em produção; executar o checklist de `06-testes-e-homologacao.md` em ambiente de staging HTTPS antes de qualquer liberação.
