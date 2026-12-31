# Changelog

## [Não versionado] — 2026-12-31

## [v1.41.0] — 2026-12-31

### Bloqueio Global LGPD no WhatsApp, Modelo de Aniversário Item 5, Horário Local dos Backups, Exclusão Segura (SoftDeletes) & Base Limpa de Produção
- **LGPD obrigatório em TODOS os envios WhatsApp:** reforçada a validação explícita de `whatsapp_opt_in === true` em todos os fluxos de disparo (`ProcessBirthdayCampaigns`, `SendAppointmentReminders`, `ProcessRecallCampaigns`, `SendVaccineReminders`, `ProcessCommunicationQueue`, `VaccinationNotificationCenterService`, `VaccinationReminderController`, `NotificationService::sendWhatsAppWithStoreCta` e sincronização em `TutorController`). Nenhum lembrete ou felicitação sai por WhatsApp se o tutor não estiver marcado como "Autorizado pelo tutor" no cadastro.
- **Modelo de Aniversário unificado (Item 5):** `birthday:process` (`ProcessBirthdayCampaigns`) agora renderiza via `VaccinationNotificationCenterService::renderBirthdayMessage()`, obedecendo rigorosamente o modelo **5. Felicitação de Aniversário (Pet)** (`vaccine_reminders.template_birthday`) com o rodapé institucional Amigo Bicho e deduplicação contra a fila e a Central.
- **Horário dos backups alinhado ao relógio do Windows:** corrigido `Carbon::createFromTimestamp($mtime, config('app.timezone'))` em `BackupService::listBackups()`, timestamps de criação/manifesto/dump/upload em `BackupService` e `BackupController`, e `->timezone($tz)` nas rotinas agendadas de `app/Console/Kernel.php`, eliminando o deslocamento de +3h (UTC).
- **Exclusão segura sem afetar históricos (SoftDeletes + `withTrashed()`):** adicionada migration `2026_12_31_120000_enforce_lgpd_opt_in_and_soft_deletes.php` e `SoftDeletes` em `Product`, `MedicalRecord`, `Service`, `Appointment`, `Prescription`, `Exam`, `ParasiteControl`, `Category` e `Supplier`, com `->withTrashed()` nos relacionamentos históricos (`InvoiceItem`, `StockMovement`, `OnlineOrderItem`, `PurchaseOrderItem`, `InventoryCountItem`, `NfeTransfer`, `Vaccination`, `Invoice`, `Prescription`, `InvoiceRefundItem`). Removidos bloqueios de exclusão em `ProductController`, `AppointmentController`, `CategoryController` e `SupplierController`, com liberação automática de SKU ao excluir produto, e adicionados botões **Excluir** nas telas de Produtos, Prontuários, Serviços, Categorias, Fornecedores, Agendamentos, Prescrições, Exames, Controle Parasitário, Planos de Tratamento, Atestados, Cirurgias, Convênios, Departamentos, Cargos, Hospedagens, Termos de Consentimento, Transporte, Solicitações de Laboratório, Exames de Imagem, Planos Alimentares, Odontogramas e Encaminhamentos.
- **Base limpa pronta para operação (`database/database.sqlite`):** preservados integralmente todos os **2.825 tutores**, **4.274 pets** (com 4.244 vínculos `pet_tutor`), **3 usuários autorizados**, dados cadastrais e configurações da clínica **Amigo Bicho** e tabelas de referência do sistema (`INTEGRITY_CHECK: ok`, `0` erros de chave estrangeira); removidos todos os produtos, vacinações, vermífugos, agendamentos, prontuários, exames, controles parasitários, pesos históricos e logs anteriores (`VACUUM` → 4,59 MB).
- **Validação:** 48 testes / 444 asserções PHPUnit aprovados (`LgpdBackupAndSafeDeletionTest`, `WhatsAppFooterAndSchedulerUxTest`, `EnhancementsAndSetupWizardTest`, `MyZapProviderTest`, `NavigationBackAnd3dVisibilityTest`), verificação visual em navegador com 0 erros de console e compilação auditada de `AmigoBicho-Instalador-v1.41.0.exe`.
## [v1.40.0] — 2026-12-29

### Rodapé Institucional WhatsApp, Ícone 3D, Assistente Inicial & Agendador Interno Silencioso (Zero Tela Preta)
- **Rodapé institucional padrão no WhatsApp (`WhatsAppFooterService`):** removido o bloco antigo `Comprar / Agendar Online` e links `/loja/` dos modelos e notificações WhatsApp, substituindo-o por um rodapé institucional harmonioso com identificação/logotipo Amigo Bicho, endereço da clínica (`Rua Rio de Janeiro, 178 - Jardim América • Assis Chateaubriand - PR`), WhatsApp **`(44) 9833-0660`** e e-mail **`amigobicho665@gmail.com`**, pré-cadastrados por padrão na instalação (`AmigoBichoSettingsSeeder`, `BranchSeeder` e migration `2026_12_29_200000_update_whatsapp_footer_defaults_and_clinic_contacts.php`).
- **Botão da Loja Online desativado por padrão:** `OnlineStoreCtaService::isEnabled()` e os formulários de configuração passam a iniciar desmarcados (`false`/`0`).
- **Ícone 3D do WhatsApp na barra superior:** adicionado ícone SVG 3D estilizado do WhatsApp ao botão **Status da Conexão** (`#abWaStatusBtn`), em harmonia visual com o sino 3D dourado de **Lembretes**.
- **Modelos Oficiais da Meta condicionais:** na Central de Lembretes → Configurações e Modelos, a seção **Modelos Oficiais na Meta (WhatsApp Cloud API)** só é exibida quando o provedor ativo for `cloudapi`, e adicionada pré-visualização visual do rodapé padrão institucional.
- **Agendador Interno Nativo (fim definitivo da tela preta no Windows):** criado `php artisan scheduler:daemon` (`RunInternalSchedulerDaemonCommand`), iniciado silenciosamente via `php-win.exe` (subsistema GUI, zero console) junto ao servidor em `installer/iniciar-servidor.ps1` e encerrado em `installer/parar-servidor.ps1`. Corrigido ainda `backup.frequency = every_twelve_hours` em `app/Console/Kernel.php` (`cron('0 */12 * * *')`). As tarefas legadas `AmigoBichoScheduler` e `AmigoBichoVacinas` do Agendador do Windows são removidas automaticamente em `installer/instalar.bat` e no Assistente Inicial.
- **Assistente Inicial atualizado:** Etapa 3 renomeada para **3. Automação Interna** (exibindo status em tempo real do Agendador Interno) e Etapa 4 renomeada para **4. WhatsApp API**, ocultando os campos/botões exclusivos da Meta sempre que outra API (como o MyZap 2.0) estiver selecionada.
- **Testes automatizados:** 43 testes / 404 asserções aprovados (`WhatsAppFooterAndSchedulerUxTest`, `EnhancementsAndSetupWizardTest`, `MyZapProviderTest`, `NavigationBackAnd3dVisibilityTest`), mais validação real do ciclo `iniciar-servidor.ps1` / `parar-servidor.ps1` no Windows e compilação auditada de `AmigoBicho-Instalador-v1.40.0.exe`.
## [v1.39.3] — 2026-12-29

### Correção Crítica no Empacotamento de `myzap\node_modules` no Instalador Windows
- Corrigida a regra `[Files]` do `installer/setup.iss`: o padrão `Excludes: "node_modules\*"` do Inno Setup excluía recursivamente `myzap\node_modules\*` e `myzap\runtime\node\node_modules\*`, fazendo o MyZap falhar silenciosamente ao iniciar no cliente (`Cannot find module 'dotenv'`). Agora `myzap\node_modules\*`, `myzap\runtime\node\*` e `myzap\runtime\browser\*` possuem entradas dedicadas explícitas sem exclusão.
- Adicionada auditoria automática pós-compilação em `installer/build-installer.ps1` que verifica no log do ISCC a inclusão de `myzap\node_modules\` (`>= 1000` arquivos), `node.exe` e `chrome.exe`, falhando o build se algum deles estiver ausente.
- Adicionado redirecionamento de `stderr` do boot em `myzap/iniciar-myzap.ps1` (`myzap\logs\supervisor-boot.err.log`) com exibição imediata no console caso o health check expire.
- Recompilados `AmigoBicho-Instalador-v1.39.3.exe` e `MyZap_AmigoBicho_COMPLETO.zip`.
## [v1.39.2] — 2026-12-29

### Correção de Inicialização no Windows (`iniciar.bat`, `parar.bat` e isolamento da porta `3333` do MyZap)
- Corrigido erro de sintaxe do `cmd.exe` em `iniciar.bat` (`... foi inesperado neste momento`) causado por parênteses literais `(MyZap 2.0)` dentro de bloco `if (...)`, e migrado o controle de PID do servidor Laravel para scripts PowerShell dedicados (`installer/iniciar-servidor.ps1` e `installer/parar-servidor.ps1`), eliminando problemas com caminhos contendo espaços (`C:\Amigo Bicho`).
- Corrigida colisão de variável de ambiente `PORT=8181` herdada pelo processo filho do MyZap: `iniciar.bat` passou a usar `APP_PORT=8181`, `myzap/iniciar-myzap.ps1` limpa `Env:PORT` antes de iniciar o supervisor e `myzap/config.js`, `myzap/index.js` e `myzap/scripts/api.js` carregam `myzap/.env` com `override: true`, garantindo que o MyZap suba exclusivamente em `127.0.0.1:3333` e o Laravel em `0.0.0.0:8181`.
- Validado ponta a ponta no Windows (`iniciar.bat` → MyZap `3333` + Laravel `8181` ativos → `parar.bat` encerrando ambos os PIDs de forma limpa) e recompilados `AmigoBicho-Instalador-v1.39.2.exe` e `MyZap_AmigoBicho_COMPLETO.zip`.
## [v1.39.1] — 2026-12-29

### Correção do script Inno Setup 6 (`setup.iss`)
- Removidas referências inexistentes a `wizard-sidebar.bmp`/`wizard-header.bmp` em `installer/setup.iss`, restaurando `UninstallDisplayIcon` e `MinVersion=10.0` e compilando `AmigoBicho-Instalador-v1.39.1.exe` + `MyZap_AmigoBicho_COMPLETO.zip`.
## [v1.39.0] — 2026-12-29

### Integração Definitiva da MyZap 2.0 (WhatsApp Local Offline, Botão Global na Barra Superior e Instalador Autossuficiente)
- **Serviço local MyZap 2.0 endurecido (`myzap/`):** bind exclusivo em `127.0.0.1` com validação TCP de loopback (`127.0.0.1`/`::1`), exigência de `apitoken` + `sessionkey` com comparação `timingSafeEqual` em todas as rotas protegidas, geração exclusiva de segredos CSPRNG (`TOKEN`, `SESSION_KEY`, `SESSION_NAME`) por instalação (`scripts/gerar-env.js`), `logQR: false`, expiração automática de QR (90s), proteção anti-SSRF e anti-path-traversal (`lib/media-guard.js`), remoção de dependências vulneráveis (`url-exists`/`async-get-file` → `0 vulnerabilities` no `npm audit --omit=dev`), supervisor com lock/PID exclusivo e rotação limitada de logs (`scripts/supervisor.js` + `scripts/parar.js`).
- **Empacotamento offline integral:** Node.js `v24.24.0` LTS (`win-x64`, SHA-256 validado), `263` pacotes npm de produção (`npm ci --omit=dev`), e Chrome for Testing `159.0.8154.112` (`win64`, SHA-256 validado) em `myzap/runtime/browser/`, verificados antes do build por `myzap/verificar-build.ps1` e `installer/build-installer.ps1`.
- **Botão global "Status da Conexão" na barra superior:** criado `<x-whatsapp-status-button />` imediatamente à esquerda do sino **Lembretes de Banho e Tosa**, com texto acessível (`Status da Conexão — Conectado` verde / `Status da Conexão — Desconectado` vermelho), polling autenticado via `GET /whatsapp/status-global` (4s, `AbortController`, sem expor porta `3333` ao navegador), popover com telefone/nome e ação **Desconectar** (`can:configuracoes` + CSRF) quando conectado, e redirecionamento direto para `/configuracoes/notificacoes?tab=whatsapp` quando desconectado.
- **MyZap como provedor WhatsApp padrão:** `NotificationService`, `NotificationConfigController`, `SetupWizardController`, `SetupWizardService`, `AmigoBichoSettingsSeeder`, `installer/bootstrap.php` e migration `2026_12_29_140000_set_default_whatsapp_provider_to_myzap.php` adotam `myzap` automaticamente quando não houver escolha explícita prévia, mantendo compatibilidade total com provedores antigos e preservando itens pendentes em fila (`ProcessCommunicationQueue` e `VaccinationNotificationCenterService`) enquanto desconectado.
- **Ciclo de vida Windows seguro (PID-targeted):** `iniciar.bat` sobe o MyZap antes do Laravel na porta única `8181` e grava `storage/logs/server.pid`; `parar.bat` e `installer/setup.iss` encerram apenas os PIDs do Amigo Bicho (removido `taskkill /IM php.exe`), com opção de preservar dados na desinstalação.
- Gerados pacote completo `MyZap_AmigoBicho_COMPLETO.zip` e instalador Windows `AmigoBicho-Instalador-v1.39.0.exe`.
## [v1.38.2] — 2026-12-25

### Imagens Decorativas Não-Clicáveis no Dashboard e Limpeza de Usuários do Sistema
- **Imagens decorativas estáticas:** removidos os links (`<a>`), tooltips e efeitos de `:hover` de `logo-amigo-bicho-3d.png` (barra superior) e `banner-pets-sidebar.jpg` (menu lateral) em `resources/views/layouts/adminlte.blade.php`, aplicando `pointer-events: none`, `cursor: default`, `user-select: none` e `draggable="false"` para que funcionem apenas como elementos visuais estáticos sem qualquer ação ao passar o mouse ou clicar.
- **Usuários autorizados com login ativo:** criada e aplicada a migration `2026_12_25_090000_keep_only_authorized_login_users.php`, mantendo exclusivamente os 3 usuários autorizados com `is_active = true` e `can_login = true` (`Super Administrador — super@vet.com`, `Dra. Joelma Scarabelli Neves — Veterinário` e `Danieli Cristiane Martins Hafemann — Veterinário`) e deletando permanentemente todos os demais usuários do sistema com preservação de integridade referencial.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.38.2.exe`).
## [v1.38.1] — 2026-12-24

### Nova Logo 3D Centralizada na Barra Superior e Banner de Pets no Menu Lateral
- **Barra Superior (Topbar):** adicionada a nova logo 3D (`public/img/logo-amigo-bicho-3d.png`, PNG com fundo transparente e sombra suave preservada) centralizada horizontal e verticalmente no espaço entre os botões **Manual** e **Lembretes** (`#navbar-brand-logo-center` em `resources/views/layouts/adminlte.blade.php`), com `max-height: 44px`, `object-fit: contain` e redimensionamento responsivo suave em telas menores sem quebrar ou sobrepor os botões laterais.
- **Menu Lateral Esquerdo (Sidebar):** substituída a logo antiga redundante pelo novo banner decorativo dos pets (`public/img/banner-pets-sidebar.jpg`) em container com `border-radius: 12px`, proporção preservada (`width: 100%; aspect-ratio: 16 / 10; object-fit: cover; object-position: center;`) e ocultação suave ao recolher o menu lateral (`☰`) mantendo o alinhamento dos ícones.
## [v1.38.0] — 2026-12-24

### Sino 3D Dourado de Notificações (Banho e Tosa) e Menu do Usuário no Topo do Dashboard
- **Sino 3D Dourado no botão "Lembretes":** criado o componente Blade `<x-notificacao-banho-tosa />` (`app/View/Components/NotificacaoBanhoTosa.php`, `resources/views/components/notificacao-banho-tosa.blade.php`) com SVG dourado metálico 3D à esquerda do texto `"Lembretes"` no topo superior direito do Dashboard.
- **Alertas de Banho e Tosa não lidos:** adicionada migration reversível `2026_12_24_170000_add_grooming_alert_read_columns_to_appointments.php` (`grooming_alert_read_at`, `grooming_alert_read_by` e índice composto `appointments_grooming_alert_idx`), escopo `Appointment::unreadGroomingAlerts()`, controller `GroomingNotificationController` e rotas `GET /notificacoes/banho-tosa` e `POST /notificacoes/banho-tosa/marcar-lido`.
- **Animações e leitura assíncrona:** criados `resources/css/notificacao-banho-tosa.css` (importado em `resources/css/app.css`) e `public/css/notificacao-banho-tosa.css` com badge circular vermelho pulsante (`#EF4444` com borda branca), badalada periódica (`abBellSwing`) e brilho dourado (`abBellGoldenGlow`) quando há agendamentos não lidos; ao marcar como lido (individual ou todos) via `fetch` assíncrono, o contador zera e o sino volta imediatamente ao estado neutro sem recarregar a página.
- **Menu do Usuário atualizado:** em `resources/views/layouts/adminlte.blade.php`, o botão `#navbar-user-menu-btn` passa a exibir o login completo do usuário atual (ex.: `super@vet.com ▾`) e foi removido o item `"Manual do Sistema"` de dentro do dropdown do menu do usuário (mantendo apenas o botão independente `"Manual"` no topo esquerdo do Dashboard).
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.38.0.exe`).
## [v1.37.0] — 2026-12-24

### Interações 3D: Hover Menta 80% e Clique Onda 3D no Menu Lateral e Dashboard
- Criados `resources/css/interactive-3d.css` (importado em `resources/css/app.css`) e `public/css/interactive-3d.css`, e `resources/js/interactive-3d.js` (importado em `resources/js/app.js`) e `public/js/interactive-3d.js`, compilados via `npm run production` (Laravel Mix) e carregados em `resources/views/layouts/adminlte.blade.php`.
- **Pré-seleção (Hover Menta 80%):** iluminação menta (`#10b981` / `#6ee7b7` com brilho `rgba(16, 185, 129, 0.80)`), elevação 3D sutil e destaque de borda nos itens do menu lateral (`.ab-sidebar-item`) e em todos os cards de métricas, avisos, abas e botões interativos do Dashboard (`.ab-dashboard-card`).
- **Confirmação de Seleção (Clique — Onda 3D):** delegação global `pointerdown` compatível com Blade, AJAX, Livewire e Alpine.js, executando afundamento tátil 3D (`.ab-clicking`) + onda de luz radial (`.ab-ripple-wave`) a partir das coordenadas exatas do clique, com destaque menta na rota ativa da sidebar.
- Respeito integral ao botão **3D ligado / 3D desligado** (`html[data-k3d="on"]` / `off`), acessibilidade `prefers-reduced-motion: reduce` e isolamento total de `z-index` com dropdowns, busca global, flyout e modais.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.37.0.exe`).
## [v1.36.0] — 2026-12-24

### Busca Global + Atalhos de Balcão no Cabeçalho do Dashboard
- Criado o componente modular `resources/views/dashboard/_quick_search_bar.blade.php` e integrado ao cabeçalho do Dashboard (`resources/views/dashboard.blade.php`), posicionado entre a saudação e os botões de data / `+ Novo atendimento`.
- Implementada a **Busca Global em tempo real** (`GET /dashboard/quick-search` em `DashboardController::quickSearch`), pesquisando **Pets** e **Tutores** por nome, raça, telefone ou CPF (inclusive apenas dígitos), com respeito a permissões (`pets` / `tutores`), dropdown flutuante com navegação por teclado (`ArrowDown`/`ArrowUp`/`Enter`/`Esc`) e atalho **`Ctrl+F` / `Cmd+F`** (e `/`).
- Adicionados os 3 botões de **Atalhos de Balcão** em pílula pastel com efeito neumórfico/Relevo 3D alinhados ao visual do Dashboard (`+ Novo Pet` verde pastel, `Venda PDV` azul pastel e `Agendar Vacina` amarelo pastel), com layout Flexbox responsivo em `public/css/dashboard-modernizado.css` e `public/css/relevo.css`.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.36.0.exe`).
## [v1.35.6] — 2026-12-24

