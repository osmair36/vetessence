<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __construct(
        protected PaymentService $paymentService,
    ) {}

    public function handle(Request $request, PaymentGateway $gateway)
    {
        $payload = $request->all();

        $result = $this->paymentService->processWebhook($gateway, $payload, $request);

        if ($result['success']) {
            logger()->info('Payment webhook processed', [
                'gateway_id' => $gateway->id,
                'invoice_id' => $result['invoice_id'] ?? null,
                'new_status' => $result['new_status'] ?? null,
            ]);
        } else {
            logger()->warning('Payment webhook not processed', [
                'gateway_id' => $gateway->id,
                'provider' => $gateway->provider,
                'reason' => $result['message'],
                'sandbox' => $gateway->is_sandbox,
            ]);
        }

        if (!empty($result['unauthorized'])) {
            return response()->json($result, 401);
        }

        return response()->json($result);
    }
}
