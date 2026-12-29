<?php

namespace App\Services;

use App\Console\Commands\RunInternalSchedulerDaemonCommand;
use App\Models\Branch;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineStoreCtaService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SetupWizardService
{
    public const CACHE_BADGE_KEY = 'setup_wizard.menu_badge.v1';

    public const MODE_SERVER = 'server';
    public const MODE_TERMINAL = 'terminal';

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_BADGE_KEY);
    }

    public function getEnvironmentMode(): ?string
    {
        try {
            $mode = Setting::get('setup_wizard.environment_mode');

            return in_array($mode, [self::MODE_SERVER, self::MODE_TERMINAL], true) ? $mode : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Avalia o estado real de cada etapa do assistente e retorna o resumo completo de progresso.
     */
    public function getProgress(): array
    {
        $mode = $this->getEnvironmentMode();
        $steps = $mode === self::MODE_TERMINAL
            ? $this->evaluateTerminalSteps()
            : $this->evaluateServerSteps($mode);

        $total = count($steps);
        $completed = count(array_filter($steps, fn (array $s) => $s['completed']));
        $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
        $isComplete = $mode !== null && $completed === $total;

        $pendingSteps = array_values(array_filter($steps, fn (array $s) => !$s['completed']));

        return [
            'mode' => $mode,
            'steps' => $steps,
            'pending_steps' => $pendingSteps,
            'completed_count' => $completed,
            'total_count' => $total,
            'pending_count' => count($pendingSteps),
            'percent' => $percent,
            'is_complete' => $isComplete,
            'badge_class' => $isComplete ? 'badge-success' : 'badge-warning',
            'status_color' => $isComplete ? 'success' : 'warning',
            'status_label' => $isComplete ? 'Tudo configurado' : (count($pendingSteps) . ' pendência(s)'),
        ];
    }

    /**
     * Badge leve cacheado para exibição no sidebar (menu Configurações -> Assistente Inicial).
     */
    public function getMenuBadge(): array
    {
        try {
            return Cache::remember(self::CACHE_BADGE_KEY, 60, function () {
                $p = $this->getProgress();

                return [
                    'percent' => $p['percent'],
                    'completed_count' => $p['completed_count'],
                    'total_count' => $p['total_count'],
                    'pending_count' => $p['pending_count'],
                    'is_complete' => $p['is_complete'],
                    'badge_class' => $p['badge_class'],
                ];
            });
        } catch (\Throwable) {
            return [
                'percent' => 0,
                'completed_count' => 0,
                'total_count' => 7,
                'pending_count' => 7,
                'is_complete' => false,
                'badge_class' => 'badge-warning',
            ];
        }
    }

    /**
     * Verifica o status do Agendador Interno Nativo do Amigo Bicho (substitui o Agendador de Tarefas do Windows).
     *
     * @return array{installed:bool, running:bool, task_name:?string, details:string, last_tick_at:?string, legacy_tasks:array<int,string>}
     */
    public function checkWindowsSchedulerStatus(): array
    {
        $manualVerified = Setting::get('setup_wizard.scheduler_verified', '0') === '1';
        $internalEnabled = Setting::get('internal_scheduler.enabled', '1') === '1';

        $pidFile = RunInternalSchedulerDaemonCommand::pidFilePath();
        $heartbeatFile = RunInternalSchedulerDaemonCommand::heartbeatFilePath();

        $pidAlive = false;
        if (is_file($pidFile)) {
            $pid = (int) trim((string) @file_get_contents($pidFile));
            if ($pid > 0) {
                $pidAlive = RunInternalSchedulerDaemonCommand::isPidAlive($pid);
            }
        }

        $lastTickAt = null;
        $heartbeatFresh = false;
        if (is_file($heartbeatFile)) {
            $decoded = json_decode((string) @file_get_contents($heartbeatFile), true);
            if (is_array($decoded) && !empty($decoded['last_tick_at'])) {
                try {
                    $tick = Carbon::parse((string) $decoded['last_tick_at'])->setTimezone('America/Sao_Paulo');
                    $lastTickAt = $tick->format('d/m/Y H:i:s');
                    $heartbeatFresh = $tick->diffInSeconds(now('America/Sao_Paulo')) <= 180;
                } catch (\Throwable) {
                    $lastTickAt = null;
                }
            }
        }

        $legacyTasks = [];
        if (PHP_OS_FAMILY === 'Windows') {
            foreach (['AmigoBichoScheduler', 'AmigoBichoVacinas'] as $legacyName) {
                $output = [];
                $exitCode = 1;
                @exec('schtasks /Query /TN "' . $legacyName . '" 2>NUL', $output, $exitCode);
                if ($exitCode === 0) {
                    $legacyTasks[] = $legacyName;
                }
            }
        }

        $running = $pidAlive || $heartbeatFresh;

        if ($running) {
            $suffix = $lastTickAt ? " Último ciclo em {$lastTickAt}." : '';

            return [
                'installed' => true,
                'running' => true,
                'task_name' => 'Agendador Interno Amigo Bicho',
                'details' => 'Agendador Interno Amigo Bicho em execução silenciosa (zero janela preta).' . $suffix,
                'last_tick_at' => $lastTickAt,
                'legacy_tasks' => $legacyTasks,
            ];
        }

        if ($manualVerified && $internalEnabled) {
            return [
                'installed' => true,
                'running' => false,
                'task_name' => 'Agendador Interno Amigo Bicho',
                'details' => 'Automação Interna configurada e pronta. Ela é iniciada automaticamente sempre que o servidor Amigo Bicho estiver aberto (sem depender do Agendador do Windows).',
                'last_tick_at' => $lastTickAt,
                'legacy_tasks' => $legacyTasks,
            ];
        }

        return [
            'installed' => false,
            'running' => false,
            'task_name' => null,
            'details' => 'Agendador Interno aguardando confirmação do horário diário de lembretes.',
            'last_tick_at' => $lastTickAt,
            'legacy_tasks' => $legacyTasks,
        ];
    }

    /**
     * Ativa o Agendador Interno Nativo do Amigo Bicho, remove tarefas antigas do Windows (que piscavam tela preta)
     * e garante o daemon silencioso em segundo plano.
     *
     * @return array{ok:bool, message:string, output:string}
     */
    public function installWindowsScheduler(string $dailyTime = '09:00'): array
    {
        $dailyTime = preg_match('/^\d{2}:\d{2}$/', $dailyTime) ? $dailyTime : '09:00';
        Setting::set('vaccine_reminders.daily_run_time', $dailyTime);
        Setting::set('internal_scheduler.enabled', '1');
        Setting::set('setup_wizard.scheduler_verified', '1');
        $this->forgetCache();

        $logs = [];
        $logs[] = "[Agendador Interno] Horário diário de lembretes configurado para {$dailyTime}.";

        if (PHP_OS_FAMILY !== 'Windows') {
            return [
                'ok' => true,
                'message' => "Automação Interna ativada! Horário diário definido para {$dailyTime}.",
                'output' => implode("\n", $logs),
            ];
        }

        // 1) Remove tarefas antigas do Agendador de Tarefas do Windows (elimina definitivamente o prompt preto a cada minuto)
        foreach (['AmigoBichoScheduler', 'AmigoBichoVacinas'] as $legacyName) {
            $qOut = [];
            $qCode = 1;
            @exec('schtasks /Query /TN "' . $legacyName . '" 2>NUL', $qOut, $qCode);
            if ($qCode === 0) {
                $dOut = [];
                $dCode = 1;
                @exec('schtasks /Delete /F /TN "' . $legacyName . '" 2>&1', $dOut, $dCode);
                $logs[] = $dCode === 0
                    ? "[Limpeza Windows] Tarefa antiga \"{$legacyName}\" removida com sucesso."
                    : "[Limpeza Windows] Aviso ao remover \"{$legacyName}\": " . trim(implode(' ', $dOut));
            }
        }

        // 2) Garante que o Agendador Interno silencioso (php-win.exe) esteja rodando agora
        $status = $this->checkWindowsSchedulerStatus();
        if (!$status['running'] && !app()->runningUnitTests()) {
            $phpWin = $this->resolvePhpWinBinary();
            $artisan = base_path('artisan');
            if ($phpWin !== null && is_file($artisan)) {
                $cmd = sprintf('start "" /B "%s" -d memory_limit=256M "%s" scheduler:daemon', $phpWin, $artisan);
                @pclose(@popen($cmd, 'r'));
                $logs[] = '[Agendador Interno] Processo silencioso iniciado em segundo plano (php-win.exe — sem janela preta).';
            }
        } else {
            $logs[] = '[Agendador Interno] Processo silencioso já ativo em segundo plano.';
        }

        return [
            'ok' => true,
            'message' => "Automação Interna do Amigo Bicho ativada (sem tela preta)! Rotina diária configurada para {$dailyTime}.",
            'output' => implode("\n", $logs),
        ];
    }

    private function resolvePhpWinBinary(): ?string
    {
        $candidates = [
            base_path('runtime' . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'php-win.exe'),
            base_path('installer' . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'php' . DIRECTORY_SEPARATOR . 'php-win.exe'),
            dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'php-win.exe',
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function evaluateServerSteps(?string $mode): array
    {
        $clinicName = trim((string) branding('clinic_name', ''));
        $mainBranch = Branch::where('is_active', true)->orderByDesc('is_main')->first();
        $envDone = $mode === self::MODE_SERVER
            && $clinicName !== ''
            && $mainBranch !== null
            && trim((string) ($mainBranch->cnpj ?? '')) !== '';

        $hasSuperAdmin = User::where('is_active', true)
            ->where(function ($q) {
                $q->whereHas('role', fn ($r) => $r->where('slug', 'super-admin'))
                    ->orWhere('email', 'super@vet.com');
            })->exists();
        $hasVetWithCrmv = User::where('is_active', true)
            ->where('is_veterinarian', true)
            ->whereNotNull('crmv')
            ->whereRaw('LENGTH(TRIM(crmv)) >= 3')
            ->exists();
        $teamDone = $hasSuperAdmin && $hasVetWithCrmv;

        $schedulerStatus = $this->checkWindowsSchedulerStatus();
        $schedulerDone = $schedulerStatus['installed'];

        $waProvider = trim((string) notification_config('whatsapp_provider', '')) ?: 'myzap';
        $waDone = match ($waProvider) {
            'myzap' => app(\App\Services\Notification\WhatsApp\MyZapClient::class)->vinculado(),
            'cloudapi' => trim((string) notification_config('whatsapp_cloudapi_access_token', '')) !== ''
                && trim((string) notification_config('whatsapp_cloudapi_phone_number_id', '')) !== '',
            'zapi' => trim((string) notification_config('whatsapp_zapi_instance', '')) !== ''
                && trim((string) notification_config('whatsapp_zapi_token', '')) !== '',
            'weni' => trim((string) notification_config('whatsapp_weni_token', '')) !== '',
            'twilio' => trim((string) notification_config('whatsapp_twilio_sid', '')) !== ''
                && trim((string) notification_config('whatsapp_twilio_token', '')) !== '',
            default => false,
        };

        $pixGateway = Schema::hasTable('payment_gateways')
            ? PaymentGateway::withoutBranch()->active()->where('provider', 'pix_psp')->first()
            : null;
        $pixCfg = is_array($pixGateway?->config) ? $pixGateway->config : [];
        $pixDone = $pixGateway !== null
            && trim((string) ($pixCfg['api_base_url'] ?? '')) !== ''
            && trim((string) ($pixGateway->secret_key ?? '')) !== ''
            && trim((string) ($pixGateway->webhook_secret ?? '')) !== '';

        $onlineCfg = app(OnlineOrderConfigService::class)->all();
        $onlineCfgReviewed = Setting::get('setup_wizard.online_orders_reviewed', '0') === '1';
        $onlineCfgDone = $onlineCfgReviewed && ($onlineCfg['pickup_enabled'] || $onlineCfg['delivery_enabled']);

        $onlineProductsCount = Schema::hasColumn('products', 'available_online')
            ? Product::where('is_active', true)->where('available_online', true)->count()
            : 0;
        $onlineServicesCount = Schema::hasColumn('services', 'available_online')
            ? Service::where('is_active', true)->where('available_online', true)->count()
            : 0;
        $catalogDone = ($onlineProductsCount + $onlineServicesCount) > 0;

        return [
            [
                'key' => 'environment',
                'number' => 1,
                'title' => 'Ambiente & Dados da Clínica',
                'short' => 'Ambiente & Clínica',
                'icon' => 'fas fa-hospital',
                'completed' => $envDone,
                'summary' => $envDone
                    ? "Servidor Principal — {$clinicName} (CNPJ: {$mainBranch->cnpj})"
                    : ($mode === null ? 'Escolha se este computador é Servidor ou Terminal e confirme o CNPJ da clínica.' : 'Preencha o nome da clínica e o CNPJ da unidade principal.'),
            ],
            [
                'key' => 'team',
                'number' => 2,
                'title' => 'Usuários & Veterinários (CRMV)',
                'short' => 'Equipe & CRMV',
                'icon' => 'fas fa-user-md',
                'completed' => $teamDone,
                'summary' => $teamDone
                    ? 'Super Administrador e veterinário(s) com CRMV devidamente cadastrados.'
                    : 'Verifique se há ao menos um veterinário ativo com número de CRMV preenchido.',
            ],
            [
                'key' => 'windows_scheduler',
                'number' => 3,
                'title' => 'Automação Interna (Vacinas e Pedidos)',
                'short' => 'Automação Interna',
                'icon' => 'fas fa-clock',
                'completed' => $schedulerDone,
                'summary' => $schedulerStatus['details'],
            ],
            [
                'key' => 'whatsapp_meta',
                'number' => 4,
                'title' => 'WhatsApp API',
                'short' => 'WhatsApp API',
                'icon' => 'fab fa-whatsapp',
                'completed' => $waDone,
                'summary' => $waDone
                    ? 'Provedor WhatsApp configurado (' . strtoupper($waProvider) . ').'
                    : ($waProvider === 'myzap'
                        ? 'Conecte o WhatsApp local (MyZap 2.0) pelo botão Status da Conexão ou escolha outra API.'
                        : 'Configure as credenciais do provedor WhatsApp selecionado (' . strtoupper($waProvider) . ').'),
            ],
            [
                'key' => 'pix_gateway',
                'number' => 5,
                'title' => 'Gateway PIX Dinâmico (PSP Externo)',
                'short' => 'PIX Dinâmico',
                'icon' => 'fas fa-qrcode',
                'completed' => $pixDone,
                'summary' => $pixDone
                    ? "Gateway ativo: {$pixGateway->name} (API + Webhook HMAC configurados)."
                    : 'Cadastre o PSP externo de PIX Dinâmico com URL da API, Token e Segredo do Webhook.',
            ],
            [
                'key' => 'online_orders_config',
                'number' => 6,
                'title' => 'Pedidos Online (Entrega, Taxa Fixa e Unidades)',
                'short' => 'Entrega & Taxa',
                'icon' => 'fas fa-truck',
                'completed' => $onlineCfgDone,
                'summary' => $onlineCfgDone
                    ? 'Retirada: ' . ($onlineCfg['pickup_enabled'] ? 'Sim' : 'Não') . ' • Entrega: ' . ($onlineCfg['delivery_enabled'] ? 'Sim (Taxa R$ ' . number_format((float) $onlineCfg['delivery_fee'], 2, ',', '.') . ')' : 'Não')
                    : 'Confirme as opções de Retirada, Entrega, Taxa Fixa e Unidades habilitadas.',
            ],
            [
                'key' => 'online_catalog',
                'number' => 7,
                'title' => 'Catálogo WhatsApp (Produtos e Serviços)',
                'short' => 'Catálogo Online',
                'icon' => 'fas fa-shopping-bag',
                'completed' => $catalogDone,
                'summary' => $catalogDone
                    ? "{$onlineProductsCount} produto(s) e {$onlineServicesCount} serviço(s) disponíveis para pedidos pelo WhatsApp."
                    : 'Marque "Disponibilizar para pedidos/agendamento pelo WhatsApp" nos produtos e serviços desejados.',
            ],
        ];
    }

    private function evaluateTerminalSteps(): array
    {
        $serverUrl = trim((string) Setting::get('setup_wizard.terminal_server_url', ''));
        $checklist = json_decode((string) Setting::get('setup_wizard.terminal_checklist', '{}'), true);
        $checklist = is_array($checklist) ? $checklist : [];

        $connDone = $serverUrl !== '' && !empty($checklist['connection_tested']);
        $valDone = !empty($checklist['shortcut_created']) && !empty($checklist['login_verified']);

        return [
            [
                'key' => 'environment',
                'number' => 1,
                'title' => 'Ambiente Definido: Terminal de Rede',
                'short' => 'Terminal de Rede',
                'icon' => 'fas fa-desktop',
                'completed' => true,
                'summary' => 'Este computador foi identificado como Terminal de Rede (conecta-se ao Servidor Principal).',
            ],
            [
                'key' => 'terminal_connection',
                'number' => 2,
                'title' => 'Conexão ao Servidor na Rede Local',
                'short' => 'Conexão Servidor',
                'icon' => 'fas fa-network-wired',
                'completed' => $connDone,
                'summary' => $connDone
                    ? "Conectado ao servidor em {$serverUrl}."
                    : 'Informe o endereço IP/URL do servidor na rede (ex.: http://192.168.0.150:8080) e teste o acesso.',
            ],
            [
                'key' => 'terminal_validation',
                'number' => 3,
                'title' => 'Atalho no Desktop & Validação do Terminal',
                'short' => 'Validação Final',
                'icon' => 'fas fa-check-double',
                'completed' => $valDone,
                'summary' => $valDone
                    ? 'Atalho de terminal criado na Área de Trabalho e acesso validado.'
                    : 'Crie o atalho com "Criar Atalho no Desktop do Terminal.bat" e confirme o login da equipe.',
            ],
        ];
    }
}
