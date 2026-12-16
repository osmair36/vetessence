<?php

namespace Tests\Feature\Public;

use App\Models\Branch;
use App\Models\Category;
use App\Models\PortalCartItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\Tutor;
use App\Models\TutorLoginCode;
use App\Models\User;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicSiteAndStoreTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected Category $catNutrition;
    protected Category $catServices;
    protected Product $onlineProduct;
    protected Product $privateProduct;
    protected Service $onlineService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Clínica Amigo Bicho Matriz',
            'slug' => 'matriz',
            'address' => 'Av. Principal',
            'number' => '100',
            'neighborhood' => 'Centro',
            'city' => 'Assis Chateaubriand',
            'state' => 'PR',
            'phone' => '(44) 99910-2641',
            'is_active' => true,
            'is_main' => true,
        ]);

        $this->catNutrition = Category::create([
            'name' => 'Nutrição & Rações',
            'type' => 'product',
            'is_active' => true,
        ]);

        $this->catServices = Category::create([
            'name' => 'Banho & Tosa',
            'type' => 'service',
            'is_active' => true,
        ]);

        $this->onlineProduct = Product::create([
            'name' => 'Ração Natural Premium 10kg',
            'description' => 'Nutrição balanceada para cães adultos.',
            'category_id' => $this->catNutrition->id,
            'sku' => 'RAC-NAT-10',
            'cost_price' => 100.00,
            'sale_price' => 189.90,
            'stock' => 5,
            'stock_unit' => 'un',
            'is_active' => true,
            'available_online' => true,
        ]);

        $this->privateProduct = Product::create([
            'name' => 'Anestésico Uso Exclusivo Interno',
            'description' => 'Item restrito ao centro cirúrgico.',
            'category_id' => $this->catNutrition->id,
            'sku' => 'INT-REST-01',
            'cost_price' => 50.00,
            'sale_price' => 99.00,
            'stock' => 10,
            'stock_unit' => 'un',
            'is_active' => true,
            'available_online' => false,
        ]);

        $this->onlineService = Service::create([
            'name' => 'Banho Botânico Completo',
            'description' => 'Banho suave hipoalergênico.',
            'category_id' => $this->catServices->id,
            'price' => 95.00,
            'duration' => 60,
            'is_active' => true,
            'available_online' => true,
        ]);

        app(OnlineOrderConfigService::class)->save([
            'pickup_enabled' => true,
            'delivery_enabled' => true,
            'delivery_fee' => 15.00,
            'pickup_branch_ids' => [$this->branch->id],
            'delivery_branch_ids' => [$this->branch->id],
            'reservation_ttl_minutes' => 30,
            'business_hours_start' => '08:00',
            'business_hours_end' => '18:00',
            'slot_interval_minutes' => 60,
            'grooming_capacity' => 1,
        ]);
    }

    public function test_institutional_home_renders_real_clinic_data_and_hides_private_items(): void
    {
        User::factory()->create([
            'name' => 'Dra. Danieli Cristiane Martins Hafemann',
            'is_active' => true,
            'is_veterinarian' => true,
            'crmv' => '10554',
            'branch_id' => $this->branch->id,
        ]);

        User::factory()->create([
            'name' => 'Veterinário Inativo Oculto',
            'is_active' => false,
            'is_veterinarian' => true,
            'crmv' => '99999',
            'branch_id' => $this->branch->id,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Clínica Amigo Bicho Matriz')
            ->assertSee('Dra. Danieli Cristiane Martins Hafemann')
            ->assertSee('CRMV 10554')
            ->assertSee('Ração Natural Premium 10kg')
            ->assertSee('Banho Botânico Completo')
            ->assertSee(route('public.store.index'))
            ->assertSee(route('portal.login'))
            ->assertSee(route('login'))
            ->assertDontSee('Anestésico Uso Exclusivo Interno')
            ->assertDontSee('Veterinário Inativo Oculto');
    }

    public function test_public_store_catalog_filters_properly_and_blocks_non_online_product_detail(): void
    {
        $this->get(route('public.store.index'))
            ->assertOk()
            ->assertSee('Ração Natural Premium 10kg')
            ->assertSee('Banho Botânico Completo')
            ->assertDontSee('Anestésico Uso Exclusivo Interno');

        // Filtro por busca
        $this->get(route('public.store.index', ['q' => 'Banho']))
            ->assertOk()
            ->assertSee('Banho Botânico Completo')
            ->assertDontSee('Ração Natural Premium 10kg');

        // Filtro por categoria
        $this->get(route('public.store.index', ['categoria' => $this->catNutrition->id]))
            ->assertOk()
            ->assertSee('Ração Natural Premium 10kg')
            ->assertDontSee('Banho Botânico Completo');

        // Detalhe de produto online -> 200 OK
        $this->get(route('public.store.product', $this->onlineProduct->id))
            ->assertOk()
            ->assertSee('Ração Natural Premium 10kg')
            ->assertSee('189,90');

        // Produto não disponibilizado online -> 404 (nunca vaza catálogo interno)
        $this->get(route('public.store.product', $this->privateProduct->id))
            ->assertNotFound();
    }

    public function test_guest_cart_enforces_server_pricing_stock_and_merges_into_tutor_cart_after_otp_login(): void
    {
        // 1. Visitante tenta adulterar preço no POST -> servidor ignora e usa R$ 189,90
        $this->post(route('public.store.cart.add'), [
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
            'unit_price' => 0.01,
        ])->assertRedirect();

        // 2. Exceder estoque disponível (5 un., já tem 2 -> tentar +4 = 6) -> erro de validação
        $this->post(route('public.store.cart.add'), [
            'product_id' => $this->onlineProduct->id,
            'quantity' => 4,
        ])->assertSessionHasErrors('quantity');

        // 3. Visualização do carrinho de visitante calcula 2 x 189,90 = 379,80 + entrega 15,00 = 394,80 no servidor
        $this->get(route('public.store.cart', ['modalidade' => 'delivery']))
            ->assertOk()
            ->assertSee('Ração Natural Premium 10kg')
            ->assertSee('379,80')
            ->assertSee('15,00')
            ->assertSee('394,80');

        // 4. Finalizar como visitante -> redireciona para login OTP preservando carrinho + url.intended
        $this->post(route('public.store.cart.checkout'), ['modalidade' => 'delivery'])
            ->assertRedirect(route('portal.login'));

        // 5. Tutor completa login OTP WhatsApp -> carrinho visitante é mesclado em PortalCartItem e redireciona para /portal/cart!
        $tutor = Tutor::create([
            'name' => 'Carolina Teste OTP',
            'phone' => '(44) 99910-2641',
            'whatsapp_opt_in' => true,
        ]);

        TutorLoginCode::create([
            'tutor_id' => $tutor->id,
            'phone_hash' => hash('sha256', '5544999102641'),
            'code_hash' => Hash::make('654321'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        $verifyResp = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99910-2641',
            'code' => '654321',
        ]);

        $verifyResp->assertRedirect(route('portal.cart.index', ['modalidade' => 'delivery']));

        // Confirma mesclagem real no banco de dados (PortalCartItem) e limpeza da sessão visitante
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'item_type' => 'product',
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);
        $this->assertEmpty(session('public_store_cart', []));
    }

    public function test_authenticated_tutor_adds_directly_to_portal_cart_from_public_store(): void
    {
        $tutor = Tutor::create([
            'name' => 'Tutor Logado Loja',
            'phone' => '(44) 99922-1111',
            'whatsapp_opt_in' => true,
        ]);

        $this->actingAs($tutor, 'tutor')
            ->post(route('public.store.cart.add'), [
                'product_id' => $this->onlineProduct->id,
                'quantity' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(1, PortalCartItem::where('tutor_id', $tutor->id)->count());

        // Acessar /loja/carrinho autenticado leva direto ao carrinho oficial do Portal
        $this->actingAs($tutor, 'tutor')
            ->get(route('public.store.cart'))
            ->assertRedirect(route('portal.cart.index'));
    }
}
