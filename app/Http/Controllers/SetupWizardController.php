<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineStoreCtaService;
use App\Services\SetupWizardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class SetupWizardController extends Controller
{
    public function __construct(
        private readonly SetupWizardService $wizard,
    ) {
        $this->middleware('can:admin');
    }

    public function index(Request $request)
    {
        $progress = $this->wizard->getProgress();
        $stepKeys = array_column($progress['steps'], 'key');

        $requestedStep = (string) $request->query('step', '');
        if ($requestedStep !== '' && in_array($requestedStep, $stepKeys, true)) {
            $activeStep = $requestedStep;
        } elseif (!empty($progress['pending_steps'])) {
            $activeStep = $progress['pending_steps'][0]['key'];
        } else {
            $activeStep = $stepKeys[0] ?? 'environment';
        }

        $branches = Branch::where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get();
        $mainBranch = $branches->first();
        $vets = User::where('is_active', true)->where('is_veterinarian', true)->orderBy('name')->get();
        $pixGateway = PaymentGateway::withoutBranch()->where('provider', 'pix_psp')->orderByDesc('is_active')->first();
        $onlineConfig = app(OnlineOrderConfigService::class)->all();
        $ctaService = app(OnlineStoreCtaService::class);

        $products = Product::where('is_active', true)->orderByDesc('available_online')->orderBy('name')->limit(300)->get(['id', 'name', 'sale_price', 'stock', 'available_online']);
        $services = Service::where('is_active', true)->orderByDesc('available_online')->orderBy('name')->get(['id', 'name', 'price', 'duration', 'available_online']);

        $terminalChecklist = json_decode((string) Setting::get('setup_wizard.terminal_checklist', '{}'), true);

        return view('setup-wizard.index', [
            'progress' => $progress,
            'activeStep' => $activeStep,
            'branches' => $branches,
            'mainBranch' => $mainBranch,
            'vets' => $vets,
            'schedulerStatus' => $this->wizard->checkWindowsSchedulerStatus(),
            'vaccineDailyTime' => (string) Setting::get('vaccine_reminders.daily_run_time', '09:00'),
            'vaccineAutoSend' => Setting::get('vaccine_reminders.auto_send_enabled', '0') === '1',
            'waConfig' => [
                'provider' => trim((string) notification_config('whatsapp_provider', '')) ?: 'myzap',
                'access_token' => (string) notification_config('whatsapp_cloudapi_access_token', ''),
                'phone_number_id' => (string) notification_config('whatsapp_cloudapi_phone_number_id', ''),
                'waba_id' => (string) notification_config('whatsapp_cloudapi_waba_id', ''),
                'use_templates' => (string) notification_config('whatsapp_cloudapi_use_templates', '0'),
                'template_language' => (string) notification_config('whatsapp_cloudapi_template_language', 'pt_BR'),
            ],
            'ctaConfig' => [
                'enabled' => $ctaService->isEnabled(),
                'button_text' => $ctaService->buttonText(),
                'footer_text' => $ctaService->footerText(),
            ],
            'pixGateway' => $pixGateway,
            'onlineConfig' => $onlineConfig,
            'products' => $products,
            'services' => $services,
            'terminalServerUrl' => (string) Setting::get('setup_wizard.terminal_server_url', ''),
            'terminalChecklist' => is_array($terminalChecklist) ? $terminalChecklist : [],
        ]);
    }

    public function saveEnvironment(Request $request)
    {
        $validated = $request->validate([
            'environment_mode' => 'required|in:server,terminal',
            'clinic_name' => 'nullable|string|max:150',
            'branch_name' => 'nullable|string|max:150',
            'branch_cnpj' => 'nullable|string|max:30',
            'branch_phone' => 'nullable|string|max:30',
        ]);

        Setting::set('setup_wizard.environment_mode', $validated['environment_mode']);

        if ($validated['environment_mode'] === SetupWizardService::MODE_SERVER) {
            if (!empty($validated['clinic_name'])) {
                Setting::set('branding.clinic_name', trim($validated['clinic_name']));
            }

            $mainBranch = Branch::where('is_active', true)->orderByDesc('is_main')->first();
            if ($mainBranch) {
                $updates = [];
                if (!empty($validated['branch_name'])) {
                    $updates['name'] = trim($validated['branch_name']);
                }
                if (array_key_exists('branch_cnpj', $validated) && trim((string) $validated['branch_cnpj']) !== '') {
                    $updates['cnpj'] = trim((string) $validated['branch_cnpj']);
                }
                if (array_key_exists('branch_phone', $validated) && trim((string) $validated['branch_phone']) !== '') {
                    $updates['phone'] = trim((string) $validated['branch_phone']);
                }
                if (!empty($updates)) {
                    $mainBranch->update($updates);
                }
            }
        }

        $this->wizard->forgetCache();

        $nextStep = $validated['environment_mode'] === SetupWizardService::MODE_TERMINAL
            ? 'terminal_connection'
            : 'team';

        return redirect()
            ->route('setup-wizard.index', ['step' => $nextStep])
            ->with('success', 'Tipo de ambiente e dados iniciais salvos com sucesso!');
    }

    public function installScheduler(Request $request)
    {
        $validated = $request->validate([
            'daily_run_time' => 'required|date_format:H:i',
            'auto_send_enabled' => 'nullable|boolean',
            'action_mode' => 'nullable|in:install,verify_only',
        ]);

        Setting::set('vaccine_reminders.daily_run_time', $validated['daily_run_time']);
        Setting::set('vaccine_reminders.auto_send_enabled', $request->boolean('auto_send_enabled') ? '1' : '0');

        if (($validated['action_mode'] ?? 'install') === 'verify_only') {
            $status = $this->wizard->checkWindowsSchedulerStatus();
            if ($status['installed']) {
                Setting::set('setup_wizard.scheduler_verified', '1');
                $this->wizard->forgetCache();

                return redirect()
                    ->route('setup-wizard.index', ['step' => 'whatsapp_meta'])
                    ->with('success', 'Agendador do Windows verificado e ativo! Avançando para WhatsApp Meta.');
            }

            return redirect()
                ->route('setup-wizard.index', ['step' => 'windows_scheduler'])
                ->with('warning', $status['details']);
        }

        $result = $this->wizard->installWindowsScheduler($validated['daily_run_time']);

        return redirect()
            ->route('setup-wizard.index', ['step' => $result['ok'] ? 'whatsapp_meta' : 'windows_scheduler'])
            ->with($result['ok'] ? 'success' : 'error', $result['message'])
            ->with('scheduler_log', $result['output']);
    }

    public function saveWhatsApp(Request $request)
    {
        $validated = $request->validate([
            'whatsapp_provider' => 'required|in:myzap,cloudapi,zapi,weni,twilio',
            'whatsapp_cloudapi_access_token' => 'nullable|string|max:1000',
            'whatsapp_cloudapi_phone_number_id' => 'nullable|string|max:100',
            'whatsapp_cloudapi_waba_id' => 'nullable|string|max:100',
            'whatsapp_cloudapi_use_templates' => 'nullable|in:0,1',
            'whatsapp_cloudapi_template_language' => 'nullable|string|max:20',
            'append_store_cta_default' => 'nullable|boolean',
            'store_cta_button_text' => 'nullable|string|max:25',
            'store_cta_footer_text' => 'nullable|string|max:60',
        ]);

        Setting::set('notification_whatsapp_provider', $validated['whatsapp_provider']);

        if ($validated['whatsapp_provider'] === 'cloudapi') {
            if (filled($validated['whatsapp_cloudapi_access_token'] ?? null)) {
                Setting::setEncrypted('notification_whatsapp_cloudapi_access_token', trim($validated['whatsapp_cloudapi_access_token']));
            }
            if (array_key_exists('whatsapp_cloudapi_phone_number_id', $validated)) {
                Setting::set('notification_whatsapp_cloudapi_phone_number_id', trim((string) $validated['whatsapp_cloudapi_phone_number_id']));
            }
            if (array_key_exists('whatsapp_cloudapi_waba_id', $validated)) {
                Setting::set('notification_whatsapp_cloudapi_waba_id', trim((string) $validated['whatsapp_cloudapi_waba_id']));
            }
            Setting::set('notification_whatsapp_cloudapi_use_templates', ($validated['whatsapp_cloudapi_use_templates'] ?? '0') === '1' ? '1' : '0');
            Setting::set('notification_whatsapp_cloudapi_template_language', trim((string) ($validated['whatsapp_cloudapi_template_language'] ?? 'pt_BR')) ?: 'pt_BR');
        }

        app(OnlineStoreCtaService::class)->saveSettings(
            $request->boolean('append_store_cta_default'),
            $validated['store_cta_button_text'] ?? null,
            $validated['store_cta_footer_text'] ?? null
        );

        $this->wizard->forgetCache();

        return redirect()
            ->route('setup-wizard.index', ['step' => 'pix_gateway'])
            ->with('success', 'Configurações de WhatsApp e botão padrão da Loja Online salvas!');
    }

    public function savePixGateway(Request $request)
    {
        $validated = $request->validate([
            'gateway_name' => 'required|string|max:120',
            'psp_name' => 'nullable|string|max:100',
            'api_base_url' => 'required|url|max:255',
            'secret_key' => 'nullable|string|max:500',
            'webhook_secret' => 'nullable|string|max:255',
            'pix_key' => 'nullable|string|max:120',
            'charge_endpoint' => 'nullable|string|max:120',
            'query_endpoint' => 'nullable|string|max:120',
            'refund_endpoint' => 'nullable|string|max:120',
            'is_sandbox' => 'nullable|boolean',
        ]);

        $mainBranchId = Branch::where('is_active', true)->orderByDesc('is_main')->value('id');
        $gateway = PaymentGateway::withoutBranch()->where('provider', 'pix_psp')->first();

        $existingConfig = is_array($gateway?->config) ? $gateway->config : [];
        $config = array_merge($existingConfig, [
            'psp_name' => trim((string) ($validated['psp_name'] ?? $validated['gateway_name'])),
            'api_base_url' => rtrim($validated['api_base_url'], '/'),
            'pix_key' => trim((string) ($validated['pix_key'] ?? '')),
            'charge_endpoint' => trim((string) ($validated['charge_endpoint'] ?? '/pix/charges')) ?: '/pix/charges',
            'query_endpoint' => trim((string) ($validated['query_endpoint'] ?? '/pix/charges/{id}')) ?: '/pix/charges/{id}',
            'refund_endpoint' => trim((string) ($validated['refund_endpoint'] ?? '/pix/charges/{id}/refund')) ?: '/pix/charges/{id}/refund',
            'auth_type' => $existingConfig['auth_type'] ?? 'bearer',
            'signature_header' => $existingConfig['signature_header'] ?? 'X-Webhook-Signature',
        ]);

        if ($gateway) {
            $updates = [
                'name' => $validated['gateway_name'],
                'channel' => 'portal',
                'is_active' => true,
                'is_sandbox' => $request->boolean('is_sandbox'),
                'config' => $config,
            ];
            if (filled($validated['secret_key'] ?? null)) {
                $updates['secret_key'] = trim($validated['secret_key']);
            }
            if (filled($validated['webhook_secret'] ?? null)) {
                $updates['webhook_secret'] = trim($validated['webhook_secret']);
            }
            $gateway->update($updates);
        } else {
            if (blank($validated['secret_key'] ?? null) || blank($validated['webhook_secret'] ?? null)) {
                return back()->withInput()->withErrors([
                    'secret_key' => 'Informe o Token/API Key do PSP e o Segredo HMAC do Webhook para cadastrar o gateway.',
                ]);
            }
            PaymentGateway::create([
                'branch_id' => $mainBranchId,
                'name' => $validated['gateway_name'],
                'provider' => 'pix_psp',
                'channel' => 'portal',
                'is_active' => true,
                'is_sandbox' => $request->boolean('is_sandbox'),
                'secret_key' => trim($validated['secret_key']),
                'webhook_secret' => trim($validated['webhook_secret']),
                'config' => $config,
            ]);
        }

        $this->wizard->forgetCache();

        return redirect()
            ->route('setup-wizard.index', ['step' => 'online_orders_config'])
            ->with('success', 'Gateway PIX Dinâmico (PSP Externo) salvo e ativado!');
    }

    public function saveOnlineOrders(Request $request)
    {
        $validated = $request->validate([
            'pickup_enabled' => 'nullable|boolean',
            'delivery_enabled' => 'nullable|boolean',
            'delivery_fee' => 'required|numeric|min:0|max:9999',
            'pickup_branch_ids' => 'nullable|array',
            'pickup_branch_ids.*' => 'integer|exists:branches,id',
            'delivery_branch_ids' => 'nullable|array',
            'delivery_branch_ids.*' => 'integer|exists:branches,id',
            'reservation_ttl_minutes' => 'required|integer|min:5|max:180',
            'business_hours_start' => 'required|date_format:H:i',
            'business_hours_end' => 'required|date_format:H:i',
            'slot_interval_minutes' => 'required|integer|min:15|max:120',
            'grooming_capacity' => 'required|integer|min:1|max:10',
        ]);

        app(OnlineOrderConfigService::class)->save([
            'pickup_enabled' => $request->boolean('pickup_enabled'),
            'delivery_enabled' => $request->boolean('delivery_enabled'),
            'delivery_fee' => $validated['delivery_fee'],
            'pickup_branch_ids' => $validated['pickup_branch_ids'] ?? [],
            'delivery_branch_ids' => $validated['delivery_branch_ids'] ?? [],
            'reservation_ttl_minutes' => $validated['reservation_ttl_minutes'],
            'business_hours_start' => $validated['business_hours_start'],
            'business_hours_end' => $validated['business_hours_end'],
            'slot_interval_minutes' => $validated['slot_interval_minutes'],
            'grooming_capacity' => $validated['grooming_capacity'],
        ]);

        Setting::set('setup_wizard.online_orders_reviewed', '1');
        $this->wizard->forgetCache();

        return redirect()
            ->route('setup-wizard.index', ['step' => 'online_catalog'])
            ->with('success', 'Configurações de Pedidos Online (Entrega, Retirada e Taxa Fixa) salvas!');
    }

    public function saveOnlineCatalog(Request $request)
    {
        $validated = $request->validate([
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'integer|exists:products,id',
            'visible_product_ids' => 'nullable|array',
            'visible_product_ids.*' => 'integer|exists:products,id',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'integer|exists:services,id',
        ]);

        $selectedProducts = array_map('intval', $validated['product_ids'] ?? []);
        $visibleProducts = array_map('intval', $validated['visible_product_ids'] ?? []);
        $selectedServices = array_map('intval', $validated['service_ids'] ?? []);

        if (!empty($visibleProducts)) {
            Product::whereIn('id', $visibleProducts)->update(['available_online' => false]);
        }
        if (!empty($selectedProducts)) {
            Product::whereIn('id', $selectedProducts)->update(['available_online' => true]);
        }

        Service::where('is_active', true)->update(['available_online' => false]);
        if (!empty($selectedServices)) {
            Service::whereIn('id', $selectedServices)->update(['available_online' => true]);
        }

        $this->wizard->forgetCache();

        return redirect()
            ->route('setup-wizard.index', ['step' => 'online_catalog'])
            ->with('success', 'Catálogo online atualizado! ' . count($selectedProducts) . ' produto(s) e ' . count($selectedServices) . ' serviço(s) disponíveis no WhatsApp.');
    }

    public function saveTerminal(Request $request)
    {
        $validated = $request->validate([
            'terminal_server_url' => 'nullable|url|max:255',
            'connection_tested' => 'nullable|boolean',
            'shortcut_created' => 'nullable|boolean',
            'login_verified' => 'nullable|boolean',
            'test_now' => 'nullable|boolean',
            'step_target' => 'nullable|string|max:40',
        ]);

        $currentUrl = trim((string) ($validated['terminal_server_url'] ?? Setting::get('setup_wizard.terminal_server_url', '')));
        if ($currentUrl !== '') {
            Setting::set('setup_wizard.terminal_server_url', rtrim($currentUrl, '/'));
        }

        $checklist = json_decode((string) Setting::get('setup_wizard.terminal_checklist', '{}'), true);
        $checklist = is_array($checklist) ? $checklist : [];

        if ($request->has('connection_tested')) {
            $checklist['connection_tested'] = $request->boolean('connection_tested');
        }
        if ($request->has('shortcut_created')) {
            $checklist['shortcut_created'] = $request->boolean('shortcut_created');
        }
        if ($request->has('login_verified')) {
            $checklist['login_verified'] = $request->boolean('login_verified');
        }

        $feedbackType = 'success';
        $feedbackMsg = 'Configurações do Terminal de Rede salvas!';

        if ($request->boolean('test_now') && $currentUrl !== '') {
            try {
                $resp = Http::timeout(5)->get($currentUrl);
                if ($resp->status() < 500) {
                    $checklist['connection_tested'] = true;
                    $feedbackMsg = "Conexão com o servidor {$currentUrl} confirmada com sucesso (HTTP {$resp->status()})!";
                } else {
                    $checklist['connection_tested'] = false;
                    $feedbackType = 'error';
                    $feedbackMsg = "Servidor respondeu com erro HTTP {$resp->status()} em {$currentUrl}.";
                }
            } catch (\Throwable $e) {
                $checklist['connection_tested'] = false;
                $feedbackType = 'error';
                $feedbackMsg = "Não foi possível alcançar {$currentUrl}: verifique se o servidor está iniciado e na mesma rede.";
            }
        }

        Setting::set('setup_wizard.terminal_checklist', json_encode($checklist));
        $this->wizard->forgetCache();

        $next = $validated['step_target'] ?? (!empty($checklist['connection_tested']) ? 'terminal_validation' : 'terminal_connection');

        return redirect()
            ->route('setup-wizard.index', ['step' => $next])
            ->with($feedbackType, $feedbackMsg);
    }
}
