<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PaymentGateway;
use App\Services\Payment\PaymentGatewayProviderFactory;

class PinPdvPollController extends Controller
{
    public function query(string $identifier, PaymentGatewayProviderFactory $factory)
    {
        $invoice = Invoice::withoutBranch()
            ->where('gateway_transaction_id', $identifier)
            ->with('gateway')
            ->first();

        $gateway = $invoice?->gateway;

        if (!$gateway) {
            $gateway = PaymentGateway::withoutBranch()->active()
                ->whereIn('channel', ['pdv', 'both'])
                ->orderByRaw("provider = 'multicard' DESC, id ASC")
                ->first();
        }

        if (!$gateway) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhum gateway PDV ativo encontrado.',
            ], 404);
        }

        $provider = $factory->make($gateway);
        $result = $provider->queryTransaction($identifier);

        return response()->json($result);
    }
}
