# Fase 2 (Etapa 3) — Guia dos Protótipos Interativos e Decisões de Design

**Projeto:** Amigo Bicho / VetEssence  
**Branch de origem:** `feature/phase2-visual-prototypes` (baseada em `feature/audit-security-corrections` / `313010c`)  
**Status:** `APROVADO PELO RESPONSÁVEL DO PROJETO` *(identidade visual, design system e protótipos formalmente aprovados pelo responsável humano em 2026-12-16, servindo de direção visual oficial para as Fases 3 e 4; sem autorização automática de deploy em produção)*

---

## 1. Como Navegar nos Protótipos Interativos

Todos os protótipos são arquivos HTML/CSS/JS autônomos e responsivos (desktop e mobile), interligados por uma barra superior discreta de troca de módulo. Basta abrir qualquer um diretamente no navegador:

1. **Hub & Catálogo do Design System:** `docs/modernizacao/fase2/prototypes/design-system.html`
2. **A. Site Institucional Público (`/`):** `docs/modernizacao/fase2/prototypes/site-institucional.html`
   - Página inicial com Hero editorial + fotografia natural, métricas de confiança clínica, seção de **Serviços**, **Apresentação da Clínica e Corpo Clínico** (Dra. Joelma Scarabelli Neves e Dra. Danieli Cristiane Martins Hafemann CRMV 10554), banner de ecossistema integrado e formulário de **Contato e Agendamento**.
3. **B. Loja Virtual Pública Integrada (`/loja`):** `docs/modernizacao/fase2/prototypes/loja-virtual.html`
   - Catálogo navegável sem login prévio, busca em tempo real, filtro por **Categorias** em chips horizontais, **Listagem de Produtos e Serviços**, modal interativo de **Detalhe do Produto** e **Carrinho** deslizante com alteração de quantidade, alternância Retirada Grátis vs Entrega Taxa Fixa (R$ 15,00) e chamada para checkout via **WhatsApp OTP + PIX**.
4. **C. Portal do Tutor Mobile-First / PWA (`/portal`):** `docs/modernizacao/fase2/prototypes/portal-tutor.html`
   - 6 seções navegáveis (Desktop topbar + Mobile bottom navigation):
     - **Dashboard:** saudação personalizada, alerta de reforço vacinal, KPIs clicáveis, pets, último exame publicado em PDF, próxima consulta e pedido ativo.
     - **Meus Pets:** listagem + formulário expansível de **Cadastro de Novo Pet** funcional no protótipo.
     - **Saúde & Prontuários:** linha do tempo filtrável (Exames PDF, Vacinas, Receitas com QR e Certificados Sanitários), destacando explicitamente o selo *"Publicado pela Clínica"* da Fase 1.
     - **Consultas & Agendamentos:** listagem de agendamentos + seletor interativo de data e grade de horários com horários indisponíveis riscados.
     - **Loja & Pedidos:** histórico de pedidos PIX (pronto para retirada e aguardando conferência de entrega) integrado à Loja Virtual.
     - **Notificações:** central com marcação individual/lote como lida + switches de preferências LGPD (WhatsApp, E-mail e Portal).
   - Inclui ainda modal demonstrativo **"Demo Login OTP"** (código de 6 dígitos via WhatsApp, sessão absoluta de 30 dias, sem senha).

---

## 2. Capturas de Tela Geradas (Desktop `1440px` e Mobile `500px` / PWA)

| Arquivo | Tela / Fluxo | Viewport |
|---|---|---|
| `screenshots/01-design-system-desktop.png` | Design System (paleta, tipografia, hub) | Desktop |
| `screenshots/02-site-institucional-desktop.png` | Site Institucional — Hero + Serviços | Desktop |
| `screenshots/03-loja-virtual-desktop.png` | Loja Virtual — Banner, Busca, Categorias e Catálogo | Desktop |
| `screenshots/04-loja-carrinho-desktop.png` | Loja Virtual — Drawer do Carrinho (Retirada/Entrega) | Desktop |
| `screenshots/05-loja-detalhe-desktop.png` | Loja Virtual — Modal de Detalhe do Produto | Desktop |
| `screenshots/06-portal-dashboard-desktop.png` | Portal do Tutor — Dashboard | Desktop |
| `screenshots/07-portal-saude-desktop.png` | Portal do Tutor — Saúde, Prontuários e Exames PDF | Desktop |
| `screenshots/08-portal-consultas-desktop.png` | Portal do Tutor — Consultas e Grade de Horários | Desktop |
| `screenshots/09-site-institucional-mobile.png` | Site Institucional — Mobile-First + Bottom Bar | Mobile |
| `screenshots/10-loja-virtual-mobile.png` | Loja Virtual — Mobile-First + Bottom Bar | Mobile |
| `screenshots/11-portal-dashboard-mobile.png` | Portal do Tutor — Dashboard Mobile PWA | Mobile |
| `screenshots/12-portal-saude-mobile.png` | Portal do Tutor — Saúde & Exames PDF Mobile PWA | Mobile |

---

## 3. Explicação das Principais Decisões de Design

1. **Unificação cromática sob uma família botânica + neutros quentes:** resolve a fragmentação de 4 verdes diferentes do sistema atual (`#051c12`, `#132E27`, `#455e36`, `#1E7E34`) e substitui fundos cinza-frio por **Linho Off-White (`#FAF8F4`)** e **Areia (`#F2ECE1`)**, transmitindo calma e cuidado premium.
2. **Preservação respeitosa da logo existente:** em vez de descartar a identidade querida pelos clientes, `logo-amigobicho.png` foi emoldurada em selo arredondado com borda areia e harmonizada pelo tom **Âmbar Mel (`#D4A253`)**.
3. **Contraste entre autoridade editorial (`Fraunces`) e clareza clínica (`Plus Jakarta Sans`):** títulos orgânicos humanizam a marca, enquanto números tabulares (`tabular-nums`), rótulos limpos e badges de baixa saturação tornam horários, preços, doses e resultados de exames imediatamente escaneáveis.
4. **Mobile-First real pronto para PWA:** bottom navigation fixa de 5 itens com indicador superior limpo, chips roláveis horizontalmente sem quebra desordenada, alvos de toque de `44px`–`48px` e modais que funcionam como *bottom sheets* em celulares.
5. **Privacidade clínica e segurança visíveis como valor de marca:** o Portal do Tutor evidencia de forma acolhedora e transparente os pilares implementados na Fase 1 (acesso sem senha por OTP WhatsApp de 30 dias, selo *"Publicado pela Clínica"* em exames/prontuários, preços validados no servidor e reserva PIX de 30 minutos).
6. **Zero ruptura arquitetural:** todos os componentes dos protótipos foram estruturados com tokens CSS simples (`design-tokens.css`) para tradução direta em `tailwind.config.js` + componentes Blade/Alpine na Fase 3, mantendo 100% do backend Laravel 13 e dos 90 testes automatizados intactos.
