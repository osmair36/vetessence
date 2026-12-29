<?php

namespace App\Http\Controllers;

use App\Services\Notification\WhatsApp\MyZapClient;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/** Controle autenticado da conexao local MyZap (painel de configuracoes + status global da barra superior). */
class MyZapController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:configuracoes')->except(['globalStatus']);
    }

    /**
     * Endpoint leve consultado pelo botao global "Status da Conexao" na barra superior.
     * Nunca expoe QR Code, tokens, porta local ou dados sensiveis.
     */
    public function globalStatus(MyZapClient $myzap): JsonResponse
    {
        $configured = trim((string) notification_config('whatsapp_provider', ''));
        $effectiveProvider = $configured === '' ? 'myzap' : $configured;
        $canManage = Gate::allows('configuracoes');

        $state = $myzap->safeStatus();

        return response()->json([
            'provider' => $effectiveProvider,
            'status' => $state['status'],
            'connected' => $state['connected'],
            'phone' => $state['phone'],
            'pushname' => $state['pushname'],
            'can_manage' => $canManage,
            'connect_url' => route('configuracoes.notificacoes.index', ['tab' => 'whatsapp']),
        ]);
    }

    public function status(MyZapClient $myzap): JsonResponse
    {
        return $this->responder(fn () => $myzap->status());
    }

    public function conectar(MyZapClient $myzap): JsonResponse
    {
        return $this->responder(fn () => $myzap->conectar());
    }

    public function desconectar(MyZapClient $myzap): JsonResponse
    {
        return $this->responder(function () use ($myzap) {
            $myzap->desconectar();

            return ['status' => 'disconnected', 'connected' => false, 'qrCode' => null, 'phone' => null, 'pushname' => null];
        });
    }

    private function responder(Closure $acao): JsonResponse
    {
        try {
            $data = Arr::only($acao(), ['status', 'connected', 'qrCode', 'paired', 'phone', 'pushname']);
            if (! empty($data['connected'])) {
                $data['qrCode'] = null;
            }

            return response()->json($data);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'offline',
                'connected' => false,
                'qrCode' => null,
            ]);
        }
    }
}
