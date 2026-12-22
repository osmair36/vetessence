<?php

namespace Tests\Feature\Inventory;

use App\Models\Branch;
use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryCount;
use App\Models\LabelPrintLog;
use App\Models\MedicationReservation;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role as AppRole;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\StockForecastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OperationalInventoryScannerLabelsTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private User $admin;
    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->branchA = Branch::factory()->create(['name' => 'Unidade Centro']);
        $this->branchB = Branch::factory()->create(['name' => 'Unidade Filial']);

        $superAppRole = AppRole::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrador', 'guard_name' => 'web']
        );
        $superRole = Role::find($superAppRole->id);
        $this->admin = User::factory()->create([
            'branch_id' => $this->branchA->id,
            'role_id' => $superAppRole->id,
            'is_active' => true,
        ]);
        $this->admin->assignRole($superRole);

        $this->supplier = Supplier::create([
            'name' => 'Distribuidora Pet Vet',
            'lead_time_days' => 5,
            'is_active' => true,
        ]);
    }

    public function test_scanner_lookup_resolves_exact_batch_container_ambiguous_and_unknown_codes(): void
    {
        $product = Product::factory()->create([
            'name' => 'Ração Super Premium 15kg',
            'sku' => 'RAC-SP-15',
            'barcode' => '7891000100101',
            'sale_price' => 249.90,
            'stock' => 12,
            'min_stock' => 5,
            'supplier_id' => $this->supplier->id,
            'is_active' => true,
        ]);

        $batch = InventoryBatch::create([
            'product_id' => $product->id,
            'branch_id' => $this->branchA->id,
            'batch_number' => 'LOTE-2027-A',
            'expiration_date' => now()->addMonths(8)->toDateString(),
            'quantity_received' => 10,
            'quantity_available' => 10,
            'unit' => 'un',
            'status' => 'active',
            'unit_cost' => 150.00,
        ]);

        $container = InventoryContainer::create([
            'inventory_batch_id' => $batch->id,
            'identifier' => 'FRASCO-001',
            'opened_at' => now(),
            'beyond_use_at' => now()->addDays(15),
            'initial_quantity' => 100,
            'available_quantity' => 65,
            'unit' => 'ml',
            'status' => 'opened',
        ]);

        // 1. Exact barcode lookup
        $this->actingAs($this->admin)
            ->getJson(route('scanner.lookup', ['code' => '7891000100101']))
            ->assertOk()
            ->assertJsonPath('status', 'found_exact')
            ->assertJsonPath('match_type', 'product')
            ->assertJsonPath('product.id', $product->id)
            ->assertJsonPath('product.sale_price', 249.9);

        // 2. Batch lookup via BATCH:{id}
        $this->actingAs($this->admin)
            ->getJson(route('scanner.lookup', ['code' => 'BATCH:' . $batch->id]))
            ->assertOk()
            ->assertJsonPath('status', 'found_exact')
            ->assertJsonPath('match_type', 'batch')
            ->assertJsonPath('batch.batch_number', 'LOTE-2027-A');

        // 3. Container lookup via CONT:{id}
        $this->actingAs($this->admin)
            ->getJson(route('scanner.lookup', ['code' => 'CONT:' . $container->id]))
            ->assertOk()
            ->assertJsonPath('status', 'found_exact')
            ->assertJsonPath('match_type', 'container')
            ->assertJsonPath('container.id', $container->id);

        // 4. Ambiguous code (2 products sharing barcode)
        Product::factory()->create([
            'name' => 'Ração Duplicada A',
            'barcode' => '7899999999999',
            'is_active' => true,
        ]);
        Product::factory()->create([
            'name' => 'Ração Duplicada B',
            'barcode' => '7899999999999',
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('scanner.lookup', ['code' => '7899999999999']))
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous')
            ->assertJsonCount(2, 'candidates');

        // 5. Unknown code
        $this->actingAs($this->admin)
            ->getJson(route('scanner.lookup', ['code' => 'NAO-EXISTE-999']))
            ->assertOk()
            ->assertJsonPath('status', 'not_found');

        // 6. Unauthorized user without scanner.use gets 403 JSON
        $noPermRole = AppRole::firstOrCreate(['slug' => 'sem-scanner'], ['name' => 'Sem Scanner', 'guard_name' => 'web']);
        $noPermUser = User::factory()->create(['branch_id' => $this->branchA->id, 'role_id' => $noPermRole->id, 'is_active' => true]);
        $this->actingAs($noPermUser)
            ->getJson(route('scanner.lookup', ['code' => '7891000100101']))
            ->assertForbidden();
    }

    public function test_labels_generate_code128_svg_qr_pdf_and_immutable_reprint_audit_log(): void
    {
        $product = Product::factory()->create([
            'name' => 'Antipulgas Mastigável 10-20kg',
            'sku' => 'ANT-1020',
            'barcode' => '7892000200202',
            'sale_price' => 119.50,
            'is_active' => true,
        ]);

        // 1st print (JSON) -> is_reprint = false, SVG + QR present
        $first = $this->actingAs($this->admin)
            ->postJson(route('labels.print'), [
                'target_type' => 'product',
                'product_id' => $product->id,
                'format' => 'a4_3x7',
                'copies' => 6,
                'include_price' => true,
                'include_expiry' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_reprint', false)
            ->assertJsonPath('has_barcode_svg', true)
            ->assertJsonPath('has_qr_code', true)
            ->assertJsonPath('copies', 6);

        $logId = $first->json('log_id');

        // 2nd print (HTML sheet) -> is_reprint = true
        $this->actingAs($this->admin)
            ->post(route('labels.print'), [
                'target_type' => 'product',
                'product_id' => $product->id,
                'format' => 'thermal_50x30',
                'copies' => 2,
                'output' => 'html',
            ])
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('Reimpressão');

        // 3rd print (PDF download)
        $pdfResp = $this->actingAs($this->admin)
            ->post(route('labels.print'), [
                'target_type' => 'product',
                'product_id' => $product->id,
                'format' => 'a4_2x5',
                'copies' => 2,
                'output' => 'pdf',
            ])
            ->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
        $this->assertGreaterThan(500, strlen((string) $pdfResp->getContent()));

        // Verify immutable LabelPrintLog blocks update & delete
        $log = LabelPrintLog::findOrFail($logId);
        $this->expectException(\LogicException::class);
        $log->update(['copies' => 99]);
    }

    public function test_physical_inventory_count_workflow_segregated_approval_and_idempotent_movements(): void
    {
        $product = Product::factory()->create([
            'name' => 'Shampoo Dermatológico 500ml',
            'sku' => 'SHA-500',
            'barcode' => '7893000300303',
            'stock' => 10,
            'cost_price' => 30.00,
            'sale_price' => 75.00,
            'is_active' => true,
        ]);

        // Counter operator: can view & create counts, CANNOT approve
        $counterAppRole = AppRole::firstOrCreate(['slug' => 'conferente-teste'], ['name' => 'Conferente Teste', 'guard_name' => 'web']);
        $counterRole = Role::find($counterAppRole->id);
        foreach (['inventory-counts.view', 'inventory-counts.create', 'scanner.use'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            $counterRole->givePermissionTo($perm);
        }
        $counterUser = User::factory()->create(['branch_id' => $this->branchA->id, 'role_id' => $counterAppRole->id, 'is_active' => true]);
        $counterUser->assignRole($counterRole);

        // 1. Start partial count
        $startResp = $this->actingAs($counterUser)
            ->postJson(route('inventory-counts.store'), [
                'scope' => 'partial',
                'notes' => 'Auditoria rotativa de prateleira',
            ])
            ->assertCreated();

        $countId = $startResp->json('count.id');
        $count = InventoryCount::findOrFail($countId);
        $this->assertStringStartsWith('INV-', $count->count_number);

        // 2. Scan-to-increment (+1 twice -> 2), then set explicit manual count to 7 (divergence = -3)
        $this->actingAs($counterUser)
            ->postJson(route('inventory-counts.record', $count), [
                'code' => '7893000300303',
                'counted_quantity' => 1,
                'increment' => true,
            ])
            ->assertOk()
            ->assertJsonPath('item.counted_quantity', '1.0000');

        $this->actingAs($counterUser)
            ->postJson(route('inventory-counts.record', $count), [
                'code' => '7893000300303',
                'counted_quantity' => 1,
                'increment' => true,
            ])
            ->assertOk()
            ->assertJsonPath('item.counted_quantity', '2.0000');

        $this->actingAs($counterUser)
            ->postJson(route('inventory-counts.record', $count), [
                'product_id' => $product->id,
                'counted_quantity' => 7,
                'increment' => false,
            ])
            ->assertOk()
            ->assertJsonPath('item.divergence', '-3.0000');

        // 3. Submit for approval
        $this->actingAs($counterUser)
            ->postJson(route('inventory-counts.submit', $count))
            ->assertOk()
            ->assertJsonPath('status', 'awaiting_approval');

        // 4. Segregated approval: counterUser CANNOT approve (403)
        $this->actingAs($counterUser)
            ->postJson(route('inventory-counts.approve', $count))
            ->assertForbidden();

        // Branch isolation: user from branch B with approve permission CANNOT access branch A count
        $branchBAppRole = AppRole::firstOrCreate(['slug' => 'aprovador-filial-b'], ['name' => 'Aprovador Filial B', 'guard_name' => 'web']);
        $branchBApproverRole = Role::find($branchBAppRole->id);
        foreach (['inventory-counts.view', 'inventory-counts.approve'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
            $branchBApproverRole->givePermissionTo($perm);
        }
        $branchBUser = User::factory()->create(['branch_id' => $this->branchB->id, 'role_id' => $branchBAppRole->id, 'is_active' => true]);
        $branchBUser->assignRole($branchBApproverRole);

        $this->actingAs($branchBUser)
            ->postJson(route('inventory-counts.approve', $count))
            ->assertForbidden();

        // 5. Authorized admin approves -> official StockMovement created and stock updated 10 -> 7
        $this->actingAs($this->admin)
            ->postJson(route('inventory-counts.approve', $count), [
                'approval_notes' => 'Divergência conferida em prateleira',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('adjustments_created', 1);

        $product->refresh();
        $this->assertEquals(7.0, (float) $product->stock);

        $movement = StockMovement::where('product_id', $product->id)
            ->where('type', 'adjustment')
            ->latest('id')
            ->first();
        $this->assertNotNull($movement);
        $this->assertEquals(3.0, (float) $movement->quantity);
        $this->assertStringContainsString($count->count_number, (string) $movement->notes);

        // 6. Double approval rejected (idempotency)
        $this->actingAs($this->admin)
            ->postJson(route('inventory-counts.approve', $count))
            ->assertStatus(422);
    }

    public function test_purchase_order_receive_updates_stock_creates_batch_and_blocks_idor(): void
    {
        $product = Product::factory()->create([
            'name' => 'Vacina Polivalente V10',
            'stock' => 5,
            'cost_price' => 40.00,
            'is_active' => true,
        ]);

        $po1 = PurchaseOrder::create([
            'order_number' => 'PO-0001/' . now()->year,
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branchA->id,
            'requested_by' => $this->admin->id,
            'status' => 'ordered',
            'total' => 400.00,
            'ordered_at' => now(),
        ]);
        $item1 = PurchaseOrderItem::create([
            'purchase_order_id' => $po1->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_price' => 40.00,
        ]);

        $po2 = PurchaseOrder::create([
            'order_number' => 'PO-0002/' . now()->year,
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branchA->id,
            'requested_by' => $this->admin->id,
            'status' => 'ordered',
            'total' => 80.00,
            'ordered_at' => now(),
        ]);
        $item2 = PurchaseOrderItem::create([
            'purchase_order_id' => $po2->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 40.00,
        ]);

        // IDOR attempt: pass item2 (belongs to po2) when receiving po1 -> 404
        $this->actingAs($this->admin)
            ->post(route('purchase-orders.receive', $po1), [
                'items' => [
                    ['id' => $item2->id, 'received_quantity' => 2],
                ],
            ])
            ->assertNotFound();

        // Legitimate receive of po1 -> stock 5 + 10 = 15, StockMovement 'entry', InventoryBatch created
        $this->actingAs($this->admin)
            ->post(route('purchase-orders.receive', $po1), [
                'items' => [
                    [
                        'id' => $item1->id,
                        'received_quantity' => 10,
                        'batch_number' => 'VAC-LOTE-99',
                        'expiration_date' => now()->addYear()->toDateString(),
                    ],
                ],
            ])
            ->assertRedirect(route('purchase-orders.show', $po1));

        $product->refresh();
        $po1->refresh();
        $this->assertEquals('received', $po1->status);
        $this->assertEquals(15.0, (float) $product->stock);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'batch_number' => 'VAC-LOTE-99',
        ]);
        $this->assertDatabaseHas('inventory_batches', [
            'product_id' => $product->id,
            'batch_number' => 'VAC-LOTE-99',
            'quantity_available' => 10,
        ]);
    }

    public function test_stock_adjustments_direction_and_transfer_validation(): void
    {
        $product = Product::factory()->create([
            'name' => 'Seringa 5ml',
            'stock' => 10,
            'cost_price' => 1.50,
            'is_active' => true,
        ]);

        // Positive adjustment (+5 -> 15)
        $this->actingAs($this->admin)
            ->post(route('stock.adjust.store'), [
                'type' => 'adjustment',
                'adjustment_direction' => 'in',
                'product_id' => $product->id,
                'quantity' => 5,
                'branch_id' => $this->branchA->id,
            ])
            ->assertRedirect(route('stock.movements'));
        $this->assertEquals(15.0, (float) $product->fresh()->stock);

        // Negative adjustment (-4 -> 11)
        $this->actingAs($this->admin)
            ->post(route('stock.adjust.store'), [
                'type' => 'adjustment',
                'adjustment_direction' => 'out',
                'product_id' => $product->id,
                'quantity' => 4,
                'branch_id' => $this->branchA->id,
            ])
            ->assertRedirect(route('stock.movements'));
        $this->assertEquals(11.0, (float) $product->fresh()->stock);

        // Negative adjustment exceeding stock -> validation error, stock untouched
        $this->actingAs($this->admin)
            ->post(route('stock.adjust.store'), [
                'type' => 'adjustment',
                'adjustment_direction' => 'out',
                'product_id' => $product->id,
                'quantity' => 50,
                'branch_id' => $this->branchA->id,
            ])
            ->assertSessionHasErrors('quantity');
        $this->assertEquals(11.0, (float) $product->fresh()->stock);

        // Transfer exceeding stock -> blocked with validation error
        $this->actingAs($this->admin)
            ->post(route('stock.transfer'), [
                'product_id' => $product->id,
                'from_branch_id' => $this->branchA->id,
                'to_branch_id' => $this->branchB->id,
                'quantity' => 99,
            ])
            ->assertSessionHasErrors('quantity');

        // Valid transfer -> succeeds and creates transfer_out + transfer_in
        $this->actingAs($this->admin)
            ->post(route('stock.transfer'), [
                'product_id' => $product->id,
                'from_branch_id' => $this->branchA->id,
                'to_branch_id' => $this->branchB->id,
                'quantity' => 3,
            ])
            ->assertRedirect(route('stock.movements'));

        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'type' => 'transfer_out', 'branch_id' => $this->branchA->id]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'type' => 'transfer_in', 'branch_id' => $this->branchB->id]);
    }

    public function test_stock_forecast_counts_out_movements_deducts_open_pos_and_converts_to_purchase_order(): void
    {
        $product = Product::factory()->create([
            'name' => 'Antibiótico Vet 250mg',
            'stock' => 2,
            'min_stock' => 10,
            'max_stock' => 20,
            'reorder_point' => 0,
            'cost_price' => 18.00,
            'supplier_id' => $this->supplier->id,
            'is_active' => true,
        ]);

        // PDV/clinical exit uses type='out'
        StockMovement::create([
            'product_id' => $product->id,
            'branch_id' => $this->branchA->id,
            'user_id' => $this->admin->id,
            'type' => 'out',
            'quantity' => 30,
            'balance_after' => 2,
        ]);

        $forecast = app(StockForecastService::class);
        $this->assertEquals(1.0, $forecast->calculateAvgDailyConsumption($product, 30));

        // Open PO with 5 units reduces suggested quantity from (20 - 2 = 18) to 13
        $openPo = PurchaseOrder::create([
            'order_number' => 'PO-0099/' . now()->year,
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branchA->id,
            'requested_by' => $this->admin->id,
            'status' => 'ordered',
            'total' => 90.00,
        ]);
        PurchaseOrderItem::create([
            'purchase_order_id' => $openPo->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'unit_price' => 18.00,
        ]);

        $suggestions = $forecast->suggestPurchaseOrder();
        $row = $suggestions->firstWhere('product.id', $product->id);
        $this->assertNotNull($row);
        $this->assertEquals(5.0, $row->pending_po_quantity);
        $this->assertEquals(13, $row->suggested_quantity);

        // Convert suggestion into PurchaseOrder via endpoint
        $convertResp = $this->actingAs($this->admin)
            ->postJson(route('stock.reorder.convert'), [
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 13],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('orders_count', 1);

        $createdOrderId = $convertResp->json('order_ids.0');
        $this->assertDatabaseHas('purchase_orders', [
            'id' => $createdOrderId,
            'supplier_id' => $this->supplier->id,
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $createdOrderId,
            'product_id' => $product->id,
            'quantity' => 13,
        ]);
    }

    public function test_medication_reservation_requires_estoque_permission_and_binds_route_param(): void
    {
        $product = Product::factory()->create(['stock' => 20, 'is_active' => true]);
        $reservation = MedicationReservation::create([
            'product_id' => $product->id,
            'branch_id' => $this->branchA->id,
            'requested_by' => $this->admin->id,
            'quantity' => 2,
            'unit' => 'un',
            'priority' => 'normal',
            'status' => 'pending',
        ]);

        $unauthRole = AppRole::firstOrCreate(['slug' => 'sem-estoque'], ['name' => 'Sem Estoque', 'guard_name' => 'web']);
        $unauthorized = User::factory()->create(['branch_id' => $this->branchA->id, 'role_id' => $unauthRole->id, 'is_active' => true]);
        $this->actingAs($unauthorized)
            ->postJson(route('medication-reservations.cancel', $reservation))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->postJson(route('medication-reservations.cancel', $reservation))
            ->assertOk();

        $this->assertEquals('cancelled', $reservation->fresh()->status);
    }

    public function test_etapa4_operational_views_render_200_ok(): void
    {
        Category::firstOrCreate(['name' => 'Farmácia', 'type' => 'product']);
        $product = Product::factory()->create([
            'name' => 'Coleira Antiparasitária',
            'barcode' => '7894000400404',
            'stock' => 2,
            'min_stock' => 10,
            'supplier_id' => $this->supplier->id,
            'is_active' => true,
        ]);

        $count = InventoryCount::create([
            'count_number' => 'INV-2026-000001',
            'branch_id' => $this->branchA->id,
            'scope' => 'partial',
            'status' => 'in_progress',
            'started_by' => $this->admin->id,
            'started_at' => now(),
        ]);

        $this->actingAs($this->admin)->get(route('scanner.index'))->assertOk()->assertSee('Scanner Operacional');
        $this->actingAs($this->admin)->get(route('labels.index', ['product_id' => $product->id]))->assertOk()->assertSee('Central de Etiquetas');
        $this->actingAs($this->admin)->get(route('inventory-counts.index'))->assertOk()->assertSee('Inventário Físico');
        $this->actingAs($this->admin)->get(route('inventory-counts.show', $count))->assertOk()->assertSee('INV-2026-000001');
        $this->actingAs($this->admin)->get(route('stock.reorder-suggestions'))->assertOk()->assertSee('Gerar Pedido(s) de Compra');
        $this->actingAs($this->admin)->get(route('products.index', ['barcode' => '7894000400404']))->assertOk()->assertSee('Coleira Antiparasitária');
    }
}
