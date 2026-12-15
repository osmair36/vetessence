<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class PaymentGatewayController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:gateway-pagamento');
    }
    public function index()
    {
        $gateways = PaymentGateway::withoutBranch()->orderBy('name')->get();
        return view('payment-gateways.index', compact('gateways'));
    }

    public function create()
    {
        $branches = Branch::orderBy('name')->get();
        return view('payment-gateways.create', compact('branches'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'provider' => 'required|string|max:50',
            'channel' => 'required|in:portal,pdv,both',
            'is_active' => 'boolean',
            'is_sandbox' => 'boolean',
            'public_key' => 'nullable|string|required_if:provider,pix',
            'secret_key' => 'nullable|string|required_if:provider,multicard,mercadopago',
            'webhook_secret' => 'nullable|string',
            'config' => 'nullable',
            'config.url' => 'nullable|string|max:255',
            'config.pinpdv_id' => 'nullable|required_if:provider,multicard|integer',
            'config.ambiente' => 'nullable|required_if:provider,multicard|in:homologacao,producao',
            'config.company_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.store_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.terminal_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.automation_name' => 'nullable|required_if:provider,payer|string|max:255',
            'config.client_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.username' => 'nullable|required_if:provider,payer|string|max:255',
            'config.user_alias' => 'nullable|required_if:provider,payer|string|max:255',
            'config.psp_name' => 'nullable|string|max:120',
            'config.api_base_url' => 'nullable|url|max:255',
            'config.charge_endpoint' => 'nullable|string|max:255',
            'config.query_endpoint' => 'nullable|string|max:255',
            'config.refund_endpoint' => 'nullable|string|max:255',
            'config.auth_type' => 'nullable|in:bearer,api_key,basic',
            'config.api_key_header' => 'nullable|string|max:80',
            'config.pix_key' => 'nullable|string|max:255',
            'config.signature_header' => 'nullable|string|max:80',
            'config.timestamp_header' => 'nullable|string|max:80',
            'config.event_id_header' => 'nullable|string|max:80',
            'config.signature_scheme' => 'nullable|in:timestamp_dot_body,timestamp_colon_body,body_dot_timestamp,disabled',
            'config.replay_window_seconds' => 'nullable|integer|min:30|max:900',
            'config.webhook_enabled' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $validated['is_active'] = $request->boolean('is_active', false);
        $validated['is_sandbox'] = $request->boolean('is_sandbox');

        if (empty($validated['branch_id'])) {
            $validated['branch_id'] = null;
        }

        $config = $request->has('config') && is_array($request->config) ? $request->config : [];
        $validated['config'] = $this->filterConfig($validated['provider'], $config);

        if (empty($validated['config'])) {
            $validated['config'] = null;
        }

        if ($validated['is_active']) {
            $conflict = $this->findConflictingActiveGateway($validated['channel'], $validated['provider']);
            if ($conflict) {
                return back()->withInput()->with('error',
                    'Para ativar este gateway, você precisa desativar primeiro o gateway "' . $conflict->name . '".'
                );
            }
        }

        $gateway = PaymentGateway::create($validated);

        if ($validated['provider'] === 'mercadopago') {
            $this->setTerminalToPdv($gateway);
        }

        if ($validated['provider'] === 'mercadopago' && !empty($validated['secret_key'])) {
            return redirect()->route('payment-gateways.edit', $gateway)
                ->with('success', 'Gateway cadastrado! Agora selecione o Terminal ID (Point Smart).');
        }

        return redirect()->route('payment-gateways.index')
            ->with('success', 'Gateway cadastrado com sucesso!');
    }

    public function show(PaymentGateway $paymentGateway)
    {
        return view('payment-gateways.show', compact('paymentGateway'));
    }

    public function edit(PaymentGateway $paymentGateway)
    {
        $branches = Branch::orderBy('name')->get();
        return view('payment-gateways.edit', compact('paymentGateway', 'branches'));
    }

    public function update(Request $request, PaymentGateway $paymentGateway)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'provider' => 'required|string|max:50',
            'channel' => 'required|in:portal,pdv,both',
            'is_active' => 'boolean',
            'is_sandbox' => 'boolean',
            'public_key' => 'nullable|string|required_if:provider,pix',
            'secret_key' => 'nullable|string|required_if:provider,multicard,mercadopago',
            'webhook_secret' => 'nullable|string',
            'config' => 'nullable',
            'config.url' => 'nullable|string|max:255',
            'config.pinpdv_id' => 'nullable|required_if:provider,multicard|integer',
            'config.ambiente' => 'nullable|required_if:provider,multicard|in:homologacao,producao',
            'config.company_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.store_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.terminal_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.automation_name' => 'nullable|required_if:provider,payer|string|max:255',
            'config.client_id' => 'nullable|required_if:provider,payer|string|max:255',
            'config.username' => 'nullable|required_if:provider,payer|string|max:255',
            'config.user_alias' => 'nullable|required_if:provider,payer|string|max:255',
            'config.psp_name' => 'nullable|string|max:120',
            'config.api_base_url' => 'nullable|url|max:255',
            'config.charge_endpoint' => 'nullable|string|max:255',
            'config.query_endpoint' => 'nullable|string|max:255',
            'config.refund_endpoint' => 'nullable|string|max:255',
            'config.auth_type' => 'nullable|in:bearer,api_key,basic',
            'config.api_key_header' => 'nullable|string|max:80',
            'config.pix_key' => 'nullable|string|max:255',
            'config.signature_header' => 'nullable|string|max:80',
            'config.timestamp_header' => 'nullable|string|max:80',
            'config.event_id_header' => 'nullable|string|max:80',
            'config.signature_scheme' => 'nullable|in:timestamp_dot_body,timestamp_colon_body,body_dot_timestamp,disabled',
            'config.replay_window_seconds' => 'nullable|integer|min:30|max:900',
            'config.webhook_enabled' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        $validated['is_active'] = $request->boolean('is_active', false);
        $validated['is_sandbox'] = $request->boolean('is_sandbox');

        if (empty($validated['branch_id'])) {
            $validated['branch_id'] = null;
        }

        $config = $request->has('config') && is_array($request->config) ? $request->config : [];
        $validated['config'] = $this->filterConfig($validated['provider'], $config);

        if (empty($validated['config'])) {
            $validated['config'] = null;
        }

        if ($validated['is_active']) {
            $conflict = $this->findConflictingActiveGateway($validated['channel'], $validated['provider'], $paymentGateway->id);
            if ($conflict) {
                return back()->withInput()->with('error',
                    'Para ativar este gateway, você precisa desativar primeiro o gateway "' . $conflict->name . '".'
                );
            }
        }

        $paymentGateway->update($validated);

        if ($paymentGateway->provider === 'mercadopago') {
            $this->setTerminalToPdv($paymentGateway);
        }

        return redirect()->route('payment-gateways.index')
            ->with('success', 'Gateway atualizado com sucesso!');
    }

    public function listMpDevices(PaymentGateway $paymentGateway)
    {
        if ($paymentGateway->provider !== 'mercadopago' || empty($paymentGateway->secret_key)) {
            return response()->json(['success' => false, 'message' => 'Gateway não é Mercado Pago ou access token não configurado.'], 422);
        }

        try {
            $response = Http::withToken($paymentGateway->secret_key)
                ->timeout(10)
                ->get('https://api.mercadopago.com/point/integration-api/devices');

            if ($response->failed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Erro ao consultar devices: ' . $response->body(),
                ], $response->status());
            }

            $devices = $response->json('devices', []);
            $list = collect($devices)->map(fn ($d) => [
                'id' => $d['id'] ?? null,
                'name' => ($d['name'] ?? '') . ' (' . ($d['type'] ?? '') . ')',
                'status' => $d['status'] ?? 'unknown',
            ])->values();

            return response()->json(['success' => true, 'devices' => $list]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erro de conexão: ' . $e->getMessage(),
            ], 500);
        }
    }

    protected function setTerminalToPdv(PaymentGateway $gateway): void
    {
        $terminalId = $gateway->config['terminal_id'] ?? null;
        $secretKey = $gateway->secret_key ?? null;

        if (!$terminalId || !$secretKey) {
            return;
        }

        try {
            Http::withToken($secretKey)
                ->timeout(10)
                ->patch('https://api.mercadopago.com/terminals/v1/setup', [
                    'terminals' => [
                        ['id' => $terminalId, 'operating_mode' => 'PDV'],
                    ],
                ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('[MercadoPago] Falha ao configurar terminal para PDV', [
                'terminal_id' => $terminalId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function findConflictingActiveGateway(string $channel, string $provider, ?int $exceptId = null): ?PaymentGateway
    {
        $query = PaymentGateway::withoutBranch()->where('is_active', true);

        if ($exceptId) {
            $query->where('id', '!=', $exceptId);
        }

        if ($provider === 'pix') {
            return $query->where('provider', 'pix')->first();
        }

        if ($provider === 'pix_psp') {
            return $query->where('provider', 'pix_psp')->first();
        }

        $conflictingChannels = match ($channel) {
            'portal' => ['portal', 'both'],
            'pdv' => ['pdv', 'both'],
            'both' => ['portal', 'pdv', 'both'],
            default => [],
        };

        return $query
            ->whereIn('channel', $conflictingChannels)
            ->whereNotIn('provider', ['pix', 'pix_psp'])
            ->first();
    }

    protected function filterConfig(string $provider, array $config): array
    {
        $common = array_filter([
            'url' => $config['url'] ?? '',
            'pinpdv_id' => $config['pinpdv_id'] ?? null,
            'terminal_id' => $config['terminal_id'] ?? null,
            'ambiente' => $config['ambiente'] ?? null,
        ], fn ($v) => $v !== '' && $v !== null);

        if ($provider === 'pix_psp') {
            $filtered = array_filter([
                'psp_name' => $config['psp_name'] ?? '',
                'api_base_url' => $config['api_base_url'] ?? '',
                'charge_endpoint' => $config['charge_endpoint'] ?? '/pix/charges',
                'query_endpoint' => $config['query_endpoint'] ?? '/pix/charges/{id}',
                'refund_endpoint' => $config['refund_endpoint'] ?? '/pix/charges/{id}/refund',
                'auth_type' => $config['auth_type'] ?? 'bearer',
                'api_key_header' => $config['api_key_header'] ?? 'X-Api-Key',
                'client_id' => $config['client_id'] ?? '',
                'pix_key' => $config['pix_key'] ?? '',
                'signature_header' => $config['signature_header'] ?? 'X-Webhook-Signature',
                'timestamp_header' => $config['timestamp_header'] ?? 'X-Webhook-Timestamp',
                'event_id_header' => $config['event_id_header'] ?? 'X-Webhook-Event-Id',
                'signature_scheme' => $config['signature_scheme'] ?? 'timestamp_dot_body',
                'replay_window_seconds' => isset($config['replay_window_seconds']) && $config['replay_window_seconds'] !== ''
                    ? (int) $config['replay_window_seconds']
                    : 300,
            ], fn ($v) => $v !== '' && $v !== null);

            if (array_key_exists('webhook_enabled', $config)) {
                $filtered['webhook_enabled'] = filter_var($config['webhook_enabled'], FILTER_VALIDATE_BOOLEAN);
            }

            return $filtered;
        }

        if ($provider === 'payer') {
            return array_filter([
                'company_id' => $config['company_id'] ?? '',
                'store_id' => $config['store_id'] ?? '',
                'terminal_id' => $config['terminal_id'] ?? '',
                'automation_name' => $config['automation_name'] ?? '',
                'client_id' => $config['client_id'] ?? '',
                'username' => $config['username'] ?? '',
                'user_alias' => $config['user_alias'] ?? '',
            ], fn ($v) => $v !== '' && $v !== null);
        }

        return $common;
    }

    public function destroy(PaymentGateway $paymentGateway)
    {
        if ($paymentGateway->invoices()->exists()) {
            return back()->with('error', 'Não é possível excluir gateway com pagamentos registrados.');
        }

        $paymentGateway->delete();
        return redirect()->route('payment-gateways.index')->with('success', 'Gateway excluído.');
    }
}
