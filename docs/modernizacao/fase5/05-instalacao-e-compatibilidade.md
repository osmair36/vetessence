# Guia de Instalação e Matriz de Compatibilidade — Fase 5

---

## 1. Fluxo de Instalação Implementado

- **Página dedicada:** `/instalar-app` (`resources/views/public/install.blade.php`), acessível pelo rodapé do Site Institucional, Loja Pública, Portal do Tutor e página `/offline`.
- **Convite contextual não intrusivo:**
  - Em navegadores que disparam `beforeinstallprompt`, exibe um cartão discreto no canto inferior com botões *"Instalar agora"* e *"Agora não"*.
  - Ao dispensar, grava apenas o timestamp `ab_pwa_install_dismissed_at` em `localStorage`, suprimindo o convite por **14 dias**.
  - Ao detectar instalação ativa (`display-mode: standalone` ou `navigator.standalone === true`), oculta convites e informa que o app já está instalado.
  - Em Safari iOS, exibe orientação manual honesta sem botão falso de instalação automática.

---

## 2. Matriz de Compatibilidade por Plataforma e Navegador

> **Nota de transparência:** A compatibilidade abaixo documenta o comportamento esperado segundo as especificações dos navegadores e os recursos implementados no código. Testes físicos em aparelhos reais Android, iOS e macOS continuam obrigatórios na etapa de homologação (não são declarados concluídos sem execução física).

| Plataforma | Navegador | Instalação | Atualização SW | Offline Público | Limitações Conhecidas |
|---|---|---|---|---|---|
| **Android** | Chrome / Edge | **Automática via `beforeinstallprompt`** + menu do navegador; usa ícones `192`/`512` e `maskable`. | Banner controlado (`SKIP_WAITING`). | Suportado exclusivamente para estáticos públicos e página stateless `/offline` (zero cache de HTML de sessão/CSRF). | Requer **HTTPS** em produção (ou `localhost` em desenvolvimento). |
| **iOS / iPadOS** | Safari | **Manual** (*Compartilhar → Adicionar à Tela de Início*); utiliza `apple-touch-icon.png` (`180x180`) e `apple-mobile-web-app-capable`. | Banner controlado ao reabrir o app. | Suportado (estáticos + `/offline`), sujeito à política de evicção de cache do WebKit após períodos prolongados sem uso (~7 dias). | Não suporta `beforeinstallprompt`. Web Push futuro exige iOS 16.4+ e app instalado na Tela de Início. |
| **Windows** | Edge / Chrome | **Automática via `beforeinstallprompt`** ou ícone na barra de endereços (janela `standalone` com `theme_color #163026`). | Banner controlado (`SKIP_WAITING`). | Suportado (estáticos + `/offline`). | Verificado localmente em headless Chrome Windows (`1440px` e `500px`); instalação interativa requer teste manual em HTTPS. |
| **macOS** | Chrome / Edge | **Automática via `beforeinstallprompt`** ou ícone na barra de endereços. | Banner controlado. | Suportado (estáticos + `/offline`). | Requer validação manual em macOS físico na homologação. |
| **macOS** | Safari 17+ | **Manual** (*Arquivo → Adicionar ao Dock*). | Banner controlado. | Suportado (estáticos + `/offline`). | Não suporta `beforeinstallprompt`; requer validação manual em macOS físico. |
