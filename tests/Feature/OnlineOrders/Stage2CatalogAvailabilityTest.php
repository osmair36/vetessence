<?php

namespace Tests\Feature\OnlineOrders;

use App\Livewire\ProductForm;
use App\Livewire\ServiceForm;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Stage2CatalogAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $branch = Branch::create(['name' => 'Unidade Centro', 'slug' => 'unidade-centro', 'is_active' => true]);
        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'super-admin', 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'branch_id' => $branch->id,
            'role_id' => $role->id,
            'is_active' => true,
            'can_login' => true,
        ]);
        $this->admin->assignRole('super-admin');
    }

    public function test_existing_products_and_services_default_available_online_to_false(): void
    {
        $product = Product::create([
            'name' => 'Ração Premium 10kg',
            'sale_price' => 189.90,
            'stock' => 12,
            'is_active' => true,
        ]);

        $service = Service::create([
            'name' => 'Banho e Tosa',
            'price' => 90.00,
            'duration' => 60,
            'is_active' => true,
        ]);

        $product->refresh();
        $service->refresh();

        $this->assertFalse($product->available_online);
        $this->assertFalse($service->available_online);
        $this->assertEquals(0, Product::availableOnline()->count());
        $this->assertEquals(0, Service::availableOnline()->count());
    }

    public function test_product_form_saves_and_updates_available_online_without_losing_existing_data(): void
    {
        $category = Category::create(['name' => 'Antiparasitários', 'type' => 'product']);

        $this->actingAs($this->admin);

        Livewire::test(ProductForm::class)
            ->set('name', 'Simparic 20-40kg')
            ->set('sku', 'SIMP-40')
            ->set('category_id', $category->id)
            ->set('sale_price', 149.90)
            ->set('stock', 8)
            ->set('available_online', true)
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::where('name', 'Simparic 20-40kg')->firstOrFail();
        $this->assertTrue($product->available_online);
        $this->assertEquals('SIMP-40', $product->sku);
        $this->assertEquals(8, $product->stock);
        $this->assertEquals(1, Product::availableOnline()->count());

        Livewire::test(ProductForm::class, ['id' => $product->id])
            ->assertSet('available_online', true)
            ->set('available_online', false)
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();
        $this->assertFalse($product->available_online);
        $this->assertEquals('SIMP-40', $product->sku);
        $this->assertEquals(8, $product->stock);
        $this->assertEquals(0, Product::availableOnline()->count());
    }

    public function test_service_form_saves_and_updates_available_online_and_respects_is_active(): void
    {
        $category = Category::create(['name' => 'Estética', 'type' => 'service']);

        $this->actingAs($this->admin);

        Livewire::test(ServiceForm::class)
            ->set('name', 'Banho Terapêutico')
            ->set('category_id', $category->id)
            ->set('price', 120.00)
            ->set('duration', 60)
            ->set('is_active', true)
            ->set('available_online', true)
            ->call('save')
            ->assertHasNoErrors();

        $service = Service::where('name', 'Banho Terapêutico')->firstOrFail();
        $this->assertTrue($service->available_online);
        $this->assertTrue($service->is_active);
        $this->assertEquals(1, Service::availableOnline()->count());

        // Desativando is_active remove do catálogo online sem excluir o serviço
        Livewire::test(ServiceForm::class, ['id' => $service->id])
            ->set('is_active', false)
            ->call('save')
            ->assertHasNoErrors();

        $service->refresh();
        $this->assertTrue($service->available_online);
        $this->assertFalse($service->is_active);
        $this->assertEquals(0, Service::availableOnline()->count());
        $this->assertDatabaseHas('services', ['id' => $service->id, 'name' => 'Banho Terapêutico']);
    }

    public function test_product_and_service_controllers_persist_available_online_flag(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('products.store'), [
            'name' => 'Coleira Antipulgas G',
            'sale_price' => 89.50,
            'stock' => 5,
            'available_online' => '1',
        ])->assertRedirect(route('products.index'));

        $product = Product::where('name', 'Coleira Antipulgas G')->firstOrFail();
        $this->assertTrue($product->available_online);

        $this->post(route('services.store'), [
            'name' => 'Consulta Dermatológica',
            'price' => 160.00,
            'duration' => 40,
            'is_active' => '1',
            'available_online' => '1',
        ])->assertRedirect(route('services.index'));

        $service = Service::where('name', 'Consulta Dermatológica')->firstOrFail();
        $this->assertTrue($service->available_online);

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('Online');

        $this->get(route('services.index'))
            ->assertOk()
            ->assertSee('Online');
    }

    public function test_editing_product_allows_updating_stock_logs_adjustment_and_makes_product_visible_in_whatsapp_catalog(): void
    {
        $this->actingAs($this->admin);

        // Produto cadastrado sem estoque inicial (0) e marcado para WhatsApp -> oculto até ter estoque > 0
        $product = Product::create([
            'name' => 'Bravecto 10-20kg',
            'sale_price' => 210.00,
            'stock' => 0,
            'is_active' => true,
            'available_online' => true,
        ]);

        $catalog = app(\App\Services\OnlineOrders\OnlineCatalogService::class);
        $this->assertCount(0, $catalog->getAvailableProducts());

        // Ao editar o produto, o campo stock carrega '0', permite digitar '15', registra StockMovement e libera no catálogo WhatsApp
        Livewire::test(ProductForm::class, ['id' => $product->id])
            ->assertSet('stock', '0')
            ->set('stock', 15)
            ->set('available_online', true)
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();
        $this->assertEquals(15, (int) $product->stock);
        $this->assertTrue($product->available_online);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity' => 15,
            'balance_after' => 15,
        ]);

        $visible = $catalog->getAvailableProducts();
        $this->assertCount(1, $visible);
        $this->assertEquals($product->id, $visible->first()['id']);
        $this->assertEquals(15, $visible->first()['available_stock']);

        // Na tela principal de produtos e no detalhe, exibe '15' (e jamais '15.0000' ou '150000')
        $this->assertSame('15', $product->formatted_stock);
        $this->get(route('products.index'))
            ->assertOk()
            ->assertDontSee('15.0000')
            ->assertSee('Bravecto 10-20kg');
        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertDontSee('15.0000');

        $decimalProd = Product::create(['name' => 'Xarope Fracionado', 'stock' => 2.5, 'is_active' => true]);
        $this->assertSame('2,5', $decimalProd->formatted_stock);
    }
}
