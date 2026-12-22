<?php

namespace App\Services\Pdv;

use App\Events\InvoicePaid;
use App\Models\CashSession;
use App\Models\InventoryBatch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Tutor;
use App\Models\User;
use App\Services\Crm\TutorAccountService;
use App\Services\PaymentService;
use App\Services\Pricing\PricingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PdvCheckoutService
{
    public function __construct(
        protected PaymentService $paymentService,
        protected CashSessionService $cashSessionService,
        protected TutorAccountService $tutorAccountService,
        protected PricingService $pricingService,
    ) {}

    /**
     * Finaliza venda no PDV com recálculo 100% server-side, validação de estoque/validade,
     * controle de alçada de desconto, pagamento dividido/parcelado, vínculo de caixa e idempotência.
     */
    public function checkout(array $payload, User $operator): array
    {
        $idempotencyKey = !empty($payload['idempotency_key']) ? trim((string) $payload['idempotency_key']) : null;

        if ($idempotencyKey !== null) {
            $existing = Invoice::withoutBranch()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $this->formatCheckoutResponse($existing, null, true);
            }
        }

        $branchId = $operator->branch_id;
        $requestedDiscount = round((float) ($payload['discount'] ?? 0), 2);
        $discountReason = isset($payload['discount_reason']) ? trim((string) $payload['discount_reason']) : null;

        if ($requestedDiscount < 0) {
            throw ValidationException::withMessages(['discount' => 'O desconto não pode ser negativo.']);
        }

        if ($requestedDiscount > 0 && !Gate::forUser($operator)->allows('pdv.discount')) {
            throw ValidationException::withMessages([
                'discount' => 'Você não possui permissão para aplicar descontos no PDV.',
            ]);
        }

        $tutor = !empty($payload['tutor_id']) ? Tutor::find($payload['tutor_id']) : null;
        $pet = !empty($payload['pet_id']) ? Pet::find($payload['pet_id']) : null;

        if ($pet && $tutor && !$tutor->pets()->where('pets.id', $pet->id)->exists()) {
            throw ValidationException::withMessages([
                'pet_id' => 'O animal selecionado não pertence ao tutor informado.',
            ]);
        }

        // Sessão de caixa (opcional quando apenas gateway/boleto, mas validada se informada ou aberta para operador)
        $cashSession = null;
        if (!empty($payload['cash_session_id'])) {
            $cashSession = CashSession::withoutBranch()->find($payload['cash_session_id']);
            if (!$cashSession || !$cashSession->isOpen()) {
                throw ValidationException::withMessages([
                    'cash_session_id' => 'A sessão de caixa informada não está aberta.',
                ]);
            }
            if ($branchId !== null && $cashSession->branch_id !== null && (int) $cashSession->branch_id !== (int) $branchId) {
                throw ValidationException::withMessages([
                    'cash_session_id' => 'Não é permitido registrar venda em caixa de outra filial.',
                ]);
            }
        } else {
            $cashSession = $this->cashSessionService->getActiveSessionForOperator($operator, $branchId);
        }

        $normalizedPayments = $this->normalizePayments($payload);

        try {
            $result = DB::transaction(function () use (
                $payload,
                $operator,
                $branchId,
                $tutor,
                $pet,
                $cashSession,
                $requestedDiscount,
                $discountReason,
                $idempotencyKey,
                $normalizedPayments
            ) {
                // Segunda checagem de idempotência dentro da transação
                if ($idempotencyKey !== null) {
                    $existing = Invoice::withoutBranch()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                    if ($existing) {
                        return ['invoice' => $existing, 'gateway' => null, 'dispatch_paid' => false, 'idempotent' => true];
                    }
                }

                // 1. Resolver itens no servidor (recalculando preço, estoque e validade)
                $resolvedItems = [];
                $requestedProductQty = [];

                foreach ($payload['items'] as $idx => $rawItem) {
                    $type = $rawItem['type'];
                    $qty = round((float) $rawItem['qty'], 4);
                    $pricingMode = ($rawItem['pricing_mode'] ?? 'unit') === 'fractional' ? 'fractional' : 'unit';

                    if ($qty <= 0) {
                        throw ValidationException::withMessages(["items.{$idx}.qty" => 'A quantidade deve ser maior que zero.']);
                    }

                    if ($type === 'product') {
                        $productId = (int) $rawItem['id'];
                        $product = Product::lockForUpdate()->find($productId);

                        if (!$product || !$product->is_active) {
                            throw ValidationException::withMessages(["items.{$idx}.id" => "Produto #{$productId} não encontrado ou inativo."]);
                        }

                        if ($pricingMode === 'fractional' && !$product->allows_fractional) {
                            throw ValidationException::withMessages(["items.{$idx}.pricing_mode" => "O produto \"{$product->name}\" não permite venda fracionada."]);
                        }

                        $requestedProductQty[$productId] = ($requestedProductQty[$productId] ?? 0.0) + $qty;

                        $this->assertProductStockAndValidity($product, $requestedProductQty[$productId], $branchId);

                        $resolvedPrice = $this->pricingService->resolveProductPrice($product, $qty, [
                            'channel' => PricingService::CHANNEL_PDV,
                            'branch_id' => $branchId,
                            'tutor' => $tutor,
                            'pet' => $pet,
                            'pricing_mode' => $pricingMode,
                        ]);
                        $unitPrice = $resolvedPrice['unit_price'];

                        if ($unitPrice <= 0 && $resolvedPrice['base_unit_price'] <= 0) {
                            throw ValidationException::withMessages(["items.{$idx}.id" => "O produto \"{$product->name}\" não possui preço de venda válido cadastrado."]);
                        }

                        $lineTotalCents = (int) round($unitPrice * $qty * 100);
                        $resolvedItems[] = [
                            'item_type' => 'product',
                            'item_id' => $product->id,
                            'product_id' => $product->id,
                            'service_id' => null,
                            'description' => $product->name,
                            'quantity' => $qty,
                            'unit' => $resolvedPrice['unit'],
                            'pricing_mode' => $resolvedPrice['pricing_mode'],
                            'pricing_rule_source' => $resolvedPrice['pricing_rule_source'],
                            'unit_price' => $unitPrice,
                            'total' => round($lineTotalCents / 100, 2),
                            'total_cents' => $lineTotalCents,
                        ];
                    } else {
                        $serviceId = (int) $rawItem['id'];
                        $service = Service::with('priceTiers')->find($serviceId);

                        if (!$service || !$service->is_active) {
                            throw ValidationException::withMessages(["items.{$idx}.id" => "Serviço #{$serviceId} não encontrado ou inativo."]);
                        }

                        $resolvedPrice = $this->pricingService->resolveServicePrice($service, $qty, [
                            'channel' => PricingService::CHANNEL_PDV,
                            'branch_id' => $branchId,
                            'tutor' => $tutor,
                            'pet' => $pet,
                        ]);
                        $unitPrice = $resolvedPrice['unit_price'];
                        $ruleSource = $resolvedPrice['pricing_rule_source'];
                        $lineTotalCents = (int) round($unitPrice * $qty * 100);

                        $resolvedItems[] = [
                            'item_type' => 'service',
                            'item_id' => $service->id,
                            'product_id' => null,
                            'service_id' => $service->id,
                            'description' => $service->name,
                            'quantity' => $qty,
                            'unit' => 'serv',
                            'pricing_mode' => 'unit',
                            'pricing_rule_source' => $ruleSource,
                            'unit_price' => $unitPrice,
                            'total' => round($lineTotalCents / 100, 2),
                            'total_cents' => $lineTotalCents,
                        ];
                    }
                }

                $subtotalCents = array_sum(array_column($resolvedItems, 'total_cents'));
                $discountCents = $this->toCents($requestedDiscount);

                if ($discountCents > $subtotalCents) {
                    throw ValidationException::withMessages([
                        'discount' => 'O desconto não pode exceder o subtotal da venda.',
                    ]);
                }

                $subtotal = $this->fromCents($subtotalCents);
                $discount = $this->fromCents($discountCents);

                // Validação de alçada percentual de desconto por perfil (Etapa 3)
                $discountEval = $this->pricingService->evaluateDiscountLimit($operator, $subtotal, $discount);
                if ($discountCents > 0 && !$discountEval['allowed']) {
                    throw ValidationException::withMessages([
                        'discount' => sprintf(
                            'Desconto de %.2f%% excede o limite autorizado para o seu perfil (máximo %.2f%%).',
                            $discountEval['requested_percent'],
                            $discountEval['max_percent']
                        ),
                    ]);
                }

                $totalCents = $subtotalCents - $discountCents;
                $total = $this->fromCents($totalCents);

                // 2. Validar soma exata dos pagamentos (em centavos!)
                $paymentsToCreate = $this->preparePaymentsForTotal($normalizedPayments, $totalCents);

                $summaryMethod = count($paymentsToCreate) > 1
                    ? 'mixed'
                    : ($paymentsToCreate[0]['method'] ?? InvoicePayment::METHOD_CASH);

                // 3. Criar fatura oficial (zero duplicação — usa `invoices` e `invoice_items`)
                $invoiceData = [
                    'invoice_number' => Invoice::generateNumber(),
                    'idempotency_key' => $idempotencyKey,
                    'tutor_id' => $tutor?->id,
                    'pet_id' => $pet?->id,
                    'user_id' => $operator->id,
                    'cash_session_id' => $cashSession?->id,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'discount_authorized_by' => $discountCents > 0 ? $operator->id : null,
                    'discount_reason' => $discountCents > 0 ? ($discountReason ?: 'Desconto autorizado no PDV') : null,
                    'total' => $total,
                    'refunded_amount' => 0,
                    'status' => 'pending',
                    'payment_method' => $summaryMethod,
                    'notes' => !empty($payload['notes']) ? trim((string) $payload['notes']) : ('Venda PDV — ' . now()->format('d/m/Y H:i')),
                    'due_date' => today(),
                    'branch_id' => $branchId,
                ];

                if (Schema::hasColumn('invoices', 'origin')) {
                    $invoiceData['origin'] = 'pdv';
                }

                $invoice = Invoice::create($invoiceData);

                if ($discountCents > 0) {
                    $this->pricingService->recordDiscountAuthorization(
                        $operator,
                        $operator,
                        $invoice,
                        $subtotal,
                        $discount,
                        $discountEval['max_percent'],
                        $discountReason ?: 'Desconto autorizado no PDV',
                        $branchId
                    );
                }

                foreach ($resolvedItems as $item) {
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'description' => $item['description'],
                        'quantity' => $item['quantity'],
                        'unit' => $item['unit'],
                        'pricing_mode' => $item['pricing_mode'],
                        'pricing_rule_source' => $item['pricing_rule_source'],
                        'unit_price' => $item['unit_price'],
                        'total' => $item['total'],
                        'item_type' => $item['item_type'],
                        'item_id' => $item['item_id'],
                        'product_id' => $item['product_id'],
                        'service_id' => $item['service_id'],
                        'branch_id' => $branchId,
                    ]);
                }

                // 4. Registrar pagamentos e conciliação/gateway
                $gatewayResult = null;
                $confirmedCents = 0;

                foreach ($paymentsToCreate as $pIdx => $pData) {
                    $pAmountCents = $pData['amount_cents'];
                    $isGateway = (bool) $pData['use_gateway'];
                    $gateway = null;

                    if ($isGateway && !empty($pData['gateway_id'])) {
                        $gateway = PaymentGateway::withoutBranch()->find($pData['gateway_id']);
                        if (!$gateway || !$gateway->is_active) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.gateway_id" => 'Gateway de pagamento selecionado está inativo ou não existe.',
                            ]);
                        }
                        if ($branchId !== null && $gateway->branch_id !== null && (int) $gateway->branch_id !== (int) $branchId) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.gateway_id" => 'Gateway selecionado pertence a outra filial.',
                            ]);
                        }
                    }

                    // Determina se a parcela é confirmada imediatamente ou aguarda confirmação externa/conciliação
                    $isConfirmedNow = !$isGateway && $pData['confirmed'];

                    $paymentRecord = InvoicePayment::create([
                        'invoice_id' => $invoice->id,
                        'branch_id' => $branchId,
                        'cash_session_id' => $cashSession?->id,
                        'received_by' => $operator->id,
                        'payment_gateway_id' => $gateway?->id,
                        'method' => $pData['method'],
                        'amount' => $this->fromCents($pAmountCents),
                        'amount_received' => $pData['amount_received'],
                        'change_amount' => $pData['change_amount'],
                        'installments' => $pData['installments'],
                        'status' => $isConfirmedNow ? InvoicePayment::STATUS_CONFIRMED : InvoicePayment::STATUS_PENDING,
                        'nsu' => $pData['nsu'],
                        'card_brand' => $pData['card_brand'],
                        'idempotency_key' => $idempotencyKey ? "{$idempotencyKey}:p:{$pIdx}" : null,
                        'paid_at' => $isConfirmedNow ? now() : null,
                        'notes' => $pData['notes'],
                    ]);

                    if ($isGateway) {
                        $gatewayResult = $this->paymentService->charge($invoice, 'pdv');
                        if (empty($gatewayResult['success'])) {
                            throw new \RuntimeException($gatewayResult['message'] ?? 'Falha ao iniciar cobrança no gateway de pagamento.');
                        }
                        if (!empty($gatewayResult['transaction_id'])) {
                            $paymentRecord->update(['gateway_reference' => (string) $gatewayResult['transaction_id']]);
                        }
                    } elseif ($pData['method'] === InvoicePayment::METHOD_TUTOR_CREDIT) {
                        if (!$tutor) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.method" => 'Selecione um tutor para utilizar crédito da conta-corrente.',
                            ]);
                        }
                        $this->tutorAccountService->consumeCredit(
                            $tutor,
                            $this->fromCents($pAmountCents),
                            $operator,
                            $invoice,
                            $paymentRecord,
                            "Uso de crédito PDV — {$invoice->invoice_number}",
                            $idempotencyKey ? "{$idempotencyKey}:tc:{$pIdx}" : null,
                            $branchId
                        );
                        $confirmedCents += $pAmountCents;
                    } elseif ($pData['method'] === InvoicePayment::METHOD_TUTOR_ACCOUNT_DEBIT) {
                        if (!$tutor) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.method" => 'Selecione um tutor para lançar débito em conta-corrente.',
                            ]);
                        }
                        $debitReason = trim((string) ($pData['notes'] ?: ($payload['notes'] ?? 'Débito autorizado no PDV')));
                        $this->tutorAccountService->authorizeDebit(
                            $tutor,
                            $this->fromCents($pAmountCents),
                            $operator,
                            $debitReason,
                            $invoice,
                            $paymentRecord,
                            "Débito autorizado PDV — {$invoice->invoice_number}",
                            $idempotencyKey ? "{$idempotencyKey}:td:{$pIdx}" : null,
                            $branchId
                        );
                        $confirmedCents += $pAmountCents;
                    } elseif ($isConfirmedNow) {
                        $confirmedCents += $pAmountCents;
                        if ($cashSession) {
                            $this->cashSessionService->recordSalePayment($cashSession, $invoice, $paymentRecord, $operator);
                        }
                    }
                }

                // 5. Atualizar status da fatura de acordo com o valor efetivamente confirmado
                $shouldDispatchPaid = false;
                if ($totalCents === 0 || $confirmedCents >= $totalCents) {
                    $invoice->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                    ]);
                    $shouldDispatchPaid = true;
                } elseif ($confirmedCents > 0) {
                    $invoice->update([
                        'status' => 'partially_paid',
                    ]);
                }

                return [
                    'invoice' => $invoice->fresh(['items', 'payments']),
                    'gateway' => $gatewayResult,
                    'dispatch_paid' => $shouldDispatchPaid,
                    'idempotent' => false,
                ];
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($idempotencyKey !== null) {
                $existing = Invoice::withoutBranch()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $this->formatCheckoutResponse($existing, null, true);
                }
            }
            throw $e;
        }

        if ($result['dispatch_paid']) {
            InvoicePaid::dispatch($result['invoice']->fresh());
        }

        return $this->formatCheckoutResponse($result['invoice']->fresh(['items', 'payments']), $result['gateway'], $result['idempotent']);
    }

    private function assertProductStockAndValidity(Product $product, float $totalRequestedQty, ?int $branchId): void
    {
        if ((float) $product->stock < $totalRequestedQty) {
            throw ValidationException::withMessages([
                'items' => "Estoque insuficiente para \"{$product->name}\" (disponível: {$product->stock}).",
            ]);
        }

        $today = Carbon::today();

        if (Schema::hasTable('inventory_batches')) {
            $batches = InventoryBatch::withoutBranch()
                ->where('product_id', $product->id)
                ->when($branchId, fn ($q) => $q->where(fn ($sub) => $sub->where('branch_id', $branchId)->orWhereNull('branch_id')))
                ->where('status', 'active')
                ->where('quantity_available', '>', 0)
                ->get(['expiration_date', 'quantity_available']);

            if ($batches->isNotEmpty()) {
                $validQty = (float) $batches
                    ->filter(fn ($b) => !$b->expiration_date || Carbon::parse($b->expiration_date)->gte($today))
                    ->sum('quantity_available');

                if ($validQty <= 0) {
                    throw ValidationException::withMessages([
                        'items' => "O produto \"{$product->name}\" possui apenas lotes vencidos e não pode ser vendido.",
                    ]);
                }

                if ($product->allows_fractional && $validQty < $totalRequestedQty) {
                    throw ValidationException::withMessages([
                        'items' => "Saldo disponível em lotes válidos insuficiente para \"{$product->name}\" (válido: {$validQty}).",
                    ]);
                }

                return;
            }
        }

        if ($product->expiration_date && Carbon::parse($product->expiration_date)->startOfDay()->lt($today)) {
            throw ValidationException::withMessages([
                'items' => sprintf(
                    'O produto "%s" está vencido desde %s e não pode ser vendido.',
                    $product->name,
                    Carbon::parse($product->expiration_date)->format('d/m/Y')
                ),
            ]);
        }
    }

    private function resolveServiceServerPrice(Service $service, ?Pet $pet): array
    {
        if ($pet && $service->priceTiers->isNotEmpty()) {
            $species = $pet->species;
            $size = $pet->size ?? null;

            if ($species && $size) {
                $exact = $service->priceTiers->first(
                    fn (ServicePriceTier $t) => $t->species === $species && $t->size === $size
                );
                if ($exact) {
                    return [round((float) $exact->price, 2), 'service_price_tier_exact'];
                }
            }

            if ($species) {
                $speciesOnly = $service->priceTiers->first(
                    fn (ServicePriceTier $t) => $t->species === $species && empty($t->size)
                );
                if ($speciesOnly) {
                    return [round((float) $speciesOnly->price, 2), 'service_price_tier_species'];
                }
            }
        }

        return [round((float) ($service->price ?? 0), 2), 'service_default'];
    }

    private function normalizePayments(array $payload): array
    {
        if (!empty($payload['payments']) && is_array($payload['payments'])) {
            return $payload['payments'];
        }

        // Compatibilidade com contrato legado (`payment_method` único)
        $legacyMap = [
            'cash' => InvoicePayment::METHOD_CASH,
            'dinheiro' => InvoicePayment::METHOD_CASH,
            'pix' => InvoicePayment::METHOD_PIX,
            'card' => InvoicePayment::METHOD_CREDIT,
            'cartao_credito' => InvoicePayment::METHOD_CREDIT,
            'cartao_debito' => InvoicePayment::METHOD_DEBIT,
            'boleto' => InvoicePayment::METHOD_BOLETO,
            'gateway' => InvoicePayment::METHOD_CREDIT,
        ];

        $rawMethod = (string) ($payload['payment_method'] ?? 'cash');
        $mapped = $legacyMap[$rawMethod] ?? $rawMethod;
        $useGateway = $rawMethod === 'gateway';

        // Dinheiro e PIX presencial confirmam na finalização; boleto e gateway aguardam confirmação;
        // cartão sem gateway exige confirmação manual (ou pendente para conciliação quando explicitado).
        $defaultConfirmed = match ($rawMethod) {
            'cash', 'dinheiro', 'pix' => true,
            'gateway', 'boleto' => false,
            default => (bool) ($payload['confirmed'] ?? true),
        };

        return [[
            'method' => $mapped,
            'amount' => null, // preenchido com o total exato
            'amount_received' => $payload['amount_received'] ?? null,
            'installments' => (int) ($payload['installments'] ?? 1),
            'use_gateway' => $useGateway,
            'gateway_id' => $payload['gateway_id'] ?? null,
            'confirmed' => $defaultConfirmed,
            'nsu' => $payload['nsu'] ?? null,
            'card_brand' => $payload['card_brand'] ?? null,
            'notes' => null,
        ]];
    }

    private function preparePaymentsForTotal(array $rawPayments, int $totalCents): array
    {
        $allowedMethods = [
            InvoicePayment::METHOD_CASH,
            InvoicePayment::METHOD_PIX,
            InvoicePayment::METHOD_DEBIT,
            InvoicePayment::METHOD_CREDIT,
            InvoicePayment::METHOD_BOLETO,
            InvoicePayment::METHOD_TRANSFER,
            InvoicePayment::METHOD_CONVENIO,
            InvoicePayment::METHOD_TUTOR_CREDIT,
            InvoicePayment::METHOD_TUTOR_ACCOUNT_DEBIT,
            InvoicePayment::METHOD_OTHER,
        ];

        $prepared = [];
        $sumCents = 0;

        foreach ($rawPayments as $idx => $p) {
            $method = (string) ($p['method'] ?? '');
            if (!in_array($method, $allowedMethods, true)) {
                throw ValidationException::withMessages(["payments.{$idx}.method" => "Forma de pagamento inválida: {$method}."]);
            }

            $amountCents = ($p['amount'] === null && count($rawPayments) === 1)
                ? $totalCents
                : $this->toCents((float) ($p['amount'] ?? 0));

            if ($totalCents > 0 && $amountCents <= 0) {
                throw ValidationException::withMessages(["payments.{$idx}.amount" => 'O valor de cada parcela de pagamento deve ser maior que zero.']);
            }

            $installments = (int) ($p['installments'] ?? 1);
            if ($installments < 1 || $installments > 12) {
                throw ValidationException::withMessages(["payments.{$idx}.installments" => 'O parcelamento deve estar entre 1 e 12 vezes.']);
            }
            if ($installments > 1 && $method !== InvoicePayment::METHOD_CREDIT) {
                throw ValidationException::withMessages(["payments.{$idx}.installments" => 'Parcelamento é permitido apenas para Cartão de Crédito.']);
            }

            $amountReceived = isset($p['amount_received']) && $p['amount_received'] !== null && $p['amount_received'] !== ''
                ? round((float) $p['amount_received'], 2)
                : null;
            $changeAmount = 0.0;

            if ($method === InvoicePayment::METHOD_CASH && $amountReceived !== null) {
                $receivedCents = $this->toCents($amountReceived);
                if ($receivedCents < $amountCents) {
                    throw ValidationException::withMessages([
                        "payments.{$idx}.amount_received" => 'Valor recebido em dinheiro é inferior ao valor da parcela.',
                    ]);
                }
                $changeAmount = $this->fromCents($receivedCents - $amountCents);
            }

            $useGateway = (bool) ($p['use_gateway'] ?? false);
            $confirmed = array_key_exists('confirmed', $p)
                ? (bool) $p['confirmed']
                : (!in_array($method, [InvoicePayment::METHOD_BOLETO], true) && !$useGateway);

            $sumCents += $amountCents;

            $prepared[] = [
                'method' => $method,
                'amount_cents' => $amountCents,
                'amount_received' => $amountReceived,
                'change_amount' => $changeAmount,
                'installments' => $installments,
                'use_gateway' => $useGateway,
                'gateway_id' => $p['gateway_id'] ?? null,
                'confirmed' => $confirmed,
                'nsu' => !empty($p['nsu']) ? trim((string) $p['nsu']) : null,
                'card_brand' => !empty($p['card_brand']) ? trim((string) $p['card_brand']) : null,
                'notes' => !empty($p['notes']) ? trim((string) $p['notes']) : null,
            ];
        }

        if ($sumCents !== $totalCents) {
            throw ValidationException::withMessages([
                'payments' => sprintf(
                    'A soma dos pagamentos (R$ %s) deve corresponder exatamente ao total devido (R$ %s).',
                    number_format($this->fromCents($sumCents), 2, ',', '.'),
                    number_format($this->fromCents($totalCents), 2, ',', '.')
                ),
            ]);
        }

        return $prepared;
    }

    private function formatCheckoutResponse(Invoice $invoice, ?array $gatewayResult, bool $idempotent): array
    {
        return [
            'success' => true,
            'idempotent' => $idempotent,
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'invoice_url' => route('invoices.show', $invoice),
            'print_url' => route('invoices.print', $invoice),
            'subtotal' => number_format((float) $invoice->subtotal, 2, ',', '.'),
            'discount' => number_format((float) $invoice->discount, 2, ',', '.'),
            'total' => number_format((float) $invoice->total, 2, ',', '.'),
            'gateway' => $gatewayResult,
        ];
    }

    private function toCents(float $value): int
    {
        return (int) round($value * 100);
    }

    private function fromCents(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
