<?php

namespace Tests\Feature\Portal;

use App\Models\Branch;
use App\Models\Category;
use App\Models\OnlineOrder;
use App\Models\OnlineStockReservation;
use App\Models\PaymentGateway;
use App\Models\Pet;
use App\Models\PortalCartItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Tutor;
use App\Models\User;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortalStoreOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Tutor $tutorA;
    protected Tutor $tutorB;
    protected Pet $petA;
    protected Product $onlineProduct;
    protected Product $offlineProduct;
    protected Service $onlineService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create(['is_active' => true, 'is_main' => true]);
        User::factory()->create(['is_active' => true, 'branch_id' => $this->branch->id]);

        $this->tutorA = Tutor::factory()->create([
            'name' => 'Maria Silva',
            'created_at_branch_id' => $this->branch->id,
            'address' => 'Rua das Flores',
            'number' => '123',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
        ]);
        $this->tutorB = Tutor::factory()->create(['name' => 'João Outro', 'created_at_branch_id' => $this->branch->id]);

        $this->petA = Pet::factory()->create([
            'name' => 'Thor',
            'species' => 'canine',
            'size' => 'large',
            'is_active' => true,
        ]);
        $this->petA->tutors()->attach($this->tutorA->id, ['is_primary' => true]);

        $category = Category::factory()->create(['name' => 'Antiparasitários']);

        $this->onlineProduct = Product::factory()->create([
            'name' => 'Simparic 20mg',
            'category_id' => $category->id,
            'sale_price' => 119.90,
            'stock' => 5,
            'is_active' => true,
            'available_online' => true,
        ]);

        $this->offlineProduct = Product::factory()->create([
            'name' => 'Produto Interno Restrito',
            'category_id' => $category->id,
            'sale_price' => 50.00,
            'stock' => 10,
            'is_active' => true,
            'available_online' => false,
        ]);

        $this->onlineService = Service::factory()->create([
            'name' => 'Banho e Tosa Completa',
            'price' => 80.00,
            'duration' => 60,
            'is_active' => true,
            'available_online' => true,
        ]);

        ServicePriceTier::create([
            'service_id' => $this->onlineService->id,
            'species' => 'canine',
            'size' => 'large',
            'price' => 135.00,
        ]);

        app(OnlineOrderConfigService::class)->save([
            'pickup_enabled' => true,
            'delivery_enabled' => true,
            'delivery_fee' => 15.00,
            'pickup_branch_ids' => [$this->branch->id],
            'delivery_branch_ids' => [$this->branch->id],
            'reservation_ttl_minutes' => 30,
        ]);

        // Gateway PIX Dinâmico PSP configurado com resposta fake
        PaymentGateway::create([
            'branch_id' => null,
            'name' => 'PSP PIX Clínica',
            'provider' => 'pix_psp',
            'channel' => 'portal',
            'is_active' => true,
            'is_sandbox' => true,
            'secret_key' => 'test-token',
            'webhook_secret' => 'whsec-test',
            'config' => [
                'api_base_url' => 'https://psp.test/api',
                'charge_endpoint' => '/v1/pix/charges',
                'query_endpoint' => '/v1/pix/charges/{id}',
                'refund_endpoint' => '/v1/pix/charges/{id}/refund',
            ],
        ]);
    }

    protected function fakePixPsp(): void
    {
        Http::fake([
            'https://psp.test/*' => Http::response([
                'txid' => 'TXID-PORTAL-' . uniqid(),
                'qr_code' => '00020126580014br.gov.bcb.pix0136portal-test-pix',
                'qr_code_base64' => '',
                'status' => 'pending',
            ], 200),
        ]);
    }

    public function test_store_catalog_displays_only_online_items_and_species_size_tier_pricing(): void
    {
        $response = $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.store.index'));

        $response->assertOk()
            ->assertSee('Simparic 20mg')
            ->assertSee('119,90')
            ->assertSee('Banho e Tosa Completa')
            ->assertSee('135,00') // Preço tier canine + large
            ->assertDontSee('Produto Interno Restrito');
    }

    public function test_cart_validates_stock_limits_and_blocks_offline_products(): void
    {
        // Produto offline é bloqueado
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.cart.add'), [
                'item_type' => 'product',
                'product_id' => $this->offlineProduct->id,
                'quantity' => 1,
            ])
            ->assertSessionHasErrors('product_id');

        // Quantidade acima do estoque (5) é bloqueada
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.cart.add'), [
                'item_type' => 'product',
                'product_id' => $this->onlineProduct->id,
                'quantity' => 6,
            ])
            ->assertSessionHasErrors('quantity');

        // Quantidade válida (2) adicionada ao carrinho persistente
        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.cart.add'), [
                'item_type' => 'product',
                'product_id' => $this->onlineProduct->id,
                'quantity' => 2,
            ])
            ->assertRedirect(route('portal.cart.index'));

        $cartItem = PortalCartItem::where('tutor_id', $this->tutorA->id)->firstOrFail();
        $this->assertEquals(2.0, (float) $cartItem->quantity);

        // Atualizar quantidade para 3 funciona
        $this->actingAs($this->tutorA, 'tutor')
            ->patch(route('portal.cart.update', $cartItem->id), ['quantity' => 3])
            ->assertRedirect(route('portal.cart.index'));
        $this->assertEquals(3.0, (float) $cartItem->fresh()->quantity);
    }

    public function test_pickup_checkout_recalculates_on_server_reserves_stock_generates_pix_and_clears_cart(): void
    {
        $this->fakePixPsp();

        $this->actingAs($this->tutorA, 'tutor')->post(route('portal.cart.add'), [
            'item_type' => 'product',
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);

        // Tenta enviar preço adulterado no checkout — servidor deve ignorar e usar 2 x 119.90 = 239.80
        $res = $this->actingAs($this->tutorA, 'tutor')->post(route('portal.checkout.store'), [
            'branch_id' => $this->branch->id,
            'fulfillment_type' => 'pickup',
            'total' => 0.01,
            'unit_price' => 0.01,
        ]);

        $res->assertSessionHasNoErrors();
        $order = OnlineOrder::where('tutor_id', $this->tutorA->id)->firstOrFail();
        $res->assertRedirect(route('portal.orders.show', $order->id));

        $this->assertSame('portal', $order->origin);
        $this->assertSame(OnlineOrder::STATUS_AWAITING_PAYMENT, $order->status);
        $this->assertEquals(239.80, (float) $order->total);
        $this->assertNotNull($order->invoice_id);
        $this->assertNotEmpty($order->pix_qr_code);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $order->pix_qr_code_base64);

        // Carrinho limpo após finalizar
        $this->assertSame(0, PortalCartItem::where('tutor_id', $this->tutorA->id)->count());

        // Reserva de estoque de 30 min criada para 2 unidades
        $this->assertDatabaseHas('online_stock_reservations', [
            'online_order_id' => $order->id,
            'product_id' => $this->onlineProduct->id,
            'status' => OnlineStockReservation::STATUS_ACTIVE,
        ]);

        // Auditoria registrada
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'portal_order_created',
            'model_id' => $this->tutorA->id,
        ]);

        // Tutor vê o pedido e consulta status JSON + pode cancelar liberando reserva
        $this->actingAs($this->tutorA, 'tutor')
            ->get(route('portal.orders.show', $order->id))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee($order->pix_qr_code);

        $this->actingAs($this->tutorA, 'tutor')
            ->getJson(route('portal.orders.status', $order->id))
            ->assertOk()
            ->assertJson(['status' => OnlineOrder::STATUS_AWAITING_PAYMENT, 'is_paid' => false]);

        $this->actingAs($this->tutorA, 'tutor')
            ->post(route('portal.orders.cancel', $order->id), ['reason' => 'Desisti da compra'])
            ->assertRedirect(route('portal.orders.show', $order->id));

        $this->assertSame(OnlineOrder::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertDatabaseHas('online_stock_reservations', [
            'online_order_id' => $order->id,
            'status' => OnlineStockReservation::STATUS_RELEASED,
        ]);
    }

    public function test_delivery_checkout_uses_option_a_manual_review_with_fixed_fee(): void
    {
        $this->actingAs($this->tutorA, 'tutor')->post(route('portal.cart.add'), [
            'item_type' => 'product',
            'product_id' => $this->onlineProduct->id,
            'quantity' => 1,
        ]);

        $res = $this->actingAs($this->tutorA, 'tutor')->post(route('portal.checkout.store'), [
            'branch_id' => $this->branch->id,
            'fulfillment_type' => 'delivery',
            'delivery_address' => 'Rua das Flores, 123 - Centro',
        ]);

        $order = OnlineOrder::where('tutor_id', $this->tutorA->id)->firstOrFail();
        $res->assertRedirect(route('portal.orders.show', $order->id));

        $this->assertSame(OnlineOrder::STATUS_AWAITING_DELIVERY_REVIEW, $order->status);
        $this->assertEquals(15.00, (float) $order->delivery_fee);
        $this->assertEquals(134.90, (float) $order->total);
        $this->assertNull($order->invoice_id);
    }

    public function test_cross_tutor_isolation_on_cart_and_orders(): void
    {
        $this->fakePixPsp();

        $this->actingAs($this->tutorA, 'tutor')->post(route('portal.cart.add'), [
            'item_type' => 'product',
            'product_id' => $this->onlineProduct->id,
            'quantity' => 1,
        ]);
        $cartItemA = PortalCartItem::where('tutor_id', $this->tutorA->id)->firstOrFail();

        // Tutor B não pode alterar ou remover item do carrinho de Tutor A
        $this->actingAs($this->tutorB, 'tutor')
            ->patch(route('portal.cart.update', $cartItemA->id), ['quantity' => 2])
            ->assertNotFound();

        $this->actingAs($this->tutorB, 'tutor')
            ->delete(route('portal.cart.remove', $cartItemA->id))
            ->assertNotFound();

        // Tutor A cria pedido; Tutor B não pode visualizar, consultar status nem cancelar
        $resA = $this->actingAs($this->tutorA, 'tutor')->post(route('portal.checkout.store'), [
            'branch_id' => $this->branch->id,
            'fulfillment_type' => 'pickup',
        ]);
        $resA->assertSessionHasNoErrors();
        $orderA = OnlineOrder::where('tutor_id', $this->tutorA->id)->firstOrFail();

        $this->actingAs($this->tutorB, 'tutor')->get(route('portal.orders.show', $orderA->id))->assertNotFound();
        $this->actingAs($this->tutorB, 'tutor')->getJson(route('portal.orders.status', $orderA->id))->assertNotFound();
        $this->actingAs($this->tutorB, 'tutor')->post(route('portal.orders.cancel', $orderA->id))->assertNotFound();
    }
}
