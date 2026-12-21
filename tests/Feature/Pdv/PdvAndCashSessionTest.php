<?php

namespace Tests\Feature\Pdv;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\CommissionLog;
use App\Models\CommissionRate;
use App\Models\InventoryBatch;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRefund;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\StockMovement;
use App\Models\Tutor;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PdvAndCashSessionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private User $adminA;
    private User $cashierNoDiscount;
    private User $cashierBranchB;
    private User $noAccessUser;
    private Category $category;
    private Product $productA;
    private Product $productB;
    private Service $serviceA;
    private Tutor $tutor;
    private Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->branchA = Branch::create(['name' => 'Unidade Centro', 'slug' => 'unidade-centro', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Unidade Sul', 'slug' => 'unidade-sul', 'is_active' => true]);

        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador', 'guard_name' => 'web']);
        $recepRole = Role::firstOrCreate(['slug' => 'receptionist'], ['name' => 'Recepção', 'guard_name' => 'web']);
        $guestRole = Role::firstOrCreate(['slug' => 'tecnico'], ['name' => 'Técnico', 'guard_name' => 'web']);

        $spatieAdmin = SpatieRole::find($adminRole->id);
        $spatieRecep = SpatieRole::find($recepRole->id);

        foreach ([
            'invoices.view', 'invoices.edit',
            'pdv.access', 'pdv.discount', 'pdv.cancel', 'pdv.refund',
            'cash-register.open', 'cash-register.supply', 'cash-register.bleed', 'cash-register.close', 'cash-register.reports',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $spatieAdmin->syncPermissions([
            'invoices.view', 'invoices.edit',
            'pdv.access', 'pdv.discount', 'pdv.cancel', 'pdv.refund',
            'cash-register.open', 'cash-register.supply', 'cash-register.bleed', 'cash-register.close', 'cash-register.reports',
        ]);
        $spatieRecep->syncPermissions(['pdv.access', 'pdv.cancel', 'cash-register.open', 'cash-register.supply', 'cash-register.close']);

        $this->adminA = User::factory()->create([
            'role_id' => $adminRole->id,
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);
        $this->adminA->assignRole($spatieAdmin);

        $this->cashierNoDiscount = User::factory()->create([
            'role_id' => $recepRole->id,
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);
        $this->cashierNoDiscount->assignRole($spatieRecep);

        $this->cashierBranchB = User::factory()->create([
            'role_id' => $recepRole->id,
            'branch_id' => $this->branchB->id,
            'is_active' => true,
        ]);
        $this->cashierBranchB->assignRole($spatieRecep);

        $this->noAccessUser = User::factory()->create([
            'role_id' => $guestRole->id,
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);

        $this->category = Category::create(['name' => 'Rações', 'type' => 'product', 'is_active' => true]);

        $this->productA = Product::create([
            'name' => 'Ração Golden 10kg',
            'sku' => 'RAC-001',
            'barcode' => '7891234560011',
            'category_id' => $this->category->id,
            'cost_price' => 60.00,
            'sale_price' => 100.00,
            'stock' => 10,
            'min_stock' => 2,
            'stock_unit' => 'un',
            'is_active' => true,
        ]);

        $this->productB = Product::create([
            'name' => 'Shampoo Hipoalergênico',
            'sku' => 'SHP-002',
            'barcode' => '7891234560028',
            'category_id' => $this->category->id,
            'cost_price' => 20.00,
            'sale_price' => 50.00,
            'stock' => 5,
            'min_stock' => 1,
            'stock_unit' => 'un',
            'is_active' => true,
        ]);

        $this->serviceA = Service::create([
            'name' => 'Banho Completo',
            'category' => 'Estética',
            'price' => 80.00,
            'duration' => 60,
            'is_active' => true,
        ]);

        ServicePriceTier::create([
            'service_id' => $this->serviceA->id,
            'species' => 'Cão',
            'size' => 'Grande',
            'price' => 120.00,
        ]);

        $this->tutor = Tutor::factory()->create(['name' => 'Carlos Almeida', 'phone' => '(44) 99811-2233']);
        $this->pet = Pet::factory()->create([
            'name' => 'Thor',
            'species' => 'Cão',
            'size' => 'Grande',
            'is_active' => true,
        ]);
        $this->tutor->pets()->attach($this->pet->id, ['is_primary' => true]);
    }

    public function test_catalog_search_by_name_sku_barcode_category_and_internal_code(): void
    {
        $this->actingAs($this->adminA);

        $this->get(route('pdv.index'))->assertOk()->assertSee('PDV');

        // Barcode exato
        $byBarcode = $this->getJson(route('pdv.catalog', ['barcode' => '7891234560011']));
        $byBarcode->assertOk()
            ->assertJsonPath('barcode_match.id', $this->productA->id)
            ->assertJsonPath('barcode_match.price', 100);

        // SKU
        $bySku = $this->getJson(route('pdv.catalog', ['tab' => 'products', 'q' => 'SHP-002']));
        $bySku->assertOk()->assertJsonPath('items.0.id', $this->productB->id);

        // Código interno
        $byId = $this->getJson(route('pdv.catalog', ['tab' => 'products', 'q' => (string) $this->productA->id]));
        $byId->assertOk()->assertJsonPath('items.0.id', $this->productA->id);

        // Categoria
        $byCat = $this->getJson(route('pdv.catalog', ['tab' => 'products', 'category_id' => $this->category->id]));
        $byCat->assertOk()->assertJsonPath('meta.total', 2);

        // Busca de tutor retorna pets sem campos clínicos
        $tSearch = $this->getJson(route('pdv.search', ['q' => 'Carlos']));
        $tSearch->assertOk()
            ->assertJsonPath('0.id', $this->tutor->id)
            ->assertJsonPath('0.pets.0.name', 'Thor')
            ->assertJsonMissing(['diagnosis', 'anamnesis', 'medical_records']);
    }

    public function test_simple_mixed_and_anonymous_sales_recalculate_server_price_and_block_tampering(): void
    {
        $this->actingAs($this->adminA);

        // 1. Venda simples sem tutor com tentativa de adulterar preço no payload (enviando 0.01)
        $resp = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-tamper-01',
            'items' => [
                ['type' => 'product', 'id' => $this->productA->id, 'qty' => 2, 'price' => 0.01, 'name' => 'Hack'],
            ],
            'payments' => [
                ['method' => 'dinheiro', 'amount' => 200.00, 'amount_received' => 250.00, 'confirmed' => true],
            ],
        ]);

        $resp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'paid')
            ->assertJsonPath('total', '200,00');

        $invoice = Invoice::withoutBranch()->findOrFail($resp->json('invoice_id'));
        $this->assertNull($invoice->tutor_id);
        $this->assertEquals(200.00, (float) $invoice->total);
        $this->assertSame('Ração Golden 10kg', $invoice->items->first()->description);
        $this->assertEquals(8, (float) $this->productA->fresh()->stock);
        $this->assertEquals(50.00, (float) $invoice->payments->first()->change_amount);

        // 2. Venda mista (produto + serviço com ServicePriceTier Cão Grande = R$ 120)
        $mixed = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-mixed-01',
            'tutor_id' => $this->tutor->id,
            'pet_id' => $this->pet->id,
            'items' => [
                ['type' => 'product', 'id' => $this->productB->id, 'qty' => 1],
                ['type' => 'service', 'id' => $this->serviceA->id, 'qty' => 1],
            ],
            'payments' => [
                ['method' => 'pix', 'amount' => 170.00, 'confirmed' => true],
            ],
        ]);

        $mixed->assertOk()->assertJsonPath('total', '170,00');
        $mixedInv = Invoice::withoutBranch()->with('items')->findOrFail($mixed->json('invoice_id'));
        $svcItem = $mixedInv->items->firstWhere('item_type', 'service');
        $this->assertEquals(120.00, (float) $svcItem->unit_price);
        $this->assertSame('service_price_tier_exact', $svcItem->pricing_rule_source);
    }

    public function test_split_payment_installments_and_exact_sum_validation(): void
    {
        $this->actingAs($this->adminA);

        // Soma incorreta deve ser rejeitada
        $badSum = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [
                ['method' => 'pix', 'amount' => 50.00, 'confirmed' => true],
                ['method' => 'dinheiro', 'amount' => 49.00, 'confirmed' => true],
            ],
        ]);
        $badSum->assertStatus(422);

        // Parcelamento em dinheiro deve ser rejeitado
        $badInst = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [
                ['method' => 'dinheiro', 'amount' => 100.00, 'installments' => 3, 'confirmed' => true],
            ],
        ]);
        $badInst->assertStatus(422);

        // Pagamento dividido exato: R$ 50 PIX + R$ 30 Dinheiro + R$ 20 Cartão Crédito 2x
        $okSplit = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-split-01',
            'tutor_id' => $this->tutor->id,
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [
                ['method' => 'pix', 'amount' => 50.00, 'confirmed' => true],
                ['method' => 'dinheiro', 'amount' => 30.00, 'amount_received' => 50.00, 'confirmed' => true],
                ['method' => 'cartao_credito', 'amount' => 20.00, 'installments' => 2, 'nsu' => 'NSU9988', 'confirmed' => true],
            ],
        ]);

        $okSplit->assertOk()->assertJsonPath('status', 'paid');
        $inv = Invoice::withoutBranch()->with('payments')->findOrFail($okSplit->json('invoice_id'));
        $this->assertSame('mixed', $inv->payment_method);
        $this->assertCount(3, $inv->payments);
        $this->assertEquals(100.00, $inv->paidAmount());
        $creditPay = $inv->payments->firstWhere('method', 'cartao_credito');
        $this->assertSame(2, $creditPay->installments);
        $this->assertSame('NSU9988', $creditPay->nsu);
    }

    public function test_authorized_vs_unauthorized_discount(): void
    {
        // Operador sem permissão pdv.discount é bloqueado
        $this->actingAs($this->cashierNoDiscount);
        $denied = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'discount' => 10.00,
            'payments' => [['method' => 'dinheiro', 'amount' => 90.00, 'confirmed' => true]],
        ]);
        $denied->assertStatus(422);

        // Admin com permissão pdv.discount aplica desconto e registra auditoria
        $this->actingAs($this->adminA);
        $ok = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-disc-01',
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'discount' => 15.00,
            'discount_reason' => 'Desconto fidelidade balcão',
            'payments' => [['method' => 'dinheiro', 'amount' => 85.00, 'confirmed' => true]],
        ]);
        $ok->assertOk()->assertJsonPath('total', '85,00');
        $inv = Invoice::withoutBranch()->findOrFail($ok->json('invoice_id'));
        $this->assertEquals($this->adminA->id, $inv->discount_authorized_by);
        $this->assertSame('Desconto fidelidade balcão', $inv->discount_reason);
    }

    public function test_blocks_insufficient_stock_and_expired_products_or_batches(): void
    {
        $this->actingAs($this->adminA);

        // Estoque insuficiente
        $insuff = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productB->id, 'qty' => 99]],
            'payments' => [['method' => 'dinheiro', 'amount' => 4950.00, 'confirmed' => true]],
        ]);
        $insuff->assertStatus(422);
        $this->assertEquals(5, (float) $this->productB->fresh()->stock);

        // Produto vencido (expiration_date passada)
        $expiredProduct = Product::create([
            'name' => 'Vermífugo Vencido',
            'sku' => 'VRM-EXP',
            'cost_price' => 10.00,
            'sale_price' => 30.00,
            'stock' => 4,
            'expiration_date' => now()->subDays(5)->toDateString(),
            'is_active' => true,
        ]);

        $expResp = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $expiredProduct->id, 'qty' => 1]],
            'payments' => [['method' => 'dinheiro', 'amount' => 30.00, 'confirmed' => true]],
        ]);
        $expResp->assertStatus(422);

        // Produto com lote único vencido em InventoryBatch
        $batchProd = Product::create([
            'name' => 'Antibiótico Lote Vencido',
            'sku' => 'ATB-EXP',
            'cost_price' => 12.00,
            'sale_price' => 40.00,
            'stock' => 3,
            'is_active' => true,
        ]);
        InventoryBatch::create([
            'product_id' => $batchProd->id,
            'branch_id' => $this->branchA->id,
            'batch_number' => 'L-EXPIRED',
            'expiration_date' => now()->subDays(2)->toDateString(),
            'quantity_received' => 3,
            'quantity_available' => 3,
            'unit' => 'un',
            'status' => 'active',
        ]);

        $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $batchProd->id, 'qty' => 1]],
            'payments' => [['method' => 'dinheiro', 'amount' => 40.00, 'confirmed' => true]],
        ])->assertStatus(422);
    }

    public function test_double_click_idempotency_and_commission_dedup(): void
    {
        $this->actingAs($this->adminA);

        CommissionRate::create([
            'user_id' => $this->adminA->id,
            'commissionable_type' => Product::class,
            'commissionable_id' => $this->productA->id,
            'rate_type' => 'percentage',
            'rate_value' => 10.00,
            'is_active' => true,
        ]);

        $payload = [
            'idempotency_key' => 'pdv-double-click-uuid-999',
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 2]],
            'payments' => [['method' => 'dinheiro', 'amount' => 200.00, 'confirmed' => true]],
        ];

        $first = $this->postJson(route('pdv.checkout'), $payload)->assertOk();
        $second = $this->postJson(route('pdv.checkout'), $payload)->assertOk();

        $this->assertSame($first->json('invoice_id'), $second->json('invoice_id'));
        $this->assertTrue((bool) $second->json('idempotent'));
        $this->assertSame(1, Invoice::withoutBranch()->where('idempotency_key', 'pdv-double-click-uuid-999')->count());
        $this->assertEquals(8, (float) $this->productA->fresh()->stock); // baixou apenas 2, nunca 4
        $this->assertSame(1, CommissionLog::where('invoice_id', $first->json('invoice_id'))->count());
        $this->assertEquals(20.00, (float) CommissionLog::where('invoice_id', $first->json('invoice_id'))->first()->commission_value);
    }

    public function test_gateway_payment_failure_rolls_back_cleanly_and_pending_gateway_does_not_mark_paid(): void
    {
        $this->actingAs($this->adminA);

        $gw = PaymentGateway::create([
            'branch_id' => $this->branchA->id,
            'name' => 'SmartPOS Teste',
            'provider' => 'multipluscard',
            'channel' => 'pdv',
            'is_active' => true,
            'environment' => 'sandbox',
            'config' => ['token' => 'fake'],
        ]);

        // Mock único de PaymentService: 1ª chamada falha (rollback), 2ª inicia cobrança pendente
        $mockGw = Mockery::mock(PaymentService::class);
        $mockGw->shouldReceive('charge')
            ->twice()
            ->andReturn(
                ['success' => false, 'message' => 'Terminal SmartPOS offline'],
                ['success' => true, 'transaction_id' => 'TX-SMART-1']
            );
        $this->app->instance(PaymentService::class, $mockGw);

        // 1. Falha no gateway faz rollback total (zero faturas e estoque intacto)
        $failResp = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-gw-fail-01',
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [[
                'method' => 'cartao_credito',
                'amount' => 100.00,
                'use_gateway' => true,
                'gateway_id' => $gw->id,
                'confirmed' => false,
            ]],
        ]);
        $failResp->assertStatus(422);
        $this->assertSame(0, Invoice::withoutBranch()->where('idempotency_key', 'pdv-gw-fail-01')->count());
        $this->assertEquals(10, (float) $this->productA->fresh()->stock);

        // 2. Gateway iniciado com sucesso mantém fatura PENDING até confirmação real
        $pendingResp = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-gw-pend-01',
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [[
                'method' => 'cartao_credito',
                'amount' => 100.00,
                'use_gateway' => true,
                'gateway_id' => $gw->id,
                'confirmed' => false,
            ]],
        ]);
        $pendingResp->assertOk()->assertJsonPath('status', 'pending');
        $inv = Invoice::withoutBranch()->with('payments')->findOrFail($pendingResp->json('invoice_id'));
        $this->assertSame('pending', $inv->status);
        $this->assertSame('pending', $inv->payments->first()->status);
        $this->assertSame('TX-SMART-1', $inv->payments->first()->gateway_reference);
    }

    public function test_cash_session_lifecycle_supply_bleed_sale_divergence_and_refund(): void
    {
        $this->actingAs($this->adminA);

        $register = CashRegister::create([
            'branch_id' => $this->branchA->id,
            'name' => 'Caixa Balcão 1',
            'code' => 'CX-B1',
            'is_active' => true,
        ]);

        // 1. Abrir caixa com R$ 100,00
        $open = $this->postJson(route('cash-sessions.open'), [
            'cash_register_id' => $register->id,
            'opening_balance' => 100.00,
            'notes' => 'Turno manhã',
        ])->assertOk();
        $sessionId = $open->json('session.id');

        // 2. Suprimento de R$ 50,00
        $this->postJson(route('cash-sessions.supply', $sessionId), [
            'amount' => 50.00,
            'justification' => 'Reforço de troco',
        ])->assertOk();

        // 3. Venda em dinheiro de R$ 100,00 (com comissão de 10%)
        CommissionRate::create([
            'user_id' => $this->adminA->id,
            'commissionable_type' => Product::class,
            'commissionable_id' => $this->productA->id,
            'rate_type' => 'percentage',
            'rate_value' => 10.00,
            'is_active' => true,
        ]);

        $sale = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-cash-sale-01',
            'cash_session_id' => $sessionId,
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [['method' => 'dinheiro', 'amount' => 100.00, 'confirmed' => true]],
        ])->assertOk();
        $invoiceId = $sale->json('invoice_id');
        $this->assertEquals(9, (float) $this->productA->fresh()->stock);

        // 4. Sangria acima do saldo (R$ 500 > R$ 250) é rejeitada
        $this->postJson(route('cash-sessions.bleed', $sessionId), [
            'amount' => 500.00,
            'justification' => 'Tentativa indevida',
        ])->assertStatus(422);

        // 5. Sangria válida de R$ 40,00 (esperado em gaveta passa a 100 + 50 + 100 - 40 = 210)
        $this->postJson(route('cash-sessions.bleed', $sessionId), [
            'amount' => 40.00,
            'justification' => 'Depósito cofre',
        ])->assertOk()->assertJsonPath('summary.expected_cash_balance', 210);

        // 6. Tentativa de hard delete em fatura paga é bloqueada (preserva histórico)
        $this->delete(route('invoices.destroy', $invoiceId))->assertRedirect();
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'paid']);

        // 7. Estorno total com devolução ao estoque e estorno de comissão (esperado gaveta: 210 - 100 = 110)
        $this->postJson(route('invoices.refund', $invoiceId), [
            'reason' => 'Cliente desistiu do produto fechado',
            'restock_items' => true,
            'idempotency_key' => 'refund-key-01',
        ])->assertOk()->assertJsonPath('invoice_status', 'refunded');

        $this->assertEquals(10, (float) $this->productA->fresh()->stock); // reintegrado
        $this->assertSame('reversed', CommissionLog::where('invoice_id', $invoiceId)->first()->status);
        $this->assertSame('refunded', Invoice::withoutBranch()->find($invoiceId)->status);
        $this->assertTrue(CashMovement::withoutBranch()->where('cash_session_id', $sessionId)->where('type', 'refund_out')->exists());

        // 8. Fechamento com divergência SEM justificativa é rejeitado (esperado 110, conferido 105)
        $this->postJson(route('cash-sessions.close', $sessionId), [
            'counted_balance' => 105.00,
        ])->assertStatus(422);

        // 9. Fechamento com divergência COM justificativa é aceito e gera relatório
        $this->postJson(route('cash-sessions.close', $sessionId), [
            'counted_balance' => 105.00,
            'divergence_justification' => 'Falta de R$ 5,00 em troco reportada ao supervisor',
        ])->assertOk();

        $closed = CashSession::withoutBranch()->find($sessionId);
        $this->assertSame(CashSession::STATUS_CLOSED, $closed->status);
        $this->assertEquals(110.00, (float) $closed->expected_balance);
        $this->assertEquals(105.00, (float) $closed->counted_balance);
        $this->assertEquals(-5.00, (float) $closed->divergence_amount);

        $this->get(route('cash-sessions.report', $closed))->assertOk()->assertSee('Falta de R$ 5,00');
    }

    public function test_partial_return_and_pending_cancellation(): void
    {
        $this->actingAs($this->adminA);

        // 1. Venda pendente (boleto) -> cancelamento preserva registro
        $pend = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-boleto-01',
            'items' => [['type' => 'product', 'id' => $this->productB->id, 'qty' => 2]],
            'payments' => [['method' => 'boleto', 'amount' => 100.00, 'confirmed' => false]],
        ])->assertOk()->assertJsonPath('status', 'pending');

        $pendInvId = $pend->json('invoice_id');
        $this->post(route('invoices.cancel', $pendInvId), ['reason' => 'Cancelado antes de pagar'])->assertRedirect();
        $this->assertSame('cancelled', Invoice::withoutBranch()->find($pendInvId)->status);
        $this->assertDatabaseHas('invoice_refunds', ['invoice_id' => $pendInvId, 'type' => 'cancel']);

        // 2. Venda paga de 3 unidades -> devolução parcial de 1 unidade
        $sale = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-part-01',
            'items' => [['type' => 'product', 'id' => $this->productB->id, 'qty' => 3]],
            'payments' => [['method' => 'dinheiro', 'amount' => 150.00, 'confirmed' => true]],
        ])->assertOk();
        $inv = Invoice::withoutBranch()->with('items')->findOrFail($sale->json('invoice_id'));
        $invItem = $inv->items->first();
        $this->assertEquals(2, (float) $this->productB->fresh()->stock);

        $this->postJson(route('invoices.refund', $inv), [
            'reason' => 'Devolução parcial de 1 unidade',
            'restock_items' => true,
            'items' => [['invoice_item_id' => $invItem->id, 'quantity' => 1]],
        ])->assertOk()->assertJsonPath('total_refunded', 50);

        $this->assertEquals(3, (float) $this->productB->fresh()->stock);
        $this->assertEquals(50.00, (float) $inv->fresh()->refunded_amount);
        $this->assertSame('paid', $inv->fresh()->status); // ainda há saldo pago de R$ 100
    }

    public function test_branch_isolation_and_operator_permissions(): void
    {
        // Usuário sem pdv.access é bloqueado (JSON retorna 403; HTML redireciona para dashboard com flash error pelo handler global)
        $this->actingAs($this->noAccessUser);
        $this->getJson(route('pdv.catalog'))->assertForbidden();
        $this->get(route('pdv.index'))->assertRedirect(route('dashboard'))->assertSessionHas('error');
        $this->get(route('cash-sessions.index'))->assertRedirect(route('dashboard'))->assertSessionHas('error');

        // Operador da filial A abre caixa na filial A
        $regA = CashRegister::create(['branch_id' => $this->branchA->id, 'name' => 'Caixa A', 'code' => 'CX-A', 'is_active' => true]);
        $this->actingAs($this->cashierNoDiscount);
        $openA = $this->postJson(route('cash-sessions.open'), [
            'cash_register_id' => $regA->id,
            'opening_balance' => 50.00,
        ])->assertOk();
        $sessionAId = $openA->json('session.id');

        // Recepção sem cash-register.bleed recebe 403 ao tentar sangria
        $this->postJson(route('cash-sessions.bleed', $sessionAId), [
            'amount' => 10.00,
            'justification' => 'Sem permissão',
        ])->assertForbidden();

        // Operador da filial B NÃO pode acessar sessão nem registrar venda no caixa da filial A
        $this->actingAs($this->cashierBranchB);
        $this->get(route('cash-sessions.show', $sessionAId))->assertForbidden();

        $this->postJson(route('pdv.checkout'), [
            'cash_session_id' => $sessionAId,
            'items' => [['type' => 'product', 'id' => $this->productA->id, 'qty' => 1]],
            'payments' => [['method' => 'dinheiro', 'amount' => 100.00, 'confirmed' => true]],
        ])->assertStatus(422);
    }

    public function test_invoice_immutability_manual_pay_cash_linkage_and_views_render(): void
    {
        $this->actingAs($this->adminA);

        $register = CashRegister::create([
            'branch_id' => $this->branchA->id,
            'name' => 'Caixa Principal',
            'code' => 'CX-P1',
            'is_active' => true,
        ]);

        // Abrir caixa
        $sessionId = $this->postJson(route('cash-sessions.open'), [
            'cash_register_id' => $register->id,
            'opening_balance' => 120.00,
        ])->assertOk()->json('session.id');

        // Telas Blade renderizam sem erros (PDV, Lista de Caixas, Detalhe do Turno, Impressão)
        $this->get(route('pdv.index'))->assertOk()->assertSee('Frente de Caixa');
        $this->get(route('cash-sessions.index'))->assertOk()->assertSee('Caixa Principal');
        $this->get(route('cash-sessions.show', $sessionId))->assertOk()->assertSee('Caixa Principal');
        $this->get(route('cash-sessions.report', $sessionId))->assertOk();
        $this->get(route('cash-sessions.pdf', $sessionId))->assertOk();

        // Criar venda pendente (sem confirmação) e quitar via InvoiceController::pay()
        $pendingId = $this->postJson(route('pdv.checkout'), [
            'cash_session_id' => $sessionId,
            'tutor_id' => $this->tutor->id,
            'items' => [['type' => 'product', 'id' => $this->productB->id, 'qty' => 1]],
            'payments' => [['method' => 'pix', 'amount' => 50.00, 'confirmed' => false]],
        ])->assertOk()->json('invoice_id');

        $this->post(route('invoices.pay', $pendingId), [
            'payment_method' => 'dinheiro',
        ])->assertRedirect();

        $paidInv = Invoice::withoutBranch()->with('payments')->findOrFail($pendingId);
        $this->assertSame('paid', $paidInv->status);
        $this->assertSame(1, $paidInv->payments->where('status', 'confirmed')->count());
        $this->assertTrue(
            CashMovement::withoutBranch()
                ->where('cash_session_id', $sessionId)
                ->where('invoice_id', $pendingId)
                ->where('type', CashMovement::TYPE_SALE_IN)
                ->exists()
        );

        // View invoices.show renderiza pagamentos e estornos
        $this->get(route('invoices.show', $pendingId))->assertOk()->assertSee($paidInv->invoice_number);

        // Exclusão destrutiva de fatura paga é bloqueada (preservação do histórico financeiro)
        $this->delete(route('invoices.destroy', $pendingId))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNotNull(Invoice::withoutBranch()->find($pendingId));
    }
}