### Painel Flutuante (Flyout) para o Menu Lateral Recolhido
- Criado o script `public/js/menu-recolhido.js` e incluído em `resources/views/layouts/adminlte.blade.php` logo após `adminlte.min.js`.
- Em telas a partir de `992px` com o menu lateral recolhido (`body.sidebar-collapse`), a barra permanece fixa em `4.6rem` (`sidebar-no-expand`) exibindo apenas os ícones dos grupos principais, sem alargar ao passar o mouse e sem listar submenus como fila de ícones.
- Passar o mouse, clicar ou navegar por teclado (`Tab`, `Enter`/`Space`, `ArrowRight`, `ArrowDown`, `ArrowUp`) em um ícone abre o painel flutuante `#flyout-menu` ao lado, com a cor sólida/gradiente do botão correspondente, destaque visual no item ativo, rolagem interna quando necessário e fechamento por `Esc`, clique fora, saída do mouse, redimensionamento ou expansão da barra.
- Ajustados `public/css/sidebar-3d.css`, `public/css/relevo.css` e o bloco inline da marca em `resources/views/layouts/adminlte.blade.php` sob `@media (min-width: 992px)` para eliminar conflitos de hover e preservar intactos o menu expandido e o comportamento mobile (`< 992px`).
## [v1.35.5] — 2026-12-24

### Ajustes de UX no Dashboard, Menu Lateral Recolhido, Barra Superior, 3D Padrão e Telefone da Clínica
- **3D ligado por padrão ao inicializar o sistema:** o controle de efeito 3D passou a usar `sessionStorage` (com limpeza de `localStorage` legado no boot e na tela de login/logout), garantindo que o sistema sempre inicie com **3D ligado** a cada acesso/login, mantendo a alternância livre durante a sessão ativa.
- **Telefone atualizado para `(44) 9833-0660`:** atualizados `database/seeders/AmigoBichoSettingsSeeder.php`, `database/seeders/BranchSeeder.php`, testes correspondentes e adicionada migration reversível `2026_12_24_090000_update_clinic_phone_to_9833_0660.php` para atualizar instalações existentes (`settings.clinic.phone` e `branches.phone`).
- **Menu lateral recolhido ("Alternar Menu Lateral") corrigido e legível:** em `public/css/sidebar-3d.css`, `public/css/relevo.css` e `resources/views/layouts/adminlte.blade.php`, ocultados os submenus e elementos auxiliares no trilho estreito (exibindo apenas os ícones dos grupos com tooltips nativos `title`), e restaurada a expansão flutuante de `250px` ao passar o mouse/focar com todos os rótulos, setas, badges, pesquisa rápida e submenus 100% visíveis.
- **Barra superior direita limpa nas sub-telas:** `Lembretes de Banho e Tosa`, menu do usuário e `Manual` agora aparecem somente no **Dashboard**; nas demais telas do sistema permanece exibido exclusivamente o botão **Sair** no canto superior direito.
- **Botões "Validade dos produtos" e "Pedidos online" no tamanho natural:** ajustado `.dm-notices` em `public/css/dashboard-modernizado.css` e `public/css/relevo.css` (`display: flex; justify-content: space-between;`, `width: auto`), alinhando **Validade dos produtos** à esquerda e **Pedidos online** à direita sem esticamento.
## [v1.35.4] — 2026-12-22

### Notificação Manual Persistida para Aniversariantes (Pets) e Banho & Tosa em Todos os Módulos
- **Aniversariantes (Pets):** corrigida e expandida a funcionalidade **"Marcar como Notificado Manualmente"** (com gravação em `vaccination_reminders` e `notification_logs`, exibição de `"Notificado manualmente — dd/mm/yyyy às HH:mm"`, atribuição do responsável, opção **desfazer** preservando histórico de auditoria e isolamento por ano corrente) na **Central de Lembretes** (`tab=aniversariantes`), no **Dashboard** (`_workspace_right.blade.php` com persistência da aba ativa após envio) e na **Ficha do Pet** (`pets/show.blade.php` com barra rápida, card dedicado e histórico).
- **Banho & Tosa e Agendamentos:** estendida a mesma marcação manual persistida (`"Notificado manualmente — dd/mm/yyyy às HH:mm"` + desfazer + auditoria) para a **Central de Lembretes** (`tab=banho_tosa`), **Dashboard** (`_workspace_left.blade.php` nas sub-abas *Hoje* e *Amanhã e 7 dias*, corrigindo a leitura de `status = manual_notified`), **Quadro Operacional Banho & Tosa** (`grooming-board/index.blade.php`), **Lista de Agendamentos em Tabela** (`appointments/index.blade.php`) e **Detalhes do Agendamento** (`appointments/show.blade.php` com histórico completo de notificações).
- **Modal e Filtro de Mensagens Manuais:** incluída a opção **"WhatsApp (envio manual)"** no modal de notificação manual (`_modals.blade.php`), adicionado o filtro **"Manuais"** e ação **Desfazer** na aba **Mensagens** da Central de Lembretes, e adicionada a suíte automatizada `tests/Feature/ManualNotificationsAcrossModulesTest.php` ao CI (SQLite + MySQL 8.0).
## [v1.35.3] — 2026-12-22

### Ajustes no Rodapé do Receituário, Nova Imagem do Banner Inicial e Instalador Windows v1.35.3
- **Receituário Veterinário:** removido o texto de rodapé `"Documento sujeito à assinatura e carimbo do profissional responsável."` em `resources/views/prescriptions/print.blade.php`.
- **Página Inicial:** substituída a foto principal do quadro direito do banner pela nova arte `pets-logo` (`public/img/editorial/hero-pets-together.{jpg,webp}` e `-768.webp`), ajustada a proporção `1024/624` e o enquadramento centralizado em `public/css/homepage-redesign.css` e removido o selo HTML duplicado em `resources/views/public/home.blade.php`.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.35.3.exe`).
## [v1.35.2] — 2026-12-22

### Novo Efeito Visual "Relevo 3D" no Dashboard e Menu Lateral
- Criada folha de estilo dedicada `public/css/relevo.css` com todos os seletores isolados sob `html.tema-relevo`, sincronizada ao botão existente **3D ligado / 3D desligado** (`#k3dToggleBtn` e `localStorage['vetessence:k3d']`) em `resources/views/layouts/adminlte.blade.php`.
- Aplicado o efeito **Relevo 3D** (blocos com `border-radius: 16px`, gradiente `--topo`/`--fundo`, base de `6px` `--base`, brilho interno superior, sombras sem corte e interação `:hover`/`translate: 0 -2px`, `:active`/`translate: 0 5px` e `:focus-visible`) com espaçamento ampliado conforme especificação de referência em `1920px` (menu lateral 42px/18px/16px, barra superior 64px/34px/20px, faixas 46px, KPIs 80px/22px, painéis brancos 20px de padding, Banho & Tosa 70px/22px e Prevenção 76px/22px×20px), respeitando `prefers-reduced-motion: reduce` e mantendo o modo **3D desligado** 100% preservado.
## [v1.35.1] — 2026-12-22

### Correção de Compatibilidade MySQL 8.0 na Impressão/PDF da Ficha do Pet e Instalador Windows v1.35.1
- Corrigida ordenação de cirurgias em `PetController::print()` e `PetController::pdf()` (`surgery_date` → `scheduled_date`), garantindo compatibilidade integral com MySQL 8.0 InnoDB e SQLite na impressão e geração de PDF da ficha cadastral/clínica do animal.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.35.1.exe`).
## [v1.35.0] — 2026-12-22

### Baixa/Inativação de Ficha de Pet, Controle Manual de Vacinas, Peso em 3 Casas Decimais e Receituário sem QR Code
- **Baixa / Inativação da ficha do animal e silenciamento de avisos futuros:** adicionados campos `notifications_disabled`, `inactivated_at`, `inactivation_reason` e `inactivation_notes` em `pets`, fluxo **Dar Baixa / Inativar Ficha** diretamente na ficha do pet (`pets/show` com suporte a motivo *Falecimento / Óbito* criando `PetDeathRecord` automaticamente, *Transferência*, *Doação* e *Outro*, além de reativação e botão independente para silenciar/reativar avisos). Ao dar baixa ou registrar óbito, todos os lembretes pendentes do animal são cancelados automaticamente e consultas futuras de vacinas, vermífugos, antiparasitários, aniversários e banho/tosa ignoram o animal.
- **Vacinas, vermífugos e antiparasitários — Editar e Excluir:** incluídos botões claros de **Editar** e **Excluir** (com confirmação e limpeza transacional dos lembretes associados) na listagem (`vaccinations/index`), detalhes (`vaccinations/show`), ficha do animal (`pets/show`) e Central de Lembretes (`vaccination-center/index`).
- **Ajuste manual da situação (status) da vacina:** adicionada coluna `manual_status` em `vaccinations` e rota rápida `PATCH /vaccinations/{vaccination}/status` permitindo selecionar manualmente entre **Realizada**, **Avisado**, **Atrasada**, **Planejada** e **Cancelada** diretamente nas telas de listagem, edição, detalhes, ficha do pet e Central de Lembretes.
- **Peso do animal com 3 casas decimais (`0,250 kg`):** ampliadas colunas `pets.weight`, `weight_records.weight` e `weight_records.variation_kg` para `DECIMAL(8,3)`, casts `decimal:3`, normalização de vírgula brasileira (`0,250`), campos com `step="0.001"` e exibição padronizada em 3 casas decimais em toda a aplicação (ficha do pet, controle de peso, prontuários, receituário, impressões e Portal do Tutor).
- **Remoção do QR Code do receituário:** removido o bloco de QR Code e "Verificação digital" de `resources/views/prescriptions/print.blade.php`, centralizando a assinatura do médico veterinário.
## [v1.34.4] — 2026-12-22

### Correção do Instalador Windows em Atualizações Sobre Versões Anteriores
- Adicionada seção `[InstallDelete]` em `installer/setup.iss` para remover automaticamente caches compilados antigos (`bootstrap/cache/*.php`, `storage/framework/views/*.php`) e restos do pacote legado `vendor/simplesoftwareio` antes de aplicar a nova versão.
- Aprimorado `installer/bootstrap.php` para detectar e limpar `bootstrap/cache/packages.php` e `bootstrap/cache/services.php` obsoletos (incluindo referências a `SimpleSoftwareIO\QrCode\QrCodeServiceProvider` ou desatualizados frente a `vendor/composer/installed.json`) e executar `php artisan package:discover` antes de iniciar o servidor ou migrations.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.34.4.exe`).
## [v1.34.3] — 2026-12-22

### Manual Completo Atualizado e Instalador Windows v1.34.3
- Atualizado o Manual Completo de Operação e Novas Funcionalidades em PDF (`docs/manual/Manual-Amigo-Bicho-v1.34.3.pdf`) incorporando as capturas e instruções atualizadas do botão **Manual** no topo após **3D ligado**, **CRM / Carteira** no menu **Financeiro**, **Central Unificada de Agenda (Banho & Tosa / Consultas)**, botão **Voltar** passo a passo até o Dashboard, **Sair** para a Tela Inicial, login isolado da Área da Equipe, ícone linear de **Contato** e Dashboard proporcional.
- Compilado novo Instalador Windows (`AmigoBicho-Instalador-v1.34.3.exe`).
## [v1.34.2] — 2026-12-22

### Reorganização de Menus, Botão Manual no Topo e Central de Agenda Unificada
- **CRM / Carteira movido para Financeiro:** transferido o subitem `CRM / Carteira` do grupo `Cadastros` para dentro do grupo `Financeiro` em `resources/views/layouts/adminlte.blade.php`, atualizando os filtros de visibilidade e abertura automática (`menu-open`).
- **Botão "Manual" no topo após "3D ligado":** removida a seção `DOCUMENTAÇÃO` / `Manual` do menu lateral e adicionado o botão `Manual` (`#navbar-manual-btn`) diretamente na barra superior do Dashboard logo após o botão `3D ligado`.
- **Agenda Unificada no menu Atendimento (prioridade Banho & Tosa):** unificados os 3 itens anteriores (`Agenda Consolidada`, `Agendamentos` e `Agenda Banho & Tosa`) em um único item `Agenda & Banho/Tosa`, abrindo diretamente na **Central de Agenda** (`resources/views/scheduling/_unified_tabs.blade.php`) com **Banho & Tosa** como aba prioritária e navegação em abas para **Consultas & Agendamentos** e **Agenda Consolidada (Equipe & Recursos)**, além de atalhos diretos para `+ Agendar Banho & Tosa`, `+ Nova Consulta`, Painel de Fluxo, Lista de Espera e Salas/Recursos.
## [v1.34.1] — 2026-12-22

### Ajustes de Navegação, Autenticação, Ícone Contato e Proporção do Dashboard
- **Botão "Voltar" passo a passo até o Dashboard:** aprimorada a pilha de navegação em `public/js/smart-back.js` (ancorada na raiz da área `/dashboard`, eliminando loops via `document.referrer` e incluindo `/servicos`, `/a-clinica` e `/contato` na área pública) para retroceder tela a tela até retornar ao Dashboard.
- **Botão "Sair" redirecionando para a Tela Inicial:** atualizado `AuthenticatedSessionController::destroy()` para redirecionar o encerramento de sessão da equipe diretamente para `/` (`route('home')`).
- **Isolamento do login da Área da Equipe (sem desvio para o Portal do Tutor):** `AuthenticatedSessionController::create()` e `store()` agora sanitizam `url.intended`, ignorando destinos de `/portal/*` e `/loja/*` herdados da navegação pública e direcionando o login administrativo corretamente para `/dashboard` (ou rota administrativa válida).
- **Ícone do botão "Contato" legível:** substituído o envelope sólido por ícone linear de alta definição em `resources/views/layouts/public.blade.php`.
- **Botões e cartões proporcionais no Dashboard:** refatoradas alturas, espaçamentos, empilhamento interno e largura máxima (`1440px`) em `public/css/dashboard-modernizado.css`, removendo o achatamento por `rotateX(9deg)` e distribuindo os cartões de KPIs, Prevenção, Banho e Tosa e WhatsApp de forma harmoniosa sem rolagem em `1366×768` e `1920×1080`.
## [v1.34.0] — 2026-12-22

### Nova Página Inicial de Tela Única & Navegação Institucional Integrada
- Substituído o layout da página inicial (`/`) pela nova composição de tela única sem rolagem vertical no desktop (`1280×720`, `1366×768`, `1440×900`, `1920×1080`) e responsiva mobile-first (`390×844`, `360×800`), com cabeçalho 3D (logotipo original preservado, 5 botões em pílula com ícones e botão destacado **Área da Equipe ›**), banner institucional principal com foto acolhedora de cão e gato, faixa horizontal de 5 destaques (**Atendimento Integrado**) e rodapé verde escuro em 5 colunas (sem a expressão "farmácia confiável" e com faixa OTP).
- Criadas páginas institucionais dedicadas preservando integralmente todo o conteúdo real da clínica: `/servicos` (`public.services`), `/a-clinica` (`public.clinic`) e `/contato` (`public.contact`), mantendo `/loja`, `/loja/carrinho`, `/portal/*`, `/instalar-app` e `/login` íntegros.

### Projeto de Evolução Funcional — 6 Frentes Completas
- **Frente 1 — Frente de Caixa Expressa & PDV:** gestão de turnos de caixa (`cash_sessions`, abertura/fechamento, sangria/suprimento), pagamento misto (`invoice_payments`), cálculo de troco, estornos totais/parciais com devolução de estoque e ajuste de comissões.
- **Frente 2 — CRM Comercial & Conta-Corrente do Tutor:** segmentação automática de retenção, histórico de contatos com proteção LGPD opt-out, livro-razão imutável de conta-corrente do tutor, extrato consolidado e uso de crédito disponível no PDV.
- **Frente 3 — Políticas Comerciais & Gestão de Preços:** `PricingService` central, tabelas de preço nomeadas, promoções com regra anti-empilhamento, grupos de clientes, reajuste em lote com simulação e histórico auditável, alçadas de desconto, `ConvenioService` e faixas de preço por porte/espécie.
- **Frente 4 — Estoque Operacional, Etiquetas & Scanner:** leitor/scanner rápido (`/scanner`), geração e impressão de etiquetas Code128B/QR (`/labels`), inventário físico em duas etapas (`/inventory-counts`) e sugestões de reposição convertíveis em Pedido de Compra.
- **Frente 5 — Agenda Consolidada da Equipe e Recursos:** painel consolidado de profissionais e recursos compartilhados (`/scheduling/consolidated`, `/scheduling/resources`), bloqueios, lista de espera/encaixes (`/scheduling/waitlist`) e trava unificada anticonflito.
- **Frente 6 — Biblioteca Clínica & Farmacologia:** biblioteca de protocolos e templates SOAP (`/clinical-library`), apoio farmacológico em tempo real (dose por peso/espécie e interações), curva de peso com alertas e governança versionada CRMV.

### Segurança, Manual & Instalador Windows
- Atualizado `league/commonmark` (`2.10.15 → 2.11.1`) resolvendo o advisory `GHSA-3jp3-hwvj-8g9p` (`composer audit` com 0 advisories).
- Gerado novo Manual Completo em PDF (`docs/manual/Manual-Amigo-Bicho-v1.34.0.pdf`) e novo Instalador Windows (`AmigoBicho-Instalador-v1.34.0.exe`).
## [v1.33.1] — 2026-12-21

### Botão 3D restrito ao Dashboard + Botão "Voltar" inteligente nas sub-telas
- Restringida a exibição do botão **3D ligado / 3D desligado** (`#k3dToggleBtn`) exclusivamente à tela principal do Dashboard em `resources/views/layouts/adminlte.blade.php`, mantendo a preferência global (`vetessence:k3d`) ativa em todas as telas.
- Criado mecanismo global de histórico inteligente `public/js/smart-back.js` (pilha por área em `sessionStorage`, filtrando rotas de autenticação e evitando loops/saídas do sistema, com fallback seguro calculado no servidor).
- Adicionado botão padronizado **Voltar** em todas as sub-telas cabíveis: 261 sub-telas administrativas (`layouts/adminlte.blade.php`), 25 sub-telas do Portal do Tutor (`portal/layouts/app.blade.php`), 4 sub-telas públicas/loja (`layouts/public.blade.php`) e 3 sub-telas mobile (`layouts/mobile.blade.php`), preservando telas raiz, impressão e login limpas.
- Adicionada suíte de testes automatizados `tests/Feature/NavigationBackAnd3dVisibilityTest.php`.
## [v1.33.0] — 2026-12-21

### Dashboard Modernizado (Tela Única, Tons Pastel e Efeito 3D)
- Atualizado o dashboard principal em `resources/views/dashboard.blade.php` com parciais `resources/views/dashboard/_workspace_left.blade.php` e `resources/views/dashboard/_workspace_right.blade.php`, CSS isolado em `public/css/dashboard-modernizado.css` e fonte local `DM Sans` em `public/css/dm-sans-dashboard.css`.
- Layout de tela única sem rolagem vertical ou horizontal a partir de `1366 × 650 px` (cabeçalho 52 px, abertura 44 px, avisos 40 px em `3fr 2fr`, 8 indicadores em 2×56 px e área de trabalho 350 px em `3fr 2fr`), preservando integralmente o menu lateral esquerdo e todas as demais páginas.
- Reutilizado o botão único `3D ligado / 3D desligado` (`#k3dToggleBtn`, `vetessence:k3d`) posicionado após `"Visão geral › Dashboard"` no cabeçalho, sincronizando sidebar e dashboard sem duplicar controles.
- Preservados todos os dados reais do `DashboardController`, permissões (`@can`/Gates), links, modais de WhatsApp/notificação manual, avanço rápido de status de banho e tosa, busca/ordenação/paginação de vacinações e aniversariantes, com atalho `+ Novo atendimento` apontando para o atendimento clínico real (`medical-records.create`).
## [v1.32.0] — 2026-12-21

### Sidebar 3D Colorida (AdminLTE) + Botão "3D ligado/desligado"
- Criado [public/css/sidebar-3d.css](public/css/sidebar-3d.css) com botões 3D coloridos por função (Dashboard coral, Cadastros azul, Atendimento verde, Agenda turquesa, Financeiro âmbar, Estoque roxo, Manual/Backup rosa, Configurações índigo), subitens em tom pastel com linha vertical de árvore na cor do grupo, campo de busca `Ctrl+K` rebaixado, estados hover/active/focus-visible, suporte a `sidebar-collapse`, `prefers-reduced-motion` e `prefers-contrast`.
- Opção A de contraste aplicada: texto escuro de alto contraste nos botões Dashboard (`#24110b`) e Financeiro (`#1f1402`).
- Adicionado botão **3D ligado / 3D desligado** na navbar esquerda logo após o ícone hambúrguer em `resources/views/layouts/adminlte.blade.php`, com persistência em `localStorage` (`vetessence:k3d`), script inline anti-flash no `<head>` e suporte a `livewire:navigated`.
- Verificado visualmente em Chromium headless (3D ligado, 3D desligado após recarga e sidebar colapsada) com zero overflow horizontal.
## [v1.31.2] — 2026-12-21

### Senha padrão do Super Administrador
- Alterada a senha padrão do usuário `super@vet.com` de `super123` para `password` em `config/demo.php`, `database/seeders/UserSeeder.php` e na base SQLite local.
- Gerado novo instalador Windows `AmigoBicho-Instalador-v1.31.2.exe`.
## [v1.31.1] — 2026-12-21

### Atalho para Login da Equipe no Topo do Site Público
- Alterado o link do logotipo e nome da clínica no topo de `resources/views/layouts/public.blade.php` (`.ab-brand`) para redirecionar diretamente para `/login` (`route('login')`), facilitando o acesso dos funcionários ao sistema administrativo (o link **Início** no menu permanece apontando para `/` e o rodapé mantém **Área da Equipe**).
- Atualizado `tests/Feature/Phase7FinalValidationTest.php` para validar o atalho no topo.
## [v1.31.0] — 2026-12-21

### Consolidação das Fases 1 a 7 (Modernização, Segurança, Portal do Tutor, PWA, Performance e Acessibilidade)
- **Fase 1 — Segurança, Privacidade Clínica e Integridade**:
  - Privacidade por padrão (`shared_with_tutor NOT NULL DEFAULT 0`) em `medical_records`, `prescriptions`, `health_certificates`, `exams` e `pet_exam_results`, com auditoria de publicação (`shared_at`, `shared_by`) e isolamento entre tutores e unidades.
  - Travas únicas de concorrência (`slot_lock_key`) em `appointments` e `online_slot_reservations`, impedindo agendamentos sobrepostos.
  - Webhooks de pagamento fail-closed com proteção anti-replay e deduplicação transacional (`processed_payment_webhooks`), além de filas com retentativa para notificações externas.
- **Fase 2 — Identidade Visual e Design System**:
  - Sistema visual compartilhado (`public/css/amigobicho-design-system.css`) com paleta verde floresta, verde sálvia, areia, off-white e terracota, tipografia editorial e protótipos desktop/mobile.
- **Fase 3 — Site Institucional e Loja Pública Integrada**:
  - Nova página inicial institucional (`/`), catálogo público (`/loja`), detalhe de produto (`/loja/produto/{id}`), carrinho híbrido de visitante com mesclagem transacional e idempotente pós-OTP, e redirecionamento seguro para agendamento.
- **Fase 4 — Portal do Tutor Modernizado**:
  - Login sem senha via WhatsApp OTP com sessão persistente de 30 dias, dashboard, gestão de pets, central de saúde, agendamento, prontuários, exames PDF, receitas, vacinas, certificados, loja/pedidos PIX, notificações, preferências, gestão de sessões ativas e ajuda integrada (`/portal/docs`).
- **Fase 5 — Aplicativo Instalável (PWA) e Modo Offline**:
  - Manifesto web, ícones `any` e `maskable`, guia `/instalar-app`, página estática `/offline` (sem CSRF/cookies/dados privados), `PortalNoStoreHeaders`, limpeza de cache no logout (`CLEAR_PRIVATE_STATE`) e guarda contra reload espúrio na primeira ativação (`public/js/pwa.js`).
- **Fase 6 — Performance e Acessibilidade (WCAG 2.2 AA)**:
  - Assets locais do Portal (`npm run build:portal`), imagens editoriais em WebP com `preload`/`srcset`, `App\Support\SchemaCache` ampliado, índices compostos de banco (`2026_12_17_150000_add_phase6_performance_indexes`) e paginação nas listagens do portal (faturas, prontuários e exames).
  - **0 violações axe WCAG 2.2 AA** nas 36 rotas auditadas (públicas, portal OTP e admin) e **0 px** de rolagem horizontal em 320 px (zoom 400%) em `/`, `/loja`, `/portal/login` e `/offline`.
- **Fase 7 — Homologação, Atualização de Segurança e Manual PDF**:
  - Atualização das dependências Composer (`laravel/framework` `13.9.0 -> 13.48.0`, `livewire/livewire` `3.8.0 -> 3.8.15`, `dompdf/dompdf` `3.1.5 -> 3.1.6`, `mercadopago/dx-php` `3.10.0 -> 3.17.0`, `spatie/laravel-permission` `7.4.1 -> 7.4.2`) — **`composer audit` com 0 vulnerabilidades**.
  - `npm audit fix` aplicado — **`npm audit --omit=dev` com 0 vulnerabilidades em produção**.
  - Novo teste `Phase7FinalValidationTest`, validação completa em CI GitHub Actions (run #26: PHP 8.4 + SQLite e MySQL 8.0 InnoDB verdes) e 16 documentos em `docs/modernizacao/fase7/`.
  - Novo manual de instruções em PDF: `docs/manual/Manual-Amigo-Bicho-Fases-1-a-7-v1.31.0.pdf`.
## [v1.30.0] — 2026-12-15
## [v1.29.5] — 2026-12-14
## [v1.29.4] — 2026-12-14
## [v1.29.3] — 2026-12-14
## [v1.29.2] — 2026-12-14
## [v1.29.1] — 2026-12-14
## [v1.29.0] — 2026-12-14
## [v1.28.0] — 2026-12-14
## [v1.27.1] — 2026-12-14

### Limpeza do Cadastro de Funcionários
- **Remoção dos funcionários demonstrativos (`2026_12_14_150000_cleanup_demo_employees_keep_core_three`)**:
  - Excluídos com segurança os 10 registros demonstrativos remanescentes no cadastro de funcionários/usuários (`admin@vet.com`, `vet2@vet.com`, `recep@vet.com`, `recep2@vet.com`, `financeiro@vet.com`, `superfin@vet.com`, `estoque@vet.com`, `rh@vet.com`, `auditor@vet.com`, `tutor@vet.com`), preservando exclusivamente os 3 registros solicitados:
    - **Danieli Cristiane Martins Hafemann** (`danieli@amigobicho.com.br`)
    - **Dra. Joelma Scarabelli Neves** (`vet@vet.com`)
    - **Super Administrador** (`super@vet.com`)
  - Ajustada a coluna **Cargo** em `resources/views/employees/index.blade.php` para exibir `display_job_title` (compatível com o campo **Função / Cargo**).
## [v1.27.0] — 2026-12-08

### Exclusão de Perfis (Super Admin) + Melhorias na Barra Superior (Dashboard)
- **Exclusão de Perfis em Perfis/Permissões (`RoleController`, `roles/edit.blade.php`, `roles/index.blade.php`)**:
  - Adicionado botão **Excluir Perfil** na tela de **Editar Perfil** (e na listagem), visível e autorizado exclusivamente para usuários com perfil **Super Administrador** (`403` para demais perfis).
  - Proteções garantidas: impede exclusão do perfil de sistema `super-admin` e de perfis que ainda possuam usuários vinculados.
- **Barra superior (Navbar) — Lembretes de Banho e Tosa + Login do Usuário com Atalho (`layouts/adminlte.blade.php`)**:
  - Adicionada a descrição textual **"Lembretes de Banho e Tosa"** junto ao ícone de sino no canto superior direito.
  - Substituída a exibição do nome/perfil no topo pelo **Login do usuário** (`Auth::user()->email`), identificando diretamente a conta logada no momento.
  - Transformado o campo do login no topo em **atalho clicável** direto para **Configuração de Usuários** (`route('users.index')`) para administradores (e para o próprio perfil nos demais perfis).
- **Instalador Windows**:
  - Gerado novo executável `installer/dist/AmigoBicho-Instalador-v1.27.0.exe`.
## [v1.26.0] — 2026-12-08

### Guia WhatsApp Coexistência + Campo "Função / Cargo" e Exclusão de Usuários
- **Atualização da aba "Ajuda" em Configurações > Notificações**:
  - Substituído o guia PDF integrado pela nova edição **Guia Passo a Passo: WhatsApp Cloud API + Modo Coexistência** (4 páginas — [Guia_Configuracao_WhatsApp_Cloud_API.pdf](resources/docs/guides/Guia_Configuracao_WhatsApp_Cloud_API.pdf)), mantendo o app WhatsApp Business ativo no celular via Embedded Signup.
  - Adicionados botões **Voltar / Fechar Ajuda** (no topo e rodapé do leitor) que fecham apenas o documento de ajuda e retornam diretamente à aba anterior de configuração.
- **Cadastro de Usuários — Campo "Função / Cargo" e Exclusão por Super Administradores**:
  - Migration aditiva e reversível `2026_12_08_150000_add_job_title_to_users_table` adicionando `job_title` em `users`.
  - Adicionado o campo **"Função / Cargo (na empresa)"** no modal de cadastro/edição (`EmployeeForm`), controller (`UserController`), busca, listagem (`users/index`) e detalhe (`users/show`), claramente separado do campo **"Perfil de Acesso (Permissões no sistema)"**.
  - Adicionada a função **Excluir usuário** (`DELETE /users/{user}`) visível e autorizada exclusivamente para todos os usuários com perfil **Super Administrador**, com confirmação explícita, bloqueio de auto-exclusão, proteção do último Super Administrador ativo e tratamento seguro de integridade referencial para usuários com histórico clínico/financeiro.
- **Testes automatizados e Instalador Windows**:
  - Nova suíte `tests/Feature/UserJobTitleAndDeleteTest.php` + atualização de `WhatsAppMetaTemplatesTest.php` e `VetEssenceEvolutionTest.php`.
  - Gerado novo executável `installer/dist/AmigoBicho-Instalador-v1.26.0.exe`.
## [v1.25.0] — 2026-12-08

### Ajustes na Tela de Notificações e Guia Integrado WhatsApp Cloud API (PDF)
- **Correção visual de contraste no botão "Gerenciar e Exportar Modelos para a Meta" (`configuracoes/notificacoes/index.blade.php`)**:
  - Removida a interferência do estilo `.alert a` do AdminLTE (que deixava o texto do botão branco/invisível até passar o mouse sobre ele), adotando painel neutro (`bg-light border rounded`) e botão verde sólido de alto contraste sempre visível (`btn-success`).
  - Aplicado o mesmo ajuste preventivo de contraste no aviso de credenciais em `vaccination-center/_meta-templates-card.blade.php`.
- **Nova aba "Ajuda" integrada com o Guia PDF de Configuração WhatsApp Cloud API (Meta)**:
  - Integrado o documento [Guia_Configuracao_WhatsApp_Cloud_API.pdf](resources/docs/guides/Guia_Configuracao_WhatsApp_Cloud_API.pdf) ao sistema com rota autenticada `GET /configuracoes/notificacoes/ajuda-whatsapp-pdf` (`NotificationConfigController::helpWhatsAppPdf`), suportando visualização inline e download (`?download=1`).
  - Adicionada a 4ª aba **Ajuda** após **WhatsApp** na tela **Configurações > Notificações**, exibindo o PDF diretamente na tela com botões **Abrir em Nova Aba** e **Baixar PDF**.
- **Instalador Windows**:
  - Gerado novo executável `installer/dist/AmigoBicho-Instalador-v1.25.0.exe`.
## [v1.24.0] — 2026-12-08

### WhatsApp Cloud API (Meta): Modelos Oficiais (Templates), Exportação e Normalização de Telefones
- **Suporte nativo a Modelos Aprovados (`type: "template"`) na WhatsApp Cloud API (`CloudApiProvider`, `NotificationService`)**:
  - Implementado `CloudApiProvider::sendTemplate()` e `NotificationService::sendWhatsAppTemplate()`, permitindo disparos oficiais fora da janela de 24 horas (lembretes de vacinas/preventivos, banho e tosa, aniversariantes e lembretes de consulta) no formato exigido pela Meta (`type: "template"`, `language.code = pt_BR`, `components[0].parameters`).
  - Sanitização automática de parâmetros de template (remoção de quebras de linha, tabs e espaços múltiplos que causam erro `#132018` na Meta) e extração detalhada do código/mensagem de erro da Meta nos logs de notificação.
  - Novos campos em **Configurações > Notificações (aba WhatsApp — Cloud API Meta)**: `WABA ID`, seletor de **Modo de Envio** (`Modelos Oficiais Aprovados` vs `Texto Livre`) e **Idioma dos Templates** (`pt_BR`).
- **Gerenciador e Exportador de Templates para a Meta (`MetaWhatsAppTemplateService`, `VaccinationCenterController`)**:
  - Novo painel **"Modelos Oficiais na Meta (WhatsApp Cloud API)"** em **Central de Notificações > Configurações e Modelos**.
  - Conversor automático de placeholders internos (`{NOME_TUTOR}`, `{NOME_ANIMAL}`, `{NOME_VACINA}`, `{DATA_VACINACAO}`, `{SERVICO_BANHO_TOSA}`, etc.) para o padrão posicional da Meta (`{{1}}`, `{{2}}`, ...), com geração automática de `example.body_text` e validação preventiva das regras da Meta.
  - Botões de **Exportar 1 ou Todos os modelos diretamente para a Meta** (`POST /{WABA_ID}/message_templates`), **Atualizar Status na Meta** (`GET /{WABA_ID}/message_templates` → `APPROVED` / `PENDING` / `REJECTED`), edição de nomes/categorias (`UTILITY` / `MARKETING`) e botão **Copiar formato Meta** para cadastro manual no WhatsApp Manager.
- **Normalização unificada de telefones para o padrão E.164 da Meta (`WhatsAppPhoneNormalizer`)**:
  - Centralizada a higienização de números de telefone em `WhatsAppPhoneNormalizer` (usado por `Tutor::normalizedWhatsAppPhone()`, `CloudApiProvider`, `VaccinationReminderController` e `SendAppointmentReminders`).
  - Remove automaticamente parênteses `()`, hífens, espaços, `+` e zeros à esquerda do DDD (ex.: `(44) 99910-2641` ou `(044) 9721-9047`), garante o DDI `55` em números brasileiros de 10/11 dígitos (incluindo DDD `55`), suporta números internacionais de fronteira (ex.: Paraguai `(595) 999332379` → `595999332379`) e bloqueia números sem DDD antes de acionar a API da Meta.
- **Testes automatizados**:
  - Nova suíte `tests/Feature/WhatsAppMetaTemplatesTest.php` cobrindo normalização de telefones, envio `type: "template"`, exportação/sincronização via Graph API e integração com a Central de Notificações.
## [v1.23.0] — 2026-12-07

### Cálculo Automático de Validade no Certificado Sanitário / CVI
- **Cálculo automático e sugestões rápidas de prazo (`HealthCertificateValidityService`, `health-certificates/_validity-fields.blade.php`)**:
  - No cadastro de novo Certificado Sanitário (`health-certificates/create`), o campo **Validade** já abre calculado automaticamente com **+10 dias** a partir da **Data Emissão** (padrão oficial mais comum em viagens nacionais aéreas e atestado clínico para solicitação do CVI), recalculando em tempo real sempre que a **Data Emissão** é alterada em modo automático.
  - Adicionados botões de seleção rápida de duração: **`10 dias (Padrão)`**, **`30 dias`** (viagens rodoviárias, hospedagens, eventos) e **`60 dias`** (CVI Mercosul — Argentina, Uruguai, Paraguai), além do botão **`Limpar`** para validade indeterminada.
  - Adicionada faixa orientativa contextual dinâmica conforme o **Tipo** (`Nacional`, `Internacional`, `Hospedagem / Creche`, `Exposição / Evento`) e o **Destino** (com atalho sugerido de `60 dias` ao detectar destinos do Mercosul, aplicado somente por clique do usuário).
- **Prevalência absoluta da edição manual e preservação na edição**:
  - Qualquer data informada ou alterada manualmente no campo **Validade** prevalece integralmente sobre o cálculo automático (tanto na interface quanto no backend via `HealthCertificateValidityService::resolveExpirationDate`).
  - Na edição de certificados existentes (`health-certificates/edit`), a validade já gravada é preservada na abertura sem sobrescrita automática, exibindo a duração em dias (`validity_days`) e oferecendo botões rápidos (`10d / 30d / 60d`) e recálculo sob demanda caso a **Data Emissão** seja modificada.
  - Exibição da duração em dias na ficha do certificado (`health-certificates/show`), validação com mensagem em português para datas anteriores à emissão e correção da persistência ao desmarcar `Exportação/CITES` na edição.
- **Testes automatizados e instalador Windows**:
  - Nova suíte `tests/Feature/HealthCertificateValidityTest.php` cobrindo pré-preenchimento padrão de 10 dias, presets de 30 e 60 dias, prevalência manual absoluta, limpeza manual, preservação na edição e validação de datas.
  - Gerado novo instalador Windows `installer/dist/AmigoBicho-Instalador-v1.23.0.exe`.
## [v1.22.0] — 2026-12-07

### Anexos de Exames e Resultados em PDF na Ficha do Paciente (Pet)
- **Seção unificada "Exames e Resultados" na ficha do pet (`pets/show.blade.php`)**:
  - Criadas as migrations aditivas e reversíveis `pet_exam_results`, `pet_exam_attachments` e permissões granulares `exam-results.*` (`view`, `create`, `edit`, `replace`, `delete`, `download`).
  - Suporte completo aos **2 cenários**: **Cenário A** (anexar 1 ou mais PDFs a solicitações laboratoriais, exames de imagem ou exames legados já cadastrados sem duplicar registros) e **Cenário B** (registrar exames externos diretamente na ficha do pet com 1 ou múltiplos PDFs).
  - Filtros na ficha por nome/laboratório/PDF, categoria, período, presença de PDF e alternância de ordenação cronológica com paginação.
- **Armazenamento privado, validação rigorosa e visualizador integrado (`ExamAttachmentService`, `PetExamResultController`)**:
  - Disco privado dedicado `private_exams` (`storage/app/private/exam-attachments`), fora de `public/`, com nomes internos UUID, integridade `SHA-256` e limite configurável em `config/exam_attachments.php` (`EXAM_PDF_MAX_SIZE_MB=20`).
  - Validação combinada de extensão, MIME real (`finfo`), assinatura binária `%PDF-` / estrutura PDF e bloqueio de executáveis/scripts disfarçados (`MZ`, `ELF`, `<?php`, `PK`), além de proteção contra duplo clique e duplicidade acidental.
  - Visualizador integrado em modal e página dedicada (`viewer`), streaming inline seguro (`stream` com `nosniff` e `Cache-Control: private, no-store`), download e impressão autenticados e autorizados via Policies (`PetExamResultPolicy`, `PetExamAttachmentPolicy`) com isolamento por paciente (`pet_id`) e filial (`BranchScoped`).
  - Versionamento completo na substituição de PDFs (`v1`, `v2`, sem sobrescrever o anterior), arquivamento lógico (`SoftDeletes`) sem apagar o exame original, histórico de versões e auditoria integrada ao `AuditLog`.
  - Portal do Tutor permanece 100% isolado (`shared_with_tutor = false` por padrão).
- **Integração com Módulos de Exame, Timeline e Backup**:
  - Anexos aparecem sincronizados em `laboratory-orders/show` e `imaging-exams/show` e enriquecem os eventos da Timeline (`PatientTimelineController`) com badge de PDF sem duplicar eventos.
  - `BackupService` atualizado para incluir `storage/app/private/exam-attachments` nos backups em pacote `.zip` completo (banco + PDFs) com restauração íntegra e compatibilidade retroativa com `.sqlite`/`.gz`.
## [v1.21.0] — 2026-12-07

### Relatórios/PDFs e Segurança de Sessão
- **Remoção do nome/perfil de usuário em todos os relatórios, formulários e PDFs**:
  - Removido o trecho `por {{ auth()->user()->name }}` (ex.: `por Super Administrador`) do rodapé mestre [layouts/print.blade.php](resources/views/layouts/print.blade.php) — aplicado automaticamente em todos os relatórios impressos e PDFs gerados via `DocumentPdfService`.
  - Removido `auth()->user()->name` do bloco de assinatura do extrato de movimentações de estoque (`stock/movements-print.blade.php`) e adicionado helper `document_display_person()` em `app/helpers.php` para suprimir rótulos genéricos de perfil (`Super Administrador`, `Administrador`, `Usuário do Sistema`) nas colunas de relatórios impressos/PDFs, preservando nomes reais de profissionais.
- **Exigência de login ao sair ou fechar o navegador/aba**:
  - Alterado `config/session.php` (`expire_on_close => env('SESSION_EXPIRE_ON_CLOSE', true)`), `.env` e `installer/bootstrap.php` para expirar o cookie de sessão ao fechar o navegador.
  - Desativado o cookie persistente *"Lembrar-me"* em `LoginRequest`, removido o checkbox *"Lembrar-me"* da tela de login (`auth/login.blade.php`) e removidos cookies antigos de recaller ao autenticar/desconectar.
  - Implementada proteção por aba/guia (`partials/session-tab-guard.blade.php` + endpoint `POST /session/tab-logout` em `AuthenticatedSessionController`) nos layouts autenticados (`adminlte`, `app` e visualização de impressão `print`): fechar a aba ou o navegador (mesmo com restauração automática do Chrome) invalida a sessão no servidor e exige e-mail e senha novamente no próximo acesso, preservando normalmente navegações, recarregamentos e abas de impressão/PDF abertas a partir de uma aba ativa.
- **Instalador Windows**:
  - Gerado novo executável `installer/dist/AmigoBicho-Instalador-v1.21.0.exe`.
## [v1.20.0] — 2026-12-07

### Controle Automático de Doses, Projeção em Série e Notificações para Todos os Produtos
- **Esquema completo de doses no cadastro de Produtos (`products`)**:
  - Migration aditiva e reversível (`2026_12_07_160000_add_dose_schedule_fields_to_products_table`) adicionando os campos opcionais `dose_schedule_mode` (`single`, `fixed_series`, `recurring`, `series_then_booster`), `total_doses`, `booster_interval_value`, `booster_interval_unit` e `auto_schedule_remaining_doses` — mantendo apenas **Nome do Produto** obrigatório.
  - Card visível **"Esquema de Doses e Reaplicação Automática (Opcional)"** em `ProductForm` (Livewire) e `ProductController`, com exibição de resumo (`dose_schedule_summary`) na listagem e visualização de produtos.
- **4ª classificação explícita no módulo unificado (`Medicamento / Aplicação`)**:
  - Adicionado o tipo `medication` (`Medicamento / Aplicação`) em `Vaccination`, `VaccinationController`, telas de criação/edição/listagem e ficha do animal (`pets/show.blade.php`), mantendo a **Carteira de Vacinação** e o **Certificado de Vacinação** 100% isolados exclusivamente para registros `vaccine` aplicados.
- **Motor de projeção completa de doses (`ApplicationScheduleService::projectDoseSchedule`)**:
  - Calcula automaticamente a etapa atual (`1ª dose (1/3)`), quantidade de doses restantes, todas as datas futuras projetadas, reforço pós-série (quando configurado) e reconhecimento de séries concluídas ou produtos de dose única (sem sugerir próxima data desnecessária).
- **Pré-preenchimento automático em série no lançamento (`vaccinations/create`)**:
  - Ao escolher um produto multi-dose com projeção automática ativa, o formulário sugere a classificação, preenche o rótulo da dose, ativa automaticamente a série futura com intervalo/unidade/quantidade preenchidos e exibe datas futuras editáveis (`planned_dates[]`) antes de salvar.
  - Anti-duplicação inteligente: ao salvar uma série onde a 1ª dose já foi aplicada e as doses 2..N são criadas como planejadas (`status = 'scheduled'`), a 1ª dose tem `followup_status = 'completed'` e o estoque é baixado apenas na aplicação efetiva.
- **Correção da Central de Notificações WhatsApp e Dashboard para doses planejadas**:
  - Corrigidos `Vaccination::scopeOpenPending()`, `scopeWhereEffectiveDueDate()` e `VaccinationNotificationCenterService` (`getDashboardStats`, `getTodayVaccinations`, `getVaccinationsByBucket`, `prepareReminders`, `sendManualWhatsApp`, `dispatchPendingReminders`) para utilizarem a data efetiva de vencimento (`scheduled_date` para doses planejadas e `next_date` para registros aplicados), garantindo que inclusive a **última dose de uma série** (`next_date = NULL`) apareça no Dashboard e dispare lembretes automáticos.
  - Mensagens WhatsApp agora adaptam a terminologia para `💊 Medicamento:` e incluem a etapa da dose (ex.: `2ª dose (2/3)`).
- **Confirmação inteligente com recálculo em cascata (`vaccinations.confirm`)**:
  - Ao confirmar uma dose planejada em data diferente da prevista, a opção pré-marcada **"Recalcular automaticamente as datas das próximas doses restantes"** (`shift_subsequent`) desloca proporcionalmente todas as doses futuras da série.
  - Ao confirmar a última dose, agenda reforço pós-série automaticamente se configurado no produto (`series_then_booster` / `recurring`) ou encerra a série (`followup_status = 'completed'`, `next_date = NULL`) sem gerar falsos alertas de atraso.
## [v1.19.1] — 2026-12-07

### Instalador Windows
- Atualizado `installer/bootstrap.php` para criar backup automático pré-atualização da base SQLite e executar automaticamente, de forma idempotente, os comandos `preventive:migrate-parasite-controls`, `preventive:classify-legacy`, `clinic:apply-master-setup` e `products:check-expiry-alerts` ao instalar/atualizar pelo instalador Windows.
- Gerado executável `installer/dist/AmigoBicho-Instalador-v1.19.1.exe`.
## [v1.19.0] — 2026-12-07

### Melhorias Gerais ("Novo Sistema Amigo Bicho")
- **Veterinários, CRMV e Controle de Acesso de Usuários**:
  - Adicionado campo de `CRMV` e controle explícito de acesso (`can_login`) em `EmployeeForm`, `UserController` e listagem de usuários, com accessor `User::formatted_crmv` (evitando duplicações `CRMV CRMV-PR` e eliminando o caractere `-`).
  - Corrigido o bloqueio real de contas inativas ou sem permissão de login no login web (`LoginRequest`), API (`Api\AuthController`), sessões ativas (`EnsureUserCanLogin` middleware) e recuperação de senha (`PasswordResetLinkController` / `NewPasswordController`).
  - Criado comando auditável e idempotente `php artisan clinic:apply-master-setup [--dry-run]`: cadastra/atualiza **Danieli Cristiane Martins Hafemann (`CRMV-PR 10554`)** e **Dra. Joelma Scarabelli Neves (`CRMV-PR 08147`)** como profissionais assinantes sem login, mantém apenas `super@vet.com` habilitado para autenticação, desativa contas demo preservando 100% do histórico, atualiza CNPJ oficial (`14.961.720/0001-28`) e desativa os 5 protocolos aprovados.
- **Notificação Manual do Tutor ("Marcar como Notificado Manualmente")**:
  - Implementado registro auditável de notificação manual (`channel='manual'`, `status='manual_notified'`) com data, hora e usuário responsável automáticos em `VaccinationNotificationCenterService` e `VaccinationCenterController` (suportando Vacinas/Preventivos, Banho & Tosa e Aniversariantes), preservando múltiplas ocorrências e opção de desfazer sem apagar histórico.
  - Exibição da etiqueta **`Notificado manualmente — DD/MM/AAAA às HH:mm`** diferenciada de envios WhatsApp, sem contato e falhas de envio no Dashboard, Central WhatsApp e detalhes de Vacinas.
- **Atestado de Viagem / Certificados Sanitários na Ficha do Animal**:
  - Adicionado botão principal **"Emitir e Imprimir"** em `health-certificates/create.blade.php` (status padrão `Emitido`), criado `health-certificates/print.blade.php` estendendo `layouts.print` (com barra de impressão/PDF/voltar/fechar) e corrigido `microchip_number` e CRMV dinâmico.
  - Adicionada a seção **"Certificados Sanitários"** (`#card-certificados`) diretamente na ficha do animal (`pets/show.blade.php`) com ações diretas de visualização, impressão, PDF, edição e emissão.
- **Cadastro Manual de Produtos, Campos Opcionais e 3 Avisos Automáticos de Vencimento**:
  - Migrations aditivas tornando `sku` e `sale_price` opcionais e adicionando `manufacturer`, `product_type`, `presentation`, `usage_instructions` e a tabela `product_expiry_alerts` com anti-duplicação `(product_id, expiration_date, alert_stage)`.
  - `ProductForm` e `ProductController` simplificados mantendo apenas **Nome do Produto** obrigatório; tratamento seguro de preços/SKU nulos em telas e faturamento.
  - `ProductExpiryAlertService` + comando diário `products:check-expiry-alerts` + configuração das **3 antecedências editáveis** (padrão 30, 15 e 7 dias) em `/stock/expiring`, alerta no Dashboard e correção do relatório impresso `stock/expiring-print.blade.php`.
- **Tradução na Origem para Português (PT-BR)**:
  - Accessors padronizados `Pet::species_label`, `Pet::gender_label`, `Pet::size_label` e `HealthCertificate::type_label`, `status_label`, `formatted_destination`, aplicados nos certificados sanitários, receituário, ficha do pet, prontuário, carteira de vacinação, termos, exames e protocolos (removendo `canine`, `female`, `domestic`, `brazil`, `Core?`).
- **Tutor com CPF e E-mail Opcionais**:
  - Retirada a obrigatoriedade de `cpf` e `email` em `TutorForm`, `TutorController`, `Api\TutorController` e formulário Blade (convertendo vazio para `null` sem colisão de unicidade e preservando validação de formato quando preenchidos), com correção de nulidade nos comandos de campanha, faturas e NFE.io.
- **Espécies Ativas e Protocolos de Vacinação**:
  - Config `config/species_active.php` restringindo novos cadastros para `Canino` e `Felino` (preservando `config/species.php` para exibição histórica), botão de desativação/exclusão em `vaccine-protocols/index.blade.php` e filtro padrão para protocolos ativos.
- **Reformulações no Receituário Veterinário**:
  - Removido código `REC-...` do cabeçalho impresso (mantido internamente no banco), incluído CNPJ **`14.961.720/0001-28`**, removidos cidade/data e `Cód.: ...` da área de assinatura, ampliado o espaço em branco para assinatura manual (`margin-top: 95px`) e corrigida a composição de posologia (horas e dias) em `PrescriptionItem::buildPosologyText()`, `PrescriptionController` e prévia JS (`Administrar 1 comprimido por via oral a cada 24 horas durante 5 dias.`).
## [v1.18.0] — 2026-12-07

### Unificação do Módulo de Vacinas, Vermífugos e Antiparasitários
- **Módulo unificado em `Vacinas` (Alternativa A — aditiva e segura)**:
  - Migration aditiva e reversível (`2026_12_07_120000_add_unified_preventive_fields_to_vaccinations_table`) estendendo `vaccinations` com `record_type` (`vaccine`, `dewormer`, `antiparasitic`), `parasite_subtype`, `active_ingredient`, `status` (`applied`, `scheduled`, `cancelled`), `scheduled_date`, `schedule_group_id`, `sequence_number`, `total_in_series`, `interval_value`, `interval_unit`, `cancelled_at` e `legacy_parasite_control_id` (preservando a tabela `parasite_controls` intacta).
  - Classificação explícita e obrigatória (`Vacina`, `Vermífugo` ou `Antiparasitário`) no cadastro e edição unificados em `vaccinations`, mantendo herança inteligente do animal em foco (`<x-pet-context-field>`), autopreenchimento a partir de produto/protocolo e suporte completo a séries recorrentes (programação de aplicações futuras, prévia de datas, confirmação com baixa de estoque somente ao aplicar, reagendamento com opção de deslocar doses subsequentes, cancelamento preservando histórico e proteção anti-duplicação).
  - **Isolamento estrito de documentos oficiais**: **Carteira de Vacinação** (`pets.vaccinations.card.print/pdf`) e **Certificado de Vacinação** (`vaccinations.certificate`) agora filtram rigorosamente apenas registros `record_type = 'vaccine'` e `status = 'applied'` (nunca exibem vermífugos, antiparasitários, itens planejados ou cancelados).
  - Novo **Histórico Preventivo Unificado** (`pets.preventive.print` / `pets.preventive.pdf`) e relatório geral unificado com identificação visual por categoria, cabeçalho oficial da clínica e filtros por classificação e status.
  - Ficha do Animal (`pets/show.blade.php` e `pets/print.blade.php`), Linha do Tempo (`PatientTimelineController`), Dashboard (`DashboardController`), Faturamento (`GenerateInvoiceFromAppointment`) e Central de Notificações WhatsApp (`VaccinationNotificationCenterService`) unificados respeitando `record_type` e `status`.
  - Removido o item independente *Controle Parasitário* do menu lateral; URLs legadas `/parasite-controls*` redirecionam com segurança (`302`) para o módulo unificado preservando compatibilidade retroativa.
  - Comandos Artisan auditáveis e idempotentes com `--dry-run`: `php artisan preventive:migrate-parasite-controls` e `php artisan preventive:classify-legacy`.
## [v1.17.1] — 2026-12-03

### Corrigido
- **Botão "✕ Fechar" em todas as telas de impressão do sistema (`layouts/print.blade.php`)**:
  - Corrigida a falha em que clicar em **✕ Fechar** nas 34 telas de visualização/impressão (Receituário, Termo de Consentimento, Solicitação de Exames, Ficha do Pet/Tutor, Prontuário, Vacinas, Faturas, etc.) não fazia nada quando a página era aberta na mesma aba (ex.: via "Salvar e Imprimir") ou quando o navegador bloqueava `window.close()`.
  - Implementada a função `closePrintDocument()` com fechamento nativo da aba quando permitido (`window.opener`) e fallback automático garantido para a tela de origem (`$backUrl` / `document.referrer` / histórico / `dashboard`).
  - Propagado `return_to` e `$backUrl` em `PrescriptionController` e `ConsentFormController` (além de `LaboratoryOrderController`), exibindo também o botão **← Voltar** na barra superior ao abrir via "Salvar e Imprimir".

## [v1.17.0] — 2026-12-02

### Adicionado e Otimizado
- **Notificações internas no Dashboard e na barra superior para Banho & Tosa e Pacotes**:
  - Criado o painel dedicado `resources/views/dashboard/_grooming_alerts.blade.php` visível para toda a equipe de atendimento (`atendimentos`, `lembrete-vacinas` ou `pet-shop-subscriptions.view`), com faixa de alerta no topo do Dashboard quando há banhos ativos hoje, atrasados/aguardando chegada, previstos para amanhã ou pacotes ativos sem próximo horário agendado.
  - Painel organizado em 3 abas: **Hoje** (com alerta visual de atraso/horário próximo, badge de Pacote e sessão, status do WhatsApp e avanço rápido de status em 1 clique), **Amanhã e Próx. 7 Dias** e **Pacotes Sem Horário** (evita esquecer clientes com sessões pagas ainda sem agendamento).
  - Adicionado ícone de sino com contador na barra superior (`layouts/adminlte.blade.php`) visível em todas as telas do sistema.
- **Integração WhatsApp de Banho & Tosa e Pacotes otimizada**:
  - Mensagens WhatsApp de Banho & Tosa agora incluem automaticamente o nome do pacote e o número da sessão (`Pacote — Sessão X/Y`) quando vinculados a uma assinatura.
  - Adicionados badge do pacote, indicador de envio WhatsApp e botão de envio rápido (`openGroomingWhatsAppModal`) diretamente no **Dashboard**, no **Quadro Banho & Tosa** (`grooming-board/index.blade.php`) e na tela da **Assinatura do Pacote** (`pet-shop-subscriptions/show.blade.php`), liberado também para perfis com permissão de `atendimentos`.

## [v1.16.2] — 2026-12-02

### Melhorado
- **Solicitação de Exames Veterinários para impressão e entrega em mãos (sem laboratórios vinculados)**:
  - Removida a dependência visual de "Laboratório Externo / Destino", status de fluxo laboratorial e colunas de resultado no módulo de Solicitação de Exames (`laboratory-orders`), renomeado no menu lateral para **Solicitação de Exames**.
  - Migration aditiva e reversível (`2026_12_02_230000_add_veterinary_request_fields_to_laboratory_orders`) adicionando os campos padrão de pedido veterinário: **Caráter / Urgência** (`urgency`: Rotina ou Urgente), **Indicação Clínica / Suspeita Diagnóstica** (`clinical_indication`) e **Preparo / Orientação de Jejum ao Tutor** (`fasting_instructions`).
  - Formulário de criação/edição reorganizado com atalhos rápidos categorizados (Hematologia, Bioquímica, Urina e Fezes, Sorologia/Hormônios, Citologia/Imagem), botões rápidos de orientação de jejum e ação principal **"Salvar e Imprimir Pedido"**.
  - Documento impresso e PDF oficial (`laboratory-orders/print.blade.php`) reestruturado no padrão de **Solicitação de Exames Veterinários** com cabeçalho oficial da clínica, identificação completa do paciente e tutor, indicação clínica, tabela de exames com caixa de conferência (`☐`), destaque de preparo/jejum, observações clínicas, local/data, área de assinatura e carimbo do veterinário solicitante (CRMV) e nota de entrega em mãos ao tutor.
  - Adicionado card **Solicitações de Exames** (`#card-exames`) diretamente na ficha do animal (`pets/show.blade.php`) com atalhos de 1 clique para imprimir, baixar PDF, visualizar e editar.
  - Adicionadas rotas de impressão e PDF (`exams.print` e `exams.pdf`) também para registros legados de `/exams`, reutilizando o mesmo layout oficial.

## [v1.16.1] — 2026-12-02

### Corrigido e Otimizado
- **Herança inteligente do cadastro em foco ("Cadastro em foco")**:
  - Corrigida a causa raiz no `TomSelect` (`public/js/global-autocomplete.js`), que exibia campos pré-selecionados em branco em bases grandes (acima de `maxOptions = 80`) por não sincronizar `setValue(initialValue, true)` após a inicialização.
  - Criados os componentes reutilizáveis `<x-pet-context-field>` e `<x-tutor-context-field>`: ao abrir qualquer ação a partir da ficha do animal ou do tutor (ou em modo de edição), o sistema reconhece automaticamente o cadastro aberto, exibe um card visual de destaque **"Cadastro em foco"** (com nome, espécie, raça, idade e tutor) e oferece o botão discreto **"Trocar animal" / "Trocar tutor"** caso seja necessário redirecionar para outro cadastro. Ao abrir de forma avulsa pelo menu lateral, o campo de busca completa continua funcionando normalmente.
  - Aplicado em todos os módulos integrados à ficha: Vacinas, Controle Parasitário, Prontuários (Livewire `MedicalRecordForm`), Receituário, Solicitação de Exames Laboratoriais, Exames de Imagem (criação e edição), Termos de Consentimento, Atestados de Saúde, Agendamentos e Faturas (a partir da ficha do tutor).
- **Retorno automático à ficha e lançamentos consecutivos sem perder o foco**:
  - Expandido o helper `safe_return_to()` para retornar diretamente à ficha do animal (`pets.show` + âncora da seção), ficha do tutor (`tutors.show`) ou agendamento (`appointments.show`).
  - Adicionado botão **"Salvar e lançar outro"** em Controle Parasitário (igual ao de Vacinas), mantendo o mesmo animal em foco para lançamentos em sequência; **"Salvar e voltar à ficha"** retorna imediatamente para a ficha aberta.
  - Corrigidos bugs pré-existentes descobertos durante a auditoria: `ImagingExamController::edit()` / `imaging-exams/edit.blade.php` (variável `$exam` indefinida e ausência dos campos `pet_id`/`vet_id`) e `@endsection` duplicado em `laboratory-orders/create.blade.php`.

## [v1.16.0] — 2026-12-02
## [v1.15.0] — 2026-11-23
## [v1.14.3] — 2026-11-23
## [v1.14.2] — 2026-11-23
## [v1.14.1] — 2026-11-23
## [v1.14.0] — 2026-11-23
## [v1.13.0] — 2026-11-23
## [v1.12.2] — 2026-11-21
## [v1.12.1] — 2026-11-21

### Documentação e Automação
- **Manual Completo em PDF para Integração WhatsApp Cloud API (Meta)**:
  - Criado o manual executivo e técnico em PDF (`Manual_Integracao_WhatsApp_Meta_AmigoBicho.pdf` e `public/docs/Manual_Integracao_WhatsApp_Meta_AmigoBicho.pdf`) com 12 páginas, estruturação visual profissional e cabeçalhos/rodapés padronizados.
  - Passo a passo completo cobrindo: Meta for Developers, Meta Business Suite, criação de App empresarial, vinculação do número oficial da clínica, localização do Phone Number ID e geração do Token Permanente de Usuário do Sistema (sem expiração).
  - Guia de configuração no painel do Amigo Bicho (`/configuracoes/notificacoes`), parametrização da Central de Vacinas (`/vaccination-center`), modelos com placeholders e regras de consentimento LGPD.
  - Criado o script autônomo `executar_rotina_vacinas.bat` e instruções detalhadas para agendamento no Agendador de Tarefas do Windows (Task Scheduler) para disparo automático diário às 09:00.
  - Tabela de diagnóstico de erros (HTTP 401, 400, 403), consulta de logs e checklist final de homologação.
## [v1.12.0] — 2026-11-21

### Desempenho
- **Otimização global de performance do sistema**:
  - **SQLite WAL + PRAGMAs**: banco agora opera em modo WAL (`journal_mode=WAL`, `synchronous=NORMAL`, `cache_size=-64000`, `mmap_size=268435456`, `temp_store=MEMORY`). Elimina travamentos de leitura/escrita simultânea e reduz drasticamente flushes de disco.
  - **OPcache PHP ativado**: `zend_extension=opcache` habilitado em `installer/runtime/php/php.ini` com 128MB de cache, 10.000 arquivos acelerados e `validate_timestamps=1`. Elimina re-parse de mais de 2.000 arquivos PHP por requisição.
  - **Servidor multi-worker**: `iniciar.bat` agora define `PHP_CLI_SERVER_WORKERS=8`, permitindo 8 requisições concorrentes sem bloqueio (assets, AJAX, páginas simultâneas).
  - **Índices de performance nas tabelas principais** (migration `2026_11_21_090000`): adicionados 22 índices estratégicos em `medical_records` (pet_id, vet_id, date, pet+date), `pets` (name, species, is_active), `tutors` (name, cpf, phone), `pet_tutor` (pair, tutor_id), `appointments` (date+time, pet_id, vet_id, status), `invoices` (tutor_id, status, paid_at, status+due_date) e `products` (name, is_active, category_id, is_active+stock). Consultas que antes faziam full table scan agora usam índice B-tree.
  - **Preconnect/DNS-prefetch para CDNs externos**: adicionados `<link rel="preconnect">` e `<link rel="dns-prefetch">` para todos os domínios externos (Google Fonts, FontAwesome, JSDelivr, DataTables, jQuery) em `resources/views/layouts/adminlte.blade.php`, reduzindo latência de DNS na primeira renderização.
  - **DataTables com `deferRender: true`**: tabelas com muitas linhas agora renderizam DOM sob demanda em vez de inserir todos os `<tr>` de uma vez, reduzindo o tempo de resposta visual perceptível ao usuário.
  - **PRAGMAs SQLite no `AppServiceProvider.php`**: listener no evento `ConnectionEstablished` garante PRAGMAs de alta performance aplicados automaticamente em toda nova conexão (web, fila, artisan).
  - **Benchmarks verificados**: `MedicalRecord::count()` (2.466 registros) em 61ms; listagem com eager-load em 13ms; `Pet` com filtro em 1,5ms; `Appointment` do dia em 4,5ms; `Invoice` em 0,3ms.

## [v1.11.8] — 2026-11-21

### Removido
- **Remoção dos botões Taxa de Ausência e Lembretes Pendentes no Dashboard (`/dashboard`)**:
  - Removidos os cards estatísticos **Taxa de Ausência** e **Lembretes Pendentes** da grade superior de indicadores em `resources/views/dashboard.blade.php`.
  - A grade superior agora exibe 8 indicadores perfeitamente balanceados em 2 linhas de 4 colunas.
  - Otimizado `app/Http/Controllers/DashboardController.php`, eliminando o método `computeNoShowRate()` e a consulta `VaccinationReminder::where('status', 'pending')`, economizando 3 consultas ao banco de dados no carregamento do Dashboard.
## [v1.11.7] — 2026-11-21

### Corrigido
- **Correção Global de Abertura com Clique Único nos Campos de Autocomplete (`public/js/global-autocomplete.js`)**:
  - Corrigida a condição de corrida no TomSelect onde o clique único abria o dropdown no `focus`/`mousedown` e o evento subsequente de `click` interpretava o controle como já focado e aberto, executando um toggle que fechava a janela imediatamente.
  - Implementado interceptador no evento `click` na fase de captura (`useCapture = true`), bloqueando a propagação imediata do fechamento quando o dropdown acaba de ser aberto pela mesma ação de clique do usuário.
  - Eliminado o listener assíncrono em `mousedown` que competia com o ciclo de eventos do navegador.
  - O clique único agora abre e mantém a lista de opções aberta e acessível em todos os 110+ campos `<x-tom-select>` da aplicação (Agendamentos: Veterinários e Pets; Consultas; Prescrições; Vacinas; etc.), sem exigir que o usuário mantenha o botão do mouse pressionado.
## [v1.11.6] — 2026-11-20

### Removido
- **Remoção dos quadros informativos finais do Dashboard (`/dashboard`)**:
  - Removidos os quadros finais **Próximas Consultas**, **Últimos Atendimentos**, **Lembretes Atrasados** e **Parasitários Atrasados** em `resources/views/dashboard.blade.php`.
  - O painel **"Vacinações Previstas para Hoje"** (Central Automatizada de Vacinas WhatsApp) passa a ser o último elemento informativo do Dashboard.
  - Eliminadas do `app/Http/Controllers/DashboardController.php` as consultas desnecessárias ao banco de dados que alimentavam essas listagens (`$upcomingAppointments`, `$recentRecords`, `$lowStockProducts`, `$overdueReminders` e `$overdueParasiteList`), otimizando ainda mais o carregamento do Dashboard.
## [v1.11.5] — 2026-11-20

### Corrigido
- **Correção Global de Paginação e Setas Desfiguradas**:
  - Implementado conjunto completo de views de paginação Bootstrap 4 / AdminLTE nativas em `resources/views/vendor/pagination/` (`default.blade.php`, `bootstrap-4.blade.php`, `bootstrap-5.blade.php`, `tailwind.blade.php` e versões simples).
  - Eliminado o problema das setas SVG gigantes (Tailwind chevrons sem dimensões explícitas) que preenchiam toda a tela.
  - Traduzido o texto descritivo para Português do Brasil ("Mostrando de X até Y de Z registros") e adicionadas chaves de tradução em `lang/pt_BR.json`, `resources/lang/pt_BR.json` e arquivos de paginação.
  - Criado espaçamento e alinhamento responsivo entre os botões de navegação ("Anterior", "Próximo", números de página) e o texto descritivo (`justify-content-between`, margens verticais `mb-2 mb-md-0`), evitando que fiquem colados.
  - Registrado `Paginator::useBootstrapFour()` e `Paginator::defaultView('vendor.pagination.default')` em `AppServiceProvider.php`.
  - Adicionadas regras de CSS global em `resources/views/layouts/adminlte.blade.php` com trava de dimensão máxima para qualquer SVG de navegação (`max-width: 1.15rem; max-height: 1.15rem;`).
  - Atualizado `installer/setup.iss` para a versão `1.11.5` e gerado novo instalador Windows `AmigoBicho-Instalador-v1.11.5.exe`.
## [v1.11.4] — 2026-11-20

### Removido
- **Remoção dos gráficos do Dashboard (`/dashboard`)**:
  - Removidos os 3 cards visuais de gráficos: **Receita Mensal**, **Atendimentos por tipo** e **Distribuição por Espécie** em `resources/views/dashboard.blade.php`.
  - Removido o carregamento do bundle externo `chart.umd.min.js` e as rotinas de renderização Chart.js, reduzindo o tempo de carregamento da página.
  - Otimizado `app/Http/Controllers/DashboardController.php`, eliminando 3 consultas agregadas ao banco de dados (`revenueByMonth`, `appointmentsByType` e `speciesDistribution`) que eram executadas exclusivamente para esses gráficos.
  - Conforme solicitado, geração do novo instalador mantida pendente para o próximo lote de alterações.
## [v1.11.3] — 2026-11-20

### Melhorado
- **Novo ícone da aplicação com o logotipo Amigo Bicho**:
  - Criado `public/amigo-bicho.ico` multi-resolução (256, 128, 64, 48, 32, 24 e 16 px) gerado por `installer/tools/build-icon.php` a partir de `installer/assets/logo-amigo-bicho.jpg` — logotipo completo nos tamanhos grandes (Área de Trabalho) e cabeças do gato e do cachorro nos tamanhos pequenos (barra de tarefas/listas).
  - Aplicado ao executável do instalador, ao desinstalador, aos atalhos da Área de Trabalho e do Menu Iniciar (`installer/setup.iss`) e aos atalhos de Terminal em rede (`Conectar ao Amigo Bicho (Terminal).bat`, `Criar Atalho no Desktop do Terminal.bat` e `installer/bootstrap.php`).
  - Novo instalador `AmigoBicho-Instalador-v1.11.3.exe`.
## [v1.11.2] — 2026-11-20

### Melhorado
- **Novo Instalador Windows `AmigoBicho-Instalador-v1.11.2.exe`**:
  - Atualizado `installer/setup.iss` para `1.11.2` e compilado instalador completo com a base `database/database.sqlite` compactada (`VACUUM`, `integrity_check=ok`) já contendo os **30.716 registros de vacinação espelhados com 100% de fidelidade ao SISVETW** (`v1.11.1`), a Central Automatizada de Vacinas (`v1.10.0`) e a Melhoria Global de Autocomplete (`v1.11.0`), seguindo integralmente as políticas blindadas da `v1.8.5`.
## [v1.11.1] — 2026-11-20

### Corrigido
- **Auditoria e Espelhamento Rigoroso das Datas de Vacinação (`Data Aplicação` e `Próxima Dose`) com o SISVETW (`DDFI_V01.DBF`)**:
  - Classificação rigorosa de todos os 61.452 registros ativos do `DDFI_V01.DBF` separando **aplicações reais** (30.641 registros) de **anotações/avisos não aplicados** (28.009 linhas como `AVISADO VIA WHATS / X`, `X / X`, `NÃO FEZ`, `TELEFONE NÃO ATENDE`, `RECOMENDO TUTORA`, `DEIXOU A VACINA PAGA`, etc.) que anteriormente eram importados erroneamente como vacinas aplicadas — eliminando datas de aplicação falsas (inclusive futuras em 2026–2028) e atrasos reais que estavam ocultos/empurrados 1 ano adiante.
  - Preservação de 11.824 anotações de contato do SISVETW no campo `last_contact_notes`/`last_contact_at` da vacina real correspondente (sem gerar vacinas falsas).
  - Regra de prioridade em 3 níveis baseada no bloco físico `recno + 1` do `DDFI_V01.DBF` para vincular `next_date`, corrigindo colisões entre códigos distintos (ex.: Ficha `5034` V10 Adulto `26/09/2026` → `26/09/2027`) e notas antigas remanescentes (ex.: Ficha `4629`).
  - Nova migration (`2026_11_20_110000_make_date_nullable_on_vaccinations_table`) permitindo importar fielmente os 75 agendamentos puros do SISVETW sem dose aplicada anterior (`status = 'scheduled'`, `date = NULL`, `next_date = <data exata do SISVETW>`), recuperando 13+ agendamentos futuros de filhotes e exames (ex.: Fichas `5079`, `5080`, `5081`, `4104`, `5074`, `5078`, `5087`, `5001`).
  - Atualizados `VaccinationController` (`index`, `certificate`, `forecast`), `VaccinationNotificationCenterService` (conclusão automática de agendamentos com `date = NULL` + famílias vacinais `111`, `019/50`, `30/033`) e badge `Agendada` em `vaccinations/index.blade.php`.
  - Verificação integral pós-reimportação: **0 divergências** entre `date`/`next_date` e `DDFI_V01.DBF` nos 30.716 registros finais e **100% dos demais módulos preservados intactos**.
## [v1.11.0] — 2026-11-19

### Melhorado
- **Melhoria Global nos Campos de Pesquisa / Autocomplete (`public/js/global-autocomplete.js`)**:
  - Centralizada a inicialização global dos **110+ campos** `<x-tom-select>` (em 59 telas) e campos `.select2` em `public/js/global-autocomplete.js`, removendo `openOnFocus: false` de `layouts/adminlte.blade.php`.
  - Todos os campos de pesquisa com autocomplete agora **abrem imediatamente a lista de opções ao clicar ou receber foco**, mantendo a filtragem por digitação, fechamento automático após seleção sem reabertura em loop, `z-index` compatível com modais Bootstrap e limite seguro de 80 opções renderizadas no DOM (evitando lentidão em listas com milhares de pets/tutores).
  - Adicionado suporte nativo centralizado para carregamento via AJAX (`data-ajax-url`) com `preload: 'focus'` e cache em memória (TTL 60s), compatibilidade com DOM dinâmico (`MutationObserver` + Livewire `morph.updated` + modais Bootstrap) e fallback seguro para campos `.select2` (ex.: `invoices/create.blade.php`).
- **Novo Instalador Windows `AmigoBicho-Instalador-v1.11.0.exe`**:
  - Compilado com todas as melhorias acumuladas (`v1.9.0` Vacinações/Laboratório + `v1.10.0` Central Automatizada de Vacinas WhatsApp + `v1.11.0` Autocomplete Global), seguindo integralmente as políticas blindadas de CRLF/ASCII, `bootstrap.php`, `APP_KEY` automática e permissões de pasta.
## [v1.10.0] — 2026-11-19

### Adicionado
- **Central Automatizada de Notificações e Lembretes de Vacinação via WhatsApp**:
  - **Painel de Vacinações no Dashboard**: 7 indicadores clicáveis (Vencem Hoje, Em Atraso, Próximos 7 dias, Próximos 30 dias, WhatsApp Enviadas, Aguardando Envio e Falhas de Envio) + tabela detalhada de vacinações previstas para hoje com ações rápidas (histórico, cadastro do animal, cadastro do tutor, pré-visualização e envio manual de WhatsApp, registrar contato e registrar vacinação aplicada).
  - **Central Administrativa (`/central-vacinas`)**: abas dedicadas para Acompanhamento por Classificação, Histórico e Fila de Mensagens (com 7 estados: Preparada, Aguardando envio, Enviada à API, Entregue, Lida, Com falha e Cancelada + botão Reprocessar), Gestão de Tutores (sem telefone válido, sem autorização LGPD, recusados e autorizados) e Configurações Gerais + 3 Modelos de Mensagens Editáveis (protegidos por `can:configuracoes`).
  - **Rotina Automática Diária (`php artisan vaccines:process-reminders`)**: executada no horário configurável (padrão `09:00`, `America/Sao_Paulo`), com trava anti-concorrência (`Cache::lock` / `withoutOverlapping()`), chave única `idempotency_key` no banco contra duplicidades, periodicidade configurável para atrasos e limite máximo de tentativas; inclui script `installer/instalar-agendador-windows.bat` para Windows Task Scheduler.
  - **Reutilização da Integração WhatsApp + Webhooks**: reutiliza integralmente `NotificationService` (Z-API, Cloud API, Weni, Twilio), extrai `messageId`/`zaapId` na Z-API e adiciona endpoint `POST /api/whatsapp/webhook/{provider}` para confirmação assíncrona de entrega (`delivered`) e leitura (`read`).
  - **Controle de Consentimento LGPD (Opt-in/Opt-out)**: campos `whatsapp_opt_in`, `whatsapp_opt_in_at`, `whatsapp_opt_out_at` e `whatsapp_opt_in_source` em `tutors` + controle no `TutorForm` e na Central; mensagens automáticas só são enviadas mediante autorização expressa.
  - **Conclusão e Cancelamento Automáticos**: ao registrar nova vacinação aplicada ou alterar `next_date`, o sistema conclui a pendência anterior e cancela automaticamente lembretes futuros relacionados.
## [v1.9.0] — 2026-11-19

### Adicionado
- **Campo Laboratório no Módulo de Vacinação**:
  - Nova migration (`2026_11_19_100000_add_laboratory_and_sisvetw_tracking_to_vaccinations`) adicionando a coluna `laboratory` (sincronizada com `manufacturer`), `status`, e campos de rastreabilidade (`sisvetw_recno`, `sisvetw_ficha`, `sisvetw_cod_vac`) na tabela `vaccinations`, além da tabela de mapeamento permanente `sisvetw_pet_maps`.
  - Campo **Laboratório** (com autocomplete de laboratórios veterinários + texto livre) e **Lote / Partida** e **Dose** disponibilizados no cadastro, edição, visualização, listagem geral (com busca por laboratório/lote), previsão de vacinas, ficha clínica do animal, portal do tutor, carteira de vacinação, certificado PDF e relatório impresso.
- **Reimportação Controlada e Exclusiva de Vacinações do SISVETW (`php artisan sisvetw:reimport-vaccinations`)**:
  - Serviço `SisvetwVaccinationReimportService` com suporte a `--dry-run`, `--rollback=<ndjson>`, preservação automática de lançamentos manuais feitos na Vetessense e mapeamento seguro 1-para-1 de animais (`sisvetw_pet_maps`).

### Corrigido
- **Datas Originais de Aplicação e Próxima Dose das Vacinas (SISVETW → Vetessense)**:
  - Eliminado o cálculo artificial `+1 ano` que distorcia todos os 61.429 registros importados anteriormente; agora `date` e `next_date` refletem exatamente as datas reais registradas em `DDFI_V01.DBF` (49.692 vacinas com próxima dose real vinculada e 8.958 sem próxima dose definida como `NULL`), consolidando 2.402 agendamentos futuros sem criar registros falsos de aplicação no futuro.
  - Corrigida exibição do nome da vacina na Carteira de Vacinação (`card-print.blade.php`) e da próxima dose no Certificado PDF (`certificate-pdf.blade.php`).
## [v1.8.5] — 2026-11-18

### Corrigido
- **Reescrita Completa e Blindagem dos Scripts `.bat` e do Instalador Desktop (`v1.8.5`)**:
  - **Quebras de linha Windows (CRLF) + ASCII puro**: convertidos `iniciar.bat`, `installer/instalar.bat`, `Conectar ao Amigo Bicho (Terminal).bat` e `Criar Atalho no Desktop do Terminal.bat` de LF (Unix) para CRLF estrito (`\r\n`) e adicionada regra `*.bat text eol=crlf` no `.gitattributes` (eliminando erros de salto `goto` e corrupção de blocos no `cmd.exe`).
  - **Eliminação de lógica frágil em lote**: movida toda a validação de ambiente, geração automática de `APP_KEY` vazia no `.env`, inspeção rápida do SQLite via PDO, detecção inteligente de IP da rede local (ignorando adaptadores virtuais WSL/Hyper-V) e geração de `server_info.txt`/atalho `.url` para o script dedicado `installer/bootstrap.php`.
  - **Servidor HTTP direto e abertura sincronizada do navegador**: `iniciar.bat` agora detecta se a porta 8181 já está ativa, inicia `php -S 0.0.0.0:8181 -t public server.php` diretamente com 512M de memória e 256M de upload, e aguarda o servidor responder na porta antes de abrir o navegador.
  - **Caminho absoluto para SQLite**: ajustado `config/database.php` para resolver `database/database.sqlite` sempre via `database_path('database.sqlite')`, independente do diretório de trabalho.
  - **Permissões e limpeza no instalador Inno Setup (`installer/setup.iss`)**: exclusão de arquivos locais de desenvolvimento (`.env`, caches em `bootstrap/cache/*.php`, `server_info.txt`, backups antigos) e concessão automática de permissão de escrita (`users-modify` + `icacls`) nas pastas de dados (`database`, `storage`, `bootstrap/cache`).
  - **PHP portátil otimizado**: `installer/runtime/php/php.ini` atualizado com `upload_max_filesize = 256M`, `post_max_size = 256M`, `max_execution_time = 120`, `date.timezone = "America/Sao_Paulo"` e `extension=intl`.
  - **Scripts de Terminal em rede corrigidos**: corrigida extração de nome de servidor em caminhos UNC (`tokens=1 delims=\`) e detecção automática de Área de Trabalho (compatível com redirecionamento OneDrive).
## [v1.8.4] — 2026-11-18

### Corrigido
- **Correção da Rotina de Inicialização do Banco no Instalador e Servidor**:
  - Eliminação da falha de sintaxe de lote (`'else' não é reconhecido como um comando interno ou externo`) nos scripts `iniciar.bat` e `installer/instalar.bat` através de rotulagem direta com `goto :db_ready`.
  - Normalização da detecção de caminho absoluto (`cd /d "%~dp0.."`) em `installer/instalar.bat`, evitando falsos negativos com caminhos relativos contendo `..\` que causavam a recriação indevida da base de dados pré-existente.
  - Otimização do seeder `GeoSeeder` com guard de contagem (`City::count() >= 5000`) e transação `DB::transaction()`, eliminando o atraso de mais de 10 minutos (614 segundos) na inserção de cidades brasileiras.
## [v1.8.3] — 2026-11-18

### Corrigido
- **Correção da Conexão Padrão de Banco de Dados para SQLite no Instalador Desktop**:
  - Ajuste de `config/database.php` definindo `default => env('DB_CONNECTION', 'sqlite')` (evitando fallback incorreto para MySQL em máquinas sem servidor MySQL instalado).
  - Atualização do modelo `.env.example` com `DB_CONNECTION=sqlite` e `DB_DATABASE=database/database.sqlite`.
  - Inclusão de rotina de auto-recuperação nos scripts `iniciar.bat` e `installer/instalar.bat` para garantir que o arquivo `.env` utilize SQLite automaticamente.
  - Empacotamento explícito do `.env` com SQLite pré-configurado no instalador Inno Setup (`installer/setup.iss`).
- **Aumento do Limite de Memória PHP para 512M (Correção do Erro Fatal na Tela de Pets)**:
  - Adição de `@ini_set('memory_limit', '512M')` em `bootstrap/app.php`, `public/index.php` e `server.php` para garantir execução estável mesmo com grande volume de dados ou Livewire.
- **Exclusão Segura de Pets com Tutores Vinculados**:
  - Ajuste no evento de exclusão do modelo `Pet` e no método `PetController::destroy` para desvincular os tutores automaticamente (`detach()`) dentro de transação, eliminando o erro `RuntimeException`.
- **Formulário de Funcionários (Unidade, Departamento, Cargo e Tipo de Contrato)**:
  - Otimização do componente Livewire `EmployeeForm` para renderizar dinamicamente as opções de Unidade, Departamento, Cargo e Tipo de Contrato sem perda de estado em re-renderizações.
  - Criação do seeder `DepartmentPositionSeeder` e inclusão automática de `BreedDefaultSeeder` no `DatabaseSeeder` e rotinas de inicialização.
## [v1.8.2] — 2026-11-18

### Adicionado
- **Ficha Clínica Veterinária Completa do Animal (Castrado, Bravo, Patologias e Cirurgias)**:
  - Adição dos campos `is_neutered` (Castrado: Sim / Não), `is_aggressive` (Animal Bravo / Alerta de Manejo), `pathologies` (Patologias / Condições Pré-existentes) e `surgical_history` (Cirurgias Prévias) na tabela `pets` e modelo `Pet`.
  - Exibição de banner de alerta vermelho destacado na ficha clínica do paciente para animais bravos (`ANIMAL BRAVO / CUIDADO NO MANEJO CLÍNICO`), visível também nas listagens e na impressão oficial da ficha.
  - Alertas de patologias pré-existentes (cardiopata, diabético, atópico, etc.) e histórico cirúrgico em destaque visual no perfil do paciente.
  - Barra de ações rápidas clínicas na ficha do animal (`pets/show.blade.php`), com acesso direto em 1 clique para Novo Atendimento, Vacina, Vermífugo/Antiparasitário (Simparic), Receita, Pedido de Laboratório, Exame de Imagem, Emitir Termo e Atestado de Viagem.
  - Card integrado de **Vermífugos e Antiparasitários** no perfil do animal com indicação visual de repetições/reforços vencidos ou em dia.
- **Data de Nascimento do Tutor**:
  - Inclusão do campo `birth_date` na tabela `tutors` e no formulário de cadastro/edição do tutor (`TutorForm`), com exibição no perfil do cliente.
- **7 Modelos Oficiais de Termos de Consentimento Veterinário**:
  - Criação do seeder `ConsentTemplateSeeder` com 7 modelos pré-cadastrados conforme padrões ético-jurídicos do CFMV:
    1. *Termo de Consentimento para Internamento Hospitalar*
    2. *Termo de Consentimento para Eutanásia e Destinação de Cadáver*
    3. *Termo de Consentimento e Risco Cirúrgico / Anestésico*
    4. *Termo de Ciência e Cuidados para Paciente Atópico / Dermatite Alérgica*
    5. *Termo de Esclarecimento e Consentimento de Vacinação*
    6. *Termo de Ciência e Autorização para Tosa de Raças com Subpelo (Spitz Alemão, Chow Chow, Husky, etc.)*
    7. *Termo de Declaração Sanitária e Viagem / Trânsito Animal*
  - Preenchimento dinâmico e inteligente: ao selecionar o animal ou o modelo de termo, o sistema preenche automaticamente os dados do tutor, documento e o texto completo do termo para assinatura e impressão imediata.
## [v1.8.1] — 2026-11-18

### Adicionado
- **Instalador Autônomo para Windows 10 e 11 e Suporte a Rede Local (Terminais Clientes)**:
  - Geração de instalador executável completo (`AmigoBicho-Instalador-*.exe`) via Inno Setup 6 compilando a aplicação, o banco SQLite com dados reais importados, todas as dependências e o motor PHP 8.4 ZTS integrado.
  - Script de inicialização do Servidor (`iniciar.bat`) com vinculação a todas as interfaces de rede (`--host=0.0.0.0 --port=8181`), memória ampliada para 512M (`-d memory_limit=512M`), liberação automática da porta no Firewall do Windows e abertura automática do navegador.
  - Arquitetura de rede local (LAN) com pasta compartilhada: qualquer terminal cliente acessa a pasta `\\SERVIDOR\Amigo Bicho` e conecta-se à aplicação instantaneamente através do script `Conectar ao Amigo Bicho (Terminal).bat` ou do atalho `Amigo Bicho - Terminal.url`, sem necessidade de instalar PHP ou servidores adicionais no terminal.
  - Script utilitário `Criar Atalho no Desktop do Terminal.bat` para instalação com 1 clique do atalho na Área de Trabalho dos computadores clientes com ícone oficial.
  - Preservação da base de dados SQLite (`database/database.sqlite`) com flag `onlyifdoesntexist` no instalador, garantindo que futuras atualizações nunca sobrescrevam os dados clínicos e cadastrais já existentes.
## [v1.8.0] — 2026-11-18

### Adicionado
- **Módulo Completo de Backup e Restauração da Base de Dados**:
  - Desenvolvimento do serviço `App\Services\Backup\BackupService` para execução, agendamento, compactação Gzip, validação de integridade e restauração completa de bases de dados (SQLite e MySQL).
  - Rotina de backup manual sob demanda com suporte a compactação rápida e download direto.
  - Rotina automática periódica e configurável pelo usuário: seleção de frequência (a cada 6h, a cada 12h, diária, semanal ou mensal), horário de disparo e política de retenção por dias.
  - Suporte a múltiplos locais de destino: além do armazenamento local do sistema (`storage/app/backups`), permite configurar pastas externas ou de rede (HD externo, pendrive, etc.) com teste de gravação em tempo real.
  - Rotina de restauração segura (via lista de backups ou upload de arquivo `.sql`, `.sqlite`, `.gz`) com geração automática de snapshot prévio de segurança e confirmação explícita de segurança (`RESTAURAR`).
  - Criação do comando CLI `php artisan backup:restore {file} {--no-snapshot}` para restaurações avançadas via terminal.
  - Inclusão do botão de acesso **"Backup do Sistema"** no menu lateral posicionado logo abaixo da opção **"Configurações"**.
## [v1.7.5] — 2026-11-18

### Alterado
- **Novo Logo Oficial Amigo Bicho no Topo do Menu Lateral (Sidebar)**:
  - Substituição do texto estático "Amigo Bicho / Clínica Veterinária" no topo do menu lateral pelo novo logotipo oficial ilustrado (gato, cachorro e tipografia oficial).
  - Dimensionamento responsivo no layout AdminLTE (`max-height: 110px; max-width: 175px`) com cantos arredondados (`border-radius: 12px`), sombra sutil e destaque sobre o fundo escuro do menu lateral.
  - Suporte completo ao modo recolhido (`sidebar-collapse`), redimensionando o logotipo automaticamente para 42x42px centralizado.
  - Atualização dos arquivos de imagem padrão e de fallback em `public/img/logo-sidebar.png`, `public/img/logo-amigobicho.png`, `public/img/logo-default.png` e `public/img/logositebackft.png`.
## [v1.7.4] — 2026-11-18

### Corrigido
- **Campos de Funcionário no Modal (Unidade, Departamento, Cargo e Tipo de Contrato)**:
  - Substituição de componentes `<x-tom-select>` com `wire:ignore` por selects HTML nativos do Bootstrap 4 integrados ao Livewire v3 (`wire:model` e `wire:model.live`), eliminando o problema de campos em branco no modal.
  - Implementação de filtragem dinâmica reativa de cargos por departamento (`updatedDepartmentId`), preservando o cargo selecionado na edição de funcionários existentes.
  - Remoção de regra de senha obrigatória no contexto de funcionários (`employee`), alinhando o backend com a interface onde o funcionário recebe convite por e-mail para definir sua própria senha.
  - Remoção de scripts desnecessários e incompatíveis de recarga de TomSelect (`refreshTomSelects`) nas listagens e detalhes de funcionários e usuários.
- **Otimização de Memória e Busca de Tutores no Modal de Pets**:
  - Eliminação da renderização de 2.824 elementos `<option>` no DOM do modal de Pets, substituindo por busca interativa leve (`tutorSearch`) com autocompletar e limite de resultados, reduzindo drasticamente o processamento do Livewire v3.
  - Configuração de `ini_set('memory_limit', '512M')` no `public/index.php`, prevenindo erros de memória exaurida (`Allowed memory size exhausted`) ao lidar com bases volumosas.
  - Remoção de carregamentos desnecessários de todos os tutores em `PetController::create()` e `PetController::edit()`.
- **Desvinculação Segura e Exclusão de Pets Sem Registros Clínicos**:
  - Ajuste do hook `deleting` no modelo `Pet` para desvincular automaticamente os registros de `pet_tutor` ao excluir o animal, impedindo o disparo de `RuntimeException` não tratada.
  - Proteção mantida e validada amigavelmente contra exclusão de animais que possuam prontuários, agendamentos ou histórico de vacinação.
## [v1.7.3] — 2026-11-18

### Corrigido
- **Otimização Extrema do Livewire PetForm e Suporte Universal a Raças**:
  - Remoção da propriedade pública pesada `$tutors` que serializava 2.824 modelos no estado do Livewire (reduzindo o payload de rede de 1,6 MB para <5 KB e eliminando travamentos de DOM no modal).
  - Implementação do hook nativo do Livewire v3 `updatedSpecies($value)` para recarga imediata e sem conflitos de rede ao trocar de espécie.
  - Expansão do catálogo `breed_defaults` para 202 raças abrangendo todas as espécies (caninos, felinos, equinos, bovinos, aves, lagomorfos, roedores e répteis).
  - Adicionada opção "Outra / Não listada (digitar manualmente)..." com campo de texto automático para qualquer espécie ou raça não catalogada.
  - Limpeza forçada de views e caches compilados do Blade.
## [v1.7.2] — 2026-11-18

### Corrigido
- **Catálogo de Raças e Seleção no Formulário do Pet**:
  - Povoamento e sincronização da tabela `breed_defaults` com 140 raças catalogadas (seeder padrão + raças da base legada).
  - Atualização do componente Livewire `PetForm` para exibir todas as raças disponíveis e filtrar dinamicamente por espécie via `wire:model.live`.
  - Vínculo automático de `breed_default_id` em todos os 4.271 animais cadastrados.
- **Tratamento Seguro na Exclusão de Pets**:
  - Correção de erro `RuntimeException` ao tentar excluir um pet com vínculo de tutor em `PetController::destroy`.
  - Desvinculação transacional segura do tutor antes de remover pets de teste sem prontuários ou agendamentos, com validações amigáveis contra remoção de animais com histórico clínico ativo.
## [v1.7.1] — 2026-11-18

### Corrigido
- **Otimização de Memória e Paginação em Listagens com Base Real Volumosa**:
  - Correção de estouro de memória (`Allowed memory size exhausted`) ao acessar `/pets` e demais telas de listagem após a carga dos 4.271 animais e 2.824 tutores reais.
  - Implementação de paginação de 20 registros por página em `PetController::index`, `TutorController::index`, `ProductController::index`, `VaccinationController::index`, `MedicalRecordController::index` e `AppointmentController::index`.
  - Otimização de consultas adicionando `withCount('pets')` no `TutorController` para eliminar queries N+1 na contagem de animais por tutor.
  - Adicionados filtros avançados de busca por texto, espécie, categoria e intervalo de datas com links de paginação persistentes (`withQueryString()`) nas views Blade correspondentes.
  - Configurado limite de memória de segurança de 512M no `AppServiceProvider::boot()` para navegação web e operações em lote.
  - Consumo de memória de pico na renderização de `/pets` reduzido de >128 MB para apenas 49 MB.
## [v1.7.0] — 2026-11-18

### Adicionado
- **Importador de Base Legada FoxPro (SISVETW -> Amigo Bicho)**:
  - Criação do comando Artisan `php artisan sisvetw:import {--path=C:\SISVETW} {--fresh} {--dry-run}` para migração completa e segura da base legada em Visual FoxPro (.DBF e .FPT).
  - Desenvolvimento do serviço `App\Services\SisvetwImportService` com leitor binário nativo puro PHP para arquivos DBF e blocos de memo FPT com transcodificação CP1252/Windows-1252 para UTF-8.
  - Implementação de processamento em streaming via PHP Generators (`yield`) e gravação em lotes (batch inserts de 1.000 registros), garantindo consumo de memória constante O(1).
  - Rotina de higienização prévia (`--fresh`) de tabelas transacionais e operacionais para descarte seguro de dados fictícios de demonstração antes da carga real.
  - Carga real completa com integridade referencial validada:
    - **Fornecedores (`DDFORN01.DBF`)**: 3 fornecedores importados.
    - **Produtos e Estoque (`DDPROD01.DBF`)**: 591 produtos/medicamentos com códigos de barras, unidades, preços de custo/venda e níveis de estoque.
    - **Tutores / Clientes (`DDPROP01.DBF`)**: 2.824 tutores com telefones sanitizados e vínculos familiares.
    - **Animais / Pacientes (`DDFICH01.DBF`)**: 4.271 animais mapeados com raças, espécies (canino, felino, etc.), pelagem, datas de nascimento e vínculos `pet_tutor`.
    - **Históricos Clínicos e Prontuários (`ddfich01.FPT`)**: 2.466 registros médicos históricos preservados e consolidados em `medical_records`.
    - **Histórico de Vacinações (`DDFI_V01.DBF`)**: 61.429 aplicações de vacinas com lotes, laboratórios e datas de revacinação.
    - **Histórico de Pesagens (`DDPESO01.DBF`)**: 9.017 pesagens cronológicas importadas em `weight_records`, atualizando o peso mais recente no cadastro de cada paciente.
    - **Agendamentos e Atendimento (`DDAGEN02.DBF` + `.FPT`)**: 5.000 agendamentos históricos importados e vinculados à unidade principal.
  - Adicionada proteção de paginação e limitação segura nas rotas de relatório geral de vacinações (`VaccinationController::reportPrint` e `reportPdf`) contra sobrecarga de memória em bases volumosas.
## [v1.6.0] — 2026-11-17

### Adicionado
- **Finalização de 100% dos Módulos do Sistema de Impressão e PDF (Projeto Amigo Bicho)**:
  - **Módulo Hospedagem (Hotel Pet)**: Ficha de hospedagem individual (`boardings/{id}/print` e `pdf`) contendo dados do animal, tutor, período, diária, instruções de alimentação/medicação, tarefas diárias e assinaturas.
  - **Módulo Odontologia / Gráfico Dental**: Ficha de odontograma e avaliação clínica bucal (`dental-charts/{id}/print` e `pdf`) com índice de tártaro, gengivite, halitose, condições dentárias registradas por dente/quadrante e recomendações.
  - **Módulo Monitoramento Anestésico**: Boletim anestésico cirúrgico (`anesthesia-monitorings/{id}/print` e `pdf`, formato paisagem) com protocolo, MPA, indução, manutenção, taxa de fluidos e curva cronológica de sinais vitais (FC, FR, SpO2, PA Sist/Diast, Temp, ETCO2 e plano).
  - **Módulo Comissões**: Comprovante individual de comissão por atendimento (`commissions/{id}/print` e `pdf`) e Relatório Geral de Comissões por período/profissional (`commissions/report/print` e `pdf`, formato paisagem) com totalizações de vendas e comissões.
  - **Módulo Escala da Equipe**: Espelho de escala de trabalho e plantões (`staff-schedules/print` e `pdf`, formato paisagem) com turnos, horários, unidades e resumo por profissional.
  - **Módulo Solicitações de Folga e Afastamentos**: Relatório gerencial de folgas e afastamentos da equipe (`staff-time-off/print` e `pdf`) com status de aprovação e períodos.
  - **Módulo Telemedicina / Teleconsultas**: Ficha e registro de teleconsulta (`teleconsultations/{id}/print` e `pdf`) com plataforma utilizada, horários de início/fim, duração e observações clínicas.
  - **Módulo Protocolos de Vacinação**: Manual e calendário de protocolos vacinais (`vaccine-protocols/print` e `pdf`) com divisão por espécies (canina, felina, etc.), indicação de vacinas core/não-core, doses iniciais e intervalos de reforço.
  - **Relacionamento Universal Pet-Tutor**: Adicionados métodos `tutor()` e accessor `getTutorAttribute()` no modelo `Pet` para resiliência e integridade em todas as telas e impressões.
  - **Expansão da Suíte de Testes Automatizados**: `tests/Feature/Controllers/PrintPdfComprehensiveTest.php` expandido para 25 testes completos e 101 asserções, com 100% de sucesso.

## [v1.5.0] — 2026-11-17

### Adicionado
- **Implementação Completa e Padronizada de Impressão e Geração de PDF (Projeto Amigo Bicho)**:
  - Criação do layout central de impressão A4 `resources/views/layouts/print.blade.php` com suporte a orientação Retrato/Paisagem, barra de ferramentas de controle (`window.print()`, download de PDF e fechar) oculta na impressão (`@media print`), e inclusão automática do cabeçalho oficial padronizado `<x-report-header />`.
  - Serviço centralizado `App\Services\DocumentPdfService` integrando Dompdf com sanitização de nomes de arquivos, suporte a stream e download em conformidade com o padrão visual Amigo Bicho.
  - **Módulo Pets (Animais)**: Ficha cadastral e clínica completa individual imprimível (`pets/{pet}/print`) e para download em PDF (`pets/{pet}/pdf`), com histórico de vacinas, vermífugos, pesagens e prontuários.
  - **Módulo Tutores**: Ficha cadastral completa do tutor (`tutors/{tutor}/print` e `pdf`) com relação de animais vinculados, dados de contato e termo de declaração.
  - **Módulo Prontuários (Atendimentos Clínicos)**: Ficha individual de consulta com anamnese, sinais vitais, diagnóstico e conduta (`medical-records/{id}/print` e `pdf`) e Histórico Clínico Cronológico Geral do animal (`pets/{pet}/medical-records/print` e `pdf`).
  - **Módulo Vacinas**: Carteira de vacinação do animal (`pets/{pet}/vaccination-card/print` e `pdf`), Relatório Geral de Imunizações (`vaccinations/report/print` e `pdf`) e padronização do certificado de vacinação existente.
  - **Módulo Vermífugos e Antiparasitários**: Histórico individual de aplicações do animal (`pets/{pet}/parasite-controls/print` e `pdf`) e Relatório Geral de Controle de Parasitas (`parasite-controls/report/print` e `pdf`).
  - **Módulo Laboratório**: Laudo laboratorial detalhado com tabela de resultados, faixas de referência e destaque de alterações (`laboratory-orders/{id}/print` e `pdf`).
  - **Módulo Diagnóstico por Imagem**: Laudo de raio-x e ultrassonografia (`imaging-exams/{id}/print` e `pdf`) com descrição de achados, impressão diagnóstica e recomendações.
  - **Módulo Cirurgias**: Ficha e boletim cirúrgico (`surgeries/{surgery}/print` e `pdf`) com avaliação pré-operatória, descrição técnica, cuidados pós-operatórios e assinaturas.
  - **Módulo Internação**: Ficha completa de internação (`hospitalizations/{hospitalization}/print` e `pdf`) com dados de admissão, evolução diária, fluidoterapia, prescrições e resumo de alta.
  - **Módulo Termos de Consentimento**: Termo de Consentimento Livre e Esclarecido padronizado (`consent-forms/{consentForm}/print` e `pdf`).
  - **Módulo Certificados Sanitários**: Padronização visual do cabeçalho do Certificado Sanitário e do Certificado Veterinário Internacional (CVI) com `<x-report-header />` e rota de impressão em navegador.
  - **Módulo Banho & Tosa (Pet Shop)**: Ordem de Serviço individual (`grooming/{appointment}/order/print` e `pdf`) com checklist de entrada/saída, comportamento, restrições e termos; e Programação Diária do Banho & Tosa (`grooming-board/print` e `pdf`).
  - **Módulo Pacotes e Assinaturas (Pet Shop)**: Contrato e Ficha de Controle de Utilização de Pacote (`pet-shop-subscriptions/{sub}/print` e `pdf`) com saldo de créditos e histórico de consumos.
  - **Módulo Transporte Pet (Táxi Dog)**: Ordem de transporte (`pet-transports/{transport}/print` e `pdf`) com rota (coleta e destino), horários, pertences e confirmação de entrega.
  - **Módulo Estoque & Inventário**: Listagem de Inventário Físico para contagem e posição de estoque (`products/inventory/print` e `pdf`), Extrato de Movimentações (`stock/movements/print` e `pdf`) e Relatório de Lotes com Vencimento Próximo (`stock/expiring/print` e `pdf`).
  - **Módulo Pedidos de Compra**: Pedido de compra e espelho para fornecedor (`purchase-orders/{po}/print` e `pdf`) com guia de conferência física de recebimento.
  - **Módulo Faturas & Recibos (Financeiro)**: Fatura e Recibo de Quitação Financeira (`invoices/{invoice}/print` e `pdf`) com discriminação de serviços/produtos e declaração de quitação.
  - **Módulo Relatórios Financeiros**: Extrato de faturamento e exportação em PDF estruturado (`reports/export/print` e `reports/export/pdf`).
  - **Módulo Medicamentos Controlados (Portaria 344)**: Livro de Registro e Mapa Mensal de Substâncias Controladas (`controlled-substances/reports/monthly/print` e `pdf`) com assinatura da Resp. Técnica Dra. Joelma Scarabelli Neves.
  - Testes automatizados de integração completos em `tests/Feature/Controllers/PrintPdfComprehensiveTest.php` cobrindo 18 modalidades com 74 asserções bem-sucedidas.
## [v1.4.11] — 2026-11-17

### Alterado
- **Identidade e Rebranding Completo para Amigo Bicho**:
  - Atualização de todas as ocorrências, textos de exibição, rodapés, cabeçalhos e fallbacks de branding de `VetEssence` para `Amigo Bicho` em todas as views Blade (`adminlte`, `app`, `guest`, `mobile`, `sidebar`, `portal`, `branding`, `prescriptions`, `health-certificates`, `invoices`, `vaccinations`).
  - Atualização dos modelos e comandos de e-mail, SMS, lembretes de vacina e rotinas de agendamento para assinar como `Amigo Bicho` e `Equipe Amigo Bicho`.
  - Atualização dos descritores de fatura em gateways de pagamento (Mercado Pago e Payer) para `AMIGO BICHO`.
  - Atualização das chaves e descrições PIX para `AMIGO BICHO CLINICA VETERINARIA` e `admin@amigobicho.com`.
  - Atualização dos manuais de usuário, manuais técnicos, tutores e documentação oficial (`resources/docs`, `README.md`, `install.sh`).
  - Limpeza total de referências obsoletas em testes unitários e de integração.
## [v1.3.0] — 2026-11-17

### Adicionado
- **Projeto Amigo Bicho (Fase 2)**:
  - Identidade visual da Clínica Veterinária e Pet Shop Amigo Bicho com logotipo oficial e paleta de cores institucional (verde esmeralda, verde escuro corporativo, laranja acolhedor).
  - Parametrização cadastral da filial matriz com localização em Assis Chateaubriand - PR (Rua Rio de Janeiro, 178 - Jardim América, CEP 85935-000, telefones (44) 3528-2481 / (44) 99833-0660).
  - Cadastro da Dra. Joelma Scarabelli Neves como Médica Veterinária e Responsável Técnica (CRMV-PR 08147).
  - Seeder de configurações institucionais `AmigoBichoSettingsSeeder` integrado à execução do `DatabaseSeeder`.
  - Testes de feature `AmigoBichoBrandingTest` para validação de branding, seeders e escopo geográfico.

## [v1.2.1] — 2026-10-08
## [v1.2.0] — 2026-10-08

### Adicionado
- Controle de medicamentos fracionáveis por unidade (`ml`, `mg`, `g`, comprimido, dose e unidade).
- Lotes e recipientes por filial, consumo parcial, devolução, FEFO e validade pós-abertura.
- Reservas para atendimento/internação, notificações para Farmácia e registros de administração.
- Preço/custo separado para embalagem inteira e unidade fracionada.
- Idempotência no ledger de movimentos e compatibilidade gradual com `products.stock`.
## [v1.1.5] — 2026-10-08
## [v1.1.4] — 2026-08-13
## [v1.1.3] — 2026-08-13
## [v1.1.2] — 2026-08-13
## [v1.1.1] — 2026-08-13
## [v1.1.0] — 2026-08-13
## [v1.0.3] — 2026-08-10

### Alterado
- **Gateways de pagamento na documentação**: README, manual técnico e manual do usuário passam a citar apenas os gateways disponíveis para uso — **PIX**, **Mercado Pago** e **MultiplusCard (PinPDV)**. Removidas as referências a Payer (suspenso), PagSeguro, Stripe e Stone (não disponíveis na UI).
## [v1.0.2] — 2026-08-10

### Alterado
- **Provedores fiscais desativados**: FocusNFe e Spedy desativados na emissão de notas (NFS-e, NFC-e e NF-e). Deixaram de ser selecionáveis na Configuração NF — a validação aceita apenas Webmania® e NFE.io. As classes `FocusNfeProvider`/`SpedyProvider` e os mapeamentos de resolução foram mantidos no código (configs existentes continuam funcionando). Referências removidas da documentação (manuais usuário e técnico).
- **Rodapé corrigido**: lado esquerdo passa a exibir o **nome da clínica** vindo do branding (`© 2026 {clínica}`) em vez do texto fixo "Clínica Veterinária"; lado direito exibe **Amigo Bicho** com a versão atual (`config('app.version')`, arquivo `VERSION`) em vez do "v1.0" fixo e do nome de clínica do branding.
## [Não versionado] — 2026-08-03

### Adicionado
- **Emissão automática de notas opcional**: checkbox `Emissão automática ao confirmar pagamento` nas configurações NFS-e e NF-e/NFC-e (`emit_auto`). Se desativado, a nota deixa de ser emitida automaticamente no pagamento e passa a ser emitida apenas manualmente pelo botão "Emitir Nota Fiscal" na fatura paga. Comportamento padrão mantido (auto-emissão ativa).
- **Autoversionamento**: comando `php artisan version:bump [major|minor|patch|X.Y.Z]` com fonte única em `VERSION`; atualiza `package.json`, README badge, changelog, tag git e GitHub Release; exibe versão atual na página de Auto-Update

### Corrigido
- Listener `EmitirNfseOnPaid`/`EmitirNfeOnPaid` respeitam a flag `emit_auto` antes de emitir

## [v1.0.1] — 2026-08-03

### Adicionado
- **PIX: regra de conflito revisada**: PIX não conflita mais com outros provedores (apenas com outro PIX). Gateways não-PIX ignoram PIX na verificação de conflito
- **PIX: exibição por unidade**: QR Code PIX aparece apenas se houver gateway PIX ativo. Precedência: unidade específica → fallback global
- **PIX no Portal**: QR Code só exibido se gateway PIX ativo para canais portal/both
- **MultiplusCard (PinPDV)**: provider completo com webhook, polling, TipoPagamento, suporte a PDV e Ambos
- **Mercado Pago PDV avançado**: terminal Point Smart 2, sandbox auto-simulate, 409 Conflict retry, cancelPendingOrdersOnTerminal, listagem de devices, auto-PDV mode
- **Mercado Pago verificação reforçada**: não confia em querystring — consulta API para validar status real
- **Payer API Gateway**: implementação completa (auth OAuth JWT, validate→execute, query/cancel, webhook). Suspenso posteriormente (parceria encerrada, código mantido)
- **Documentação**: diagramas `32-fluxo-pagamento` e `15-fluxo-fatura` atualizados; regras de PIX e conflito documentadas; Payer documentado como suspenso

### Corrigido
- PIX: `findConflictingActiveGateway` agora permite coexistência com MP/MultiplusCard
- `PaymentService::getActiveGatewayForChannel`: prioriza gateways não-PIX (`ORDER BY provider = 'pix' ASC`)
- Testes: `PaymentGatewayControllerTest` e `PaymentGatewayTest` atualizados para nova regra de conflito
- Duplicação de código: `filterConfig()` extraído para método reutilizável
## [Não versionado] — 2026-07-21

### Adicionado
- **Mercado Pago ativo no Portal**: SDK `mercadopago/dx-php` instalado; `charge()` para PDV retorna erro; `supportedChannels()` → `['portal']`; checkout usa `sandbox_init_point` quando sandbox
- **Pagamento verificado por API**: retorno do checkout não confia em `collection_status=approved` da querystring — chama `PaymentService::processWebhook()` para consultar API MP e validar status real
- **MailerSend provider**: `app/Services/Notification/Email/MailerSendProvider.php` implementando `EmailProvider` com SDK send + attachments
- **Z-API corrigido**: URL `https://api.z-api.io/instances/{instance}/token/{token}/send-text`; telefone sanitizado (digits only, DDI 55); `Authorization: Bearer` removido
- **NotificationLog**: `VaccinationReminderController::send()` registra envios tipo `vaccine_reminder` — consultável em Conf. Sistema → Logs de Notificação
- **StaffSchedule**: campo `is_vet_shift` (booleano) adicionado ao formulário create/edit; `branch_id` obrigatório com detecção de conflito branch-aware
- **VetAvailabilityService**: `getAvailableVets()` consulta `staff_schedules.branch_id` em vez de `users.branch_id`
- **PDV/maquininha removido**: `channel` validation restrito a `portal`; opções `pdv`/`both` removidas dos formulários; JS morto removido
- **Retrocompatibilidade `both`**: `scopeByChannel('portal')` busca `portal` e `both`; `isPortal()` true para `both`; `getActiveGatewayForChannel('portal')` busca ambos
- **Invoice::gateway()**: relationship BelongsTo adicionada para `gateway_id`
- **Portal logout**: redireciona para `route('login')` em vez de `route('portal.login')`
- **Appointment status**: labels em português no edit view
- **Documentação**: auditoria completa (127 discrepâncias encontradas); lote 1 corrigido (index, financeiro, tutor-manual); lote 2 corrigido (08-estoque, 10-agendamento, 13-usuarios, 17-notificacoes, 19-configuracoes, technical-manual/index, changelog)

### Corrigido
- Documentation: NFe/NFCe/NFSe nomenclatura corrigida; Webmania NFSe auth corrigida (Bearer token, não headers X-App); Tecnospeed removido; WhatsApp providers atualizados; Gateway providers atualizados (MP ativo, Stone inativo, canal portal-only)

## [Não versionado] — 2026-06-24

### Adicionado

#### Diferenciais Competitivos (Phase ZG)
- **Estoque Inteligente**:
  - Dashboard com 6 widgets (produtos, abaixo do ponto de reposição, valor em estoque, vencimentos, assinaturas ativas, economia)
  - Cálculo automático de consumo médio diário (últimos 90 dias)
  - Ponto de reposição: `(consumo_médio × lead_time) + estoque_segurança`
  - Sugestão de compra com quantidade recomendada
  - Alerta de vencimentos com filtro por período (15/30/60/90 dias)
  - Comandos agendados: `stock:forecast --recalculate` (03:00) e `stock:forecast --alert-expiry` (06:00)
  - `StockForecastService` com `suggestPurchaseOrder()`, `expiringProducts()`
  - Permissões: `stock.forecast`, `stock.reorder`
  - 3 views: dashboard, sugestão de reposição, vencimentos
  - 10 testes unitários (`StockForecastServiceTest`)

- **Pacotes Petshop**:
  - 3 models: `PetShopPackage`, `PetShopSubscription`, `PetShopConsumption`
  - 3 controllers: CRUD completo de pacotes e assinaturas
  - Pacotes com preço promocional, validade, serviços inclusos
  - Assinaturas com usos, economia calculada, renovação automática (`subscriptions:renew`)
  - Comando `subscriptions:renew` para renovar assinaturas expiradas
  - Permissões: `pet-shop-packages.*`, `pet-shop-subscriptions.*`
  - Testes: `PetShopPackageControllerTest` (8 testes)

- **Petlove (Insurance Provider)**:
  - `PetloveProvider` com `checkEligibility()`, `requestPreAuthorization()`, `submitClaim()`, `checkStatus()`
  - Registrado em `InsuranceProviderFactory` com chave `'petlove'`
  - Campos: `external_policy_id`, `eligibility_last_checked_at` em `convenio_pet`
  - Permissão: `insurance.petlove` na seção Financeiro
  - 11 testes unitários (`PetloveProviderTest`)

- **Sidebar**: links para dashboard de estoque, sugestão de reposição, vencimentos, pacotes, assinaturas
- **RoleController**: labels/grupos/seções para pet-shop-packages, pet-shop-subscriptions, insurance, communication-templates
- **PermissionSeeder**: 11 novas permissões ZG + atribuição a `estoque`
- **Migration dedicada**: `seed_zg_permissions` para deploys existentes
- Total: ~~40 testes ZG passando~~ (40/40)

### Corrigido
- `InsuranceProviderFactoryTest`: mensagem de exceção em português vs inglês
- `Products index view`: null-safe `expiration_date?->format('Y-m-d')`

## [Não versionado] — 2026-06-19

### Adicionado

#### Gestão de Permissões na Criação/Edição de Perfis
- Formulário de criação/edição de perfis agora exibe todas as 284 permissões Spatie agrupadas em cards
- Cada grupo possui **título em português** e checkbox **"Marcar todos"**
- Permissões sincronizadas automaticamente com Spatie Permission ao salvar
- Criação/edição/exclusão de perfil mantém sync entre `App\Models\Role` e `Spatie\Permission\Models\Role`
- Validação com feedback visual (`is-invalid`) para nome, slug e permissões

### Corrigido
- Descrição de perfil exibia tags HTML na listagem — agora usa `strip_tags()`

### Alterado
- `Role::permissions()` renomeado para `spatiePermissions()` e aponta para `\Spatie\Permission\Models\Permission`

#### Mapa de Execução de Procedimentos Veterinários
- 3 novas tabelas: `execution_maps`, `execution_tasks`, `execution_logs`
- 3 models: `ExecutionMap`, `ExecutionTask`, `ExecutionLog`
- `ExecutionBoard` — Livewire componente na aba "Execução" da internação, com geração de tarefas a partir de prescrições, execução inline e destaque para atrasadas
- `ExecutionMapIndex` — Livewire listagem com filtros por status, busca, ordenação priorizando internações ativas
- Parse de frequência textual (8/8h, BID, SID, etc.) para horários de administração
- Data migration que popula mapas para internações com prescrições existentes
- **Novo perfil Técnico** (`tecnico`) com permissões `execution-maps.view`, `execution-maps.execute`, `hospitalizations.view`, `tutors.view`, `pets.view`, `staff-notes.*`
- 3 gates: `execution-maps`, `execution-maps.execute`, `execution-maps.manage`
- Menu lateral "Mapa de Execução" na seção Clínico (gate `execution-maps`)
- Atualizações de documentação nos manuais do usuário, técnico e changelog

## [Não versionado] — 2026-06-08

### Adicionado

#### NF-e (Nota Fiscal Eletrônica de Produtos)
- Suporte completo a NF-e com 3 provedores (FocusNFe, NFE.io, Webmania)
- `NfeConfig` — configuração de provedor de NF-e (sistêmico, sem branch_id)
- `NfeInvoice` — modelo para notas fiscais de produto emitidas
- `NfeService` + `NfeResult` — orquestrador e DTO no padrão dos providers de NFSe
- 3 implementações de `NfeProvider`: FocusNFe, NFE.io, Webmania
- Controller de NF-e com listagem, detalhes, download XML/PDF/DANFE, emissão e cancelamento
- Campos fiscais em produtos: NCM, CFOP, CST, CSOSN, alíquotas ICMS/IPI/PIS/COFINS
- Campos fiscais em serviços: código de serviço LC 116, CNAE, alíquota ISS
- Campos fiscais em filiais: IE, IE ST, CRT
- `item_type` em `InvoiceItem`: `service`, `product`, `avulso` com validação no controller
- Roteamento inteligente ao pagar: itens de serviço → NFSe, itens de produto → NF-e + dedução de estoque
- Auto-edição de NF-e via listener `EmitirNfeOnPaid`
- Dedução automática de estoque via listener `DeductStockOnPaid`
- Comando `nfe:emit-pending` para reprocessar notas pendentes
- `GenerateInvoiceFromAppointment` agora cria itens de produto para vacinas vinculadas
- Permissões: `nfe.view`, `nfe.emit`, `nfe.cancel`, `nfe-config.edit`
- 4 views de NF-e (index, show, config, export)
- Integração NF-e nas views de fatura (index e show)

#### Vet Shift Scheduling
- Coluna `is_vet_shift` em `staff_schedules` (booleano, default false)
- `VetAvailabilityService` — serviço de disponibilidade em tempo real para o Portal do Tutor
- `StaffScheduleObserver` — cancela automaticamente consultas quando a escala do veterinário muda
- `VetAvailabilityController` no Portal (API): `availableVets`, `vetSlots`, `vetDates`
- Tela "Plantões de Veterinários" na sidebar (filtro apenas turnos com `is_vet_shift = true`)
- Demo seed: 30 dias de turnos de vet para 3 veterinários em 3 filiais

### Corrigido
- `StaffSchedule.php` — adicionado `is_vet_shift` ao `$casts` como booleano
- `VetAvailabilityService.php` — `Carbon::parse()` com Carbon instances (double time spec)
- `StaffScheduleFactory.php` — `dateTimeThisWeek` substituído por `dateTimeBetween`

## [Não versionado] — 2026-05-28

### Adicionado
- Cancelamento de faturas (botão na listagem e no detalhe, status `cancelled`)
- Mapeamento Tipo de Atendimento → Serviço (`service_type_maps`)
- Método `cancel()` no `InvoiceController`

### Corrigido
- `@push('scripts')` sem tag `<script>` em 29 views causando `is not defined`
- Save do `MedicalRecordForm` — `vet_id` alterado para `user_id`
- Dashboard: script Chart.js carregado como stylesheet; `@stack('scripts')` dentro de tag `<script>`; gráfico consultando `Appointment` em vez de `MedicalRecord`
- Preview de foto no PetForm: `onerror="this.remove()"` para evitar 404
- Listagem de pets: dimensão fixa via `style` em vez de classes Tailwind
- DataTables: `columns` explícito para evitar erro TN18 com `colspan`
- NFSe: `InvoicePaid::dispatch()` adicionado no `pay()`; `use App\Models\NfseConfig` adicionado ao controller
- Rota `invoices.pay` registrada em `web.php`

## Versão 1.0.0 — 2026-05

### Adicionado

#### Infraestrutura (Fases A–G)
- Schema completo com migrations para todos os módulos
- 11 papéis (roles) com 160+ permissões Spatie
- Middleware `SetBranchContext` + escopo global `BranchScope`
- Módulos RH: Departamentos, Cargos, Funcionários, Escalas de Plantão
- Papel `super-financial` com acesso financeiro global
- Gates e controllers auditados com Spatie permissions

#### Testes (Fases H–M)
- ~335 testes unitários de modelos (90 arquivos)
- ~313 testes de feature de controllers (53 controllers)
- 15 testes de comandos Artisan
- 34 testes de serviços (Pix, Email, BranchContext)
- 10 testes de traits (Auditable, BranchScoped, HasPhoto)
- 12 testes de integração (fluxos completos)
- Schema–model mismatches corrigidos (40+ colunas em 10 tabelas via 8 migrations)

#### Conformidade Regulatória (Fase N)
- ANVISA: substâncias controladas, receituário especial, relatórios mensais/anuais
- LGPD: consentimento, exportação, anonimização, política de retenção
- CFMV: prontuário digital, prescrição com verificação QR, telemedicina, CVI

#### Features Clínicas (Fases P–Q)
- Eutanásia/cremação (`pet_death_records`)
- Avaliação pré-anestésica (ASA score, checklist)
- Dietas prescritas (renais, hepáticas, etc.)
- Claims de convênio (envio automático via API Porto Seguro)
- CVI (Certificado Veterinário Internacional)
- Triagem ER (painel colorido Manchester, status flow)
- Lote/validade em produtos com alerta de vencimento
- Fluxo de aprovação de orçamento (Treatment Plan)
- Microchip / RG Animal
- Auto-faturamento pós-consulta
- Comissões de veterinários
- Prescrição eletrônica validável (QR + hash SHA-256)
- Conciliação bancária (importação OFX/QIF/CSV)

#### Workflow Diário (Fase S)
- Calendário visual FullCalendar 6 com drag-and-drop
- Dashboard com KPIs (receita, agendamentos, triagem, estoque)
- Chat interno em tempo real
- Certificado de vacina PDF (layout CFMV)
- Integração WhatsApp/SMS/E-mail com provedores(Z-API, Twilio, Mailgun, etc.)
- Modo mobile `/m` com navegação inferior
- Pedidos de compra (solicitação → aprovação → recebimento)

#### Cobertura 100% (Fase T)
- Timeline do paciente (eventos consolidados)
- Dedução automática de estoque
- Calculadora de dosagem
- Lembrete automático de consultas
- Portal do tutor completo (prontuários, exames, prescrições)
- Previsão de vacinas a vencer
- Scanner de código de barras/QR
- Tabela de preços por espécie/porte
- Transferência de estoque entre filiais
- Preferências de notificação do tutor
- Protocolos de emergência
- Dashboard corporativo multi-unidade

#### Manutenção & Governança (Fase U)
- Auto-update via GitHub (painel admin)
- Rebranding (logo, cores, nome da clínica)
- Documentação do sistema (/docs) com 25 manuais + manual técnico

#### Modal CRUD (Fase V)
- 29 Livewire form components em modais Bootstrap
- 27 index views convertidas para modal
- Delete com SweetAlert2 global

#### NFSe — Nota Fiscal Eletrônica (Fase W)
- 5 provedores: Webmania®, FocusNFe, Spedy, NFE.io
- Adapter Pattern com interface única
- Emissão manual e automática ao faturar
- Cancelamento (prazo 24h), exportação XML, PDF
- Dados fiscais por filial
- Permissões: `nfse.view`, `nfse.emit`, `nfse.cancel`, `nfse-config.edit`

### Corrigido
- `User.php:hasRole()` — tratamento de parâmetro Spatie Collection
- `StaffNote.php` — cast `branch_id` como `datetime` (corrigido)
- `Category.php` — FKs apontando para `branch_id` em vez de `id`
- `MedicalRecord.php` — `vet_id` (coluna é `user_id`)
- `StockMovement.php` — fillable com colunas inexistentes
- `ConvenioPet.php` — fillable com colunas inexistentes
- `CommunicationQueue.php` — nome da tabela incorreto
- `HospitalizationFluidTherapy.php` — nome da tabela incorreto
- 6 controllers sem passar variáveis necessárias para as views
- 9 rotas incorretas (ordem, validação, parâmetros faltantes)
