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
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\OnlineOrders\OnlineOrderConfigService;
use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineReservationService;
use App\Services\Portal\PortalCartService;
use App\Services\Portal\TutorPortalAuditLogger;
use App\Services\Public\GuestCartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        // 1. Nova página inicial de tela única (cabeçalho 3D + banner + faixa 5 itens + rodapé)
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Medicina Veterinária')
            ->assertSee('Acolhimento')
            ->assertSee('Cuidado clínico de excelência para quem faz parte da sua família.')
            ->assertSee('Agendar Consulta')
            ->assertSee('Explorar Loja Virtual')
            ->assertSee('Seu pet')
            ->assertSee('Prontuário digital')
            ->assertSee('Acesso seguro')
            ->assertSee('Pagamento rápido e seguro')
            ->assertSee('Produtos e banho')
            ->assertSee('Atendimento')
            ->assertSee('Integrado')
            ->assertSee('Área da Equipe')
            ->assertSee('Medicina veterinária acolhedora e acompanhamento digital seguro para o bem-estar do seu pet.')
            ->assertSee('Autenticação de tutores exclusivamente por código OTP via WhatsApp')
            ->assertDontSee('farmácia confiável')
            ->assertSee(route('public.services'))
            ->assertSee(route('public.clinic'))
            ->assertSee(route('public.store.index'))
            ->assertSee(route('public.contact'))
            ->assertSee(route('portal.appointments.create'))
            ->assertSee(route('portal.login'))
            ->assertSee(route('pwa.install'))
            ->assertSee(route('login'))
            ->assertDontSee('Anestésico Uso Exclusivo Interno')
            ->assertDontSee('Veterinário Inativo Oculto')
            ->assertDontSee('id="public-back-btn"', false);

        // 2. Página dedicada Serviços preserva serviços clínicos e serviços online reais
        $this->get(route('public.services'))
            ->assertOk()
            ->assertSee('Clínica Geral &amp; Preventiva', false)
            ->assertSee('Vacinação &amp; Imunização', false)
            ->assertSee('Exames &amp; Laudos em PDF', false)
            ->assertSee('Banho &amp; Tosa Botânico', false)
            ->assertSee('Banho Botânico Completo')
            ->assertSee('id="public-back-btn"', false)
            ->assertDontSee('farmácia confiável')
            ->assertDontSee('Anestésico Uso Exclusivo Interno');

        // 3. Página dedicada A Clínica preserva corpo clínico real com CRMV e oculta inativos
        $this->get(route('public.clinic'))
            ->assertOk()
            ->assertSee('Dra. Danieli Cristiane Martins Hafemann')
            ->assertSee('CRMV 10554')
            ->assertSee('id="public-back-btn"', false)
            ->assertDontSee('farmácia confiável')
            ->assertDontSee('Veterinário Inativo Oculto');

        // 4. Página dedicada Contato preserva unidade real e agendamento integrado pelo Portal
        $this->get(route('public.contact'))
            ->assertOk()
            ->assertSee('Clínica Amigo Bicho Matriz')
            ->assertSee('(44) 99910-2641')
            ->assertSee(route('portal.appointments.create'))
            ->assertSee(route('online-store.identify'))
            ->assertSee('id="public-back-btn"', false)
            ->assertDontSee('farmácia confiável');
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

    // -------------------------------------------------------------------------
    // Mesclagem segura do Carrinho de Visitante (7 cenários obrigatórios)
    // -------------------------------------------------------------------------

    protected function createSecondOnlineProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Shampoo Botânico Suave 500ml',
            'description' => 'Higiene hipoalergênica para cães e gatos.',
            'category_id' => $this->catNutrition->id,
            'sku' => 'SHP-BOT-500',
            'cost_price' => 30.00,
            'sale_price' => 64.50,
            'stock' => 4,
            'stock_unit' => 'un',
            'is_active' => true,
            'available_online' => true,
        ], $overrides));
    }

    protected function createTutorWithOtp(string $phone = '(44) 99910-2641', string $digits = '5544999102641', string $code = '654321'): Tutor
    {
        $tutor = Tutor::create([
            'name' => 'Tutor Teste ' . substr($digits, -4),
            'phone' => $phone,
            'whatsapp_opt_in' => true,
        ]);

        TutorLoginCode::create([
            'tutor_id' => $tutor->id,
            'phone_hash' => hash('sha256', $digits),
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        return $tutor;
    }

    protected function makeSessionRequest(array $sessionData = []): Request
    {
        $request = Request::create('/loja/carrinho', 'GET');
        $store = $this->app['session']->driver();
        $store->start();
        foreach ($sessionData as $k => $v) {
            $store->put($k, $v);
        }
        $request->setLaravelSession($store);

        return $request;
    }

    public function test_guest_cart_merge_transfers_all_valid_items_and_clears_guest_session(): void
    {
        $secondProduct = $this->createSecondOnlineProduct();
        $tutor = $this->createTutorWithOtp('(44) 99931-1001', '5544999311001');

        $service = app(GuestCartService::class);
        $request = $this->makeSessionRequest();
        $service->addProduct($request, $this->onlineProduct->id, 2);
        $service->addProduct($request, $secondProduct->id, 1);

        $result = $service->mergeIntoTutorCart($request, $tutor);

        $this->assertSame('completed', $result['status']);
        $this->assertFalse($result['interrupted']);
        $this->assertSame(2, $result['merged']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(0, $result['already_merged']);
        $this->assertSame(0, $result['remaining_count']);
        $this->assertCount(2, $result['merged_items']);
        $this->assertEmpty($result['rejected_items']);
        $this->assertEmpty($service->rawItems($request));
        $this->assertSame(2, DB::table('guest_cart_merge_claims')->where('tutor_id', $tutor->id)->count());

        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $secondProduct->id,
            'quantity' => 1,
        ]);
    }

    public function test_guest_cart_merge_keeps_unavailable_product_with_reason_without_silent_loss(): void
    {
        $tutor = $this->createTutorWithOtp('(44) 99931-1002', '5544999311002');
        $service = app(GuestCartService::class);
        $request = $this->makeSessionRequest();

        $service->addProduct($request, $this->onlineProduct->id, 1);

        // Produto fica indisponível online antes da mesclagem
        $this->onlineProduct->update(['available_online' => false]);

        $result = $service->mergeIntoTutorCart($request, $tutor);

        $this->assertSame(0, $result['merged']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['remaining_count']);
        $this->assertCount(1, $result['rejected_items']);
        $this->assertSame($this->onlineProduct->id, $result['rejected_items'][0]['product_id']);
        $this->assertStringContainsString('disponível', $result['rejected_items'][0]['reason']);

        // Item rejeitado NÃO desaparece silenciosamente da sessão visitante
        $remaining = $service->rawItems($request);
        $this->assertCount(1, $remaining);
        $this->assertArrayHasKey($service->itemKey($this->onlineProduct->id, 'unit'), $remaining);
        $this->assertSame(0, PortalCartItem::where('tutor_id', $tutor->id)->count());
    }

    public function test_guest_cart_merge_keeps_item_with_insufficient_stock_and_preserves_existing_authenticated_cart(): void
    {
        $tutor = $this->createTutorWithOtp('(44) 99931-1003', '5544999311003');
        $portalCart = app(PortalCartService::class);
        $service = app(GuestCartService::class);

        // Tutor já possui 3 unidades no carrinho autenticado (estoque total = 5)
        $portalCart->addProduct($tutor, $this->onlineProduct->id, 3);

        // Visitante adiciona 3 unidades (3 + 3 = 6 > 5 disponível)
        $request = $this->makeSessionRequest();
        $service->addProduct($request, $this->onlineProduct->id, 3);

        $result = $service->mergeIntoTutorCart($request, $tutor);

        $this->assertSame(0, $result['merged']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['remaining_count']);
        $this->assertStringContainsString('estoque', mb_strtolower($result['rejected_items'][0]['reason']));

        // Carrinho autenticado existente permanece íntegro em 3 unidades (sem corromper nem duplicar)
        $this->assertSame(1, PortalCartItem::where('tutor_id', $tutor->id)->count());
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 3,
        ]);
        // Item rejeitado permanece identificável na sessão visitante
        $this->assertCount(1, $service->rawItems($request));
    }

    public function test_guest_cart_merge_revalidates_changed_price_on_server_and_rejects_zero_price(): void
    {
        $secondProduct = $this->createSecondOnlineProduct(['sale_price' => 80.00]);
        $tutor = $this->createTutorWithOtp('(44) 99931-1004', '5544999311004');
        $service = app(GuestCartService::class);
        $request = $this->makeSessionRequest();

        $service->addProduct($request, $this->onlineProduct->id, 2);
        $service->addProduct($request, $secondProduct->id, 1);

        // Preço do produto 1 aumenta no servidor (189.90 -> 219.90); produto 2 fica sem preço (0.00)
        $this->onlineProduct->update(['sale_price' => 219.90]);
        $secondProduct->update(['sale_price' => 0.00]);

        $result = $service->mergeIntoTutorCart($request, $tutor);

        $this->assertSame(1, $result['merged']);
        $this->assertSame(1, $result['skipped']);
        $this->assertTrue($result['merged_items'][0]['price_changed']);
        $this->assertSame(189.90, $result['merged_items'][0]['previous_unit_price']);
        $this->assertSame(219.90, $result['merged_items'][0]['current_unit_price']);

        // Resumo no Portal usa exclusivamente o preço recalculado no servidor (2 x 219.90 = 439.80)
        $summary = app(PortalCartService::class)->summarize($tutor);
        $this->assertSame(439.80, $summary['subtotal']);

        // Produto com preço zerado foi rejeitado e preservado na sessão com motivo claro
        $this->assertSame($secondProduct->id, $result['rejected_items'][0]['product_id']);
        $this->assertStringContainsString('preço', mb_strtolower($result['rejected_items'][0]['reason']));
        $this->assertCount(1, $service->rawItems($request));
    }

    public function test_guest_cart_merge_partial_failure_transfers_valid_items_and_retains_rejected_with_feedback_after_otp(): void
    {
        $secondProduct = $this->createSecondOnlineProduct();
        $tutor = $this->createTutorWithOtp('(44) 99931-1005', '5544999311005', '778899');

        // Visitante adiciona dois produtos válidos
        $this->post(route('public.store.cart.add'), [
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ])->assertRedirect();

        $this->post(route('public.store.cart.add'), [
            'product_id' => $secondProduct->id,
            'quantity' => 3,
        ])->assertRedirect();

        // Estoque do segundo produto cai para 1 antes do login OTP
        $secondProduct->update(['stock' => 1]);

        // Visitante inicia checkout -> redireciona para login OTP com url.intended=/portal/carrinho
        $this->post(route('public.store.cart.checkout'), ['modalidade' => 'pickup'])
            ->assertRedirect(route('public.store.cart', ['modalidade' => 'pickup']))
            ->assertSessionHasErrors('cart');

        // Mesmo entrando diretamente pelo login OTP após falha parcial de estoque:
        $resp = $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99931-1005',
            'code' => '778899',
        ]);

        $resp->assertRedirect(route('portal.dashboard'))
            ->assertSessionHas('status')
            ->assertSessionHasErrors('guest_cart_0');

        // Produto válido foi transferido para o carrinho autenticado
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);

        // Produto rejeitado NÃO foi adicionado ao carrinho autenticado e permanece na sessão visitante (sem apagar o restante!)
        $this->assertDatabaseMissing('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $secondProduct->id,
        ]);
        $remaining = session(GuestCartService::SESSION_KEY, []);
        $this->assertCount(1, $remaining);
        $this->assertArrayHasKey("p-{$secondProduct->id}-unit", $remaining);
        $this->assertArrayNotHasKey("p-{$this->onlineProduct->id}-unit", $remaining);
    }

    public function test_guest_cart_merge_repetition_does_not_duplicate_transferred_products(): void
    {
        $secondProduct = $this->createSecondOnlineProduct();
        $tutor = $this->createTutorWithOtp('(44) 99931-1006', '5544999311006');
        $service = app(GuestCartService::class);
        $request = $this->makeSessionRequest();

        $service->addProduct($request, $this->onlineProduct->id, 2);
        $service->addProduct($request, $secondProduct->id, 2);

        // Segundo produto indisponível na 1ª tentativa (falha parcial)
        $secondProduct->update(['available_online' => false]);

        $first = $service->mergeIntoTutorCart($request, $tutor);
        $this->assertSame(1, $first['merged']);
        $this->assertSame(1, $first['skipped']);

        // 2ª chamada repetida NÃO duplica o produto já transferido (permanece qty=2, 1 linha)
        $second = $service->mergeIntoTutorCart($request, $tutor);
        $this->assertSame(0, $second['merged']);
        $this->assertSame(1, $second['skipped']);

        $this->assertSame(1, PortalCartItem::where('tutor_id', $tutor->id)->count());
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);
    }

    public function test_guest_cart_merge_handles_empty_guest_cart_safely(): void
    {
        $tutor = $this->createTutorWithOtp('(44) 99931-1007', '5544999311007');
        $service = app(GuestCartService::class);
        $request = $this->makeSessionRequest();

        $result = $service->mergeIntoTutorCart($request, $tutor);

        $this->assertSame([
            'status' => 'empty',
            'interrupted' => false,
            'interrupted_reason' => null,
            'merged' => 0,
            'skipped' => 0,
            'already_merged' => 0,
            'merged_items' => [],
            'rejected_items' => [],
            'already_merged_items' => [],
            'remaining_count' => 0,
        ], $result);
        $this->assertSame(0, PortalCartItem::where('tutor_id', $tutor->id)->count());
    }

    public function test_guest_cart_merge_keeps_expired_product_with_reason_without_silent_loss(): void
    {
        $tutor = $this->createTutorWithOtp('(44) 99931-1008', '5544999311008');
        $service = app(GuestCartService::class);
        $request = $this->makeSessionRequest();

        $service->addProduct($request, $this->onlineProduct->id, 1);

        // Produto vence antes da mesclagem
        $this->onlineProduct->update(['expiration_date' => now()->subDay()->toDateString()]);

        $result = $service->mergeIntoTutorCart($request, $tutor);

        $this->assertSame('rejected', $result['status']);
        $this->assertFalse($result['interrupted']);
        $this->assertSame(0, $result['merged']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['remaining_count']);
        $this->assertStringContainsString('indisponível', mb_strtolower($result['rejected_items'][0]['reason']));
        $this->assertCount(1, $service->rawItems($request));
        $this->assertSame(0, PortalCartItem::where('tutor_id', $tutor->id)->count());
        $this->assertSame(0, DB::table('guest_cart_merge_claims')->where('tutor_id', $tutor->id)->count());
    }

    public function test_guest_cart_merge_combines_with_existing_authenticated_cart_product_without_duplicating_rows_or_on_replay(): void
    {
        $tutor = $this->createTutorWithOtp('(44) 99931-1009', '5544999311009');
        $portalCart = app(PortalCartService::class);
        $service = app(GuestCartService::class);

        // Carrinho autenticado já contém 2 unidades do mesmo produto (estoque = 5)
        $portalCart->addProduct($tutor, $this->onlineProduct->id, 2);

        // Visitante adiciona +1 unidade do mesmo produto
        $request = $this->makeSessionRequest();
        $service->addProduct($request, $this->onlineProduct->id, 1);
        $staleSnapshot = $service->rawItems($request);

        // 1ª mesclagem soma 2 + 1 = 3 na MESMA linha (sem duplicar registros)
        $first = $service->mergeIntoTutorCart($request, $tutor);
        $this->assertSame('completed', $first['status']);
        $this->assertSame(1, $first['merged']);
        $this->assertEmpty($service->rawItems($request));

        $this->assertSame(1, PortalCartItem::where('tutor_id', $tutor->id)->count());
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 3,
        ]);

        // Reenvio / falha na limpeza de sessão com o mesmo snapshot -> idempotente (mantém 3, não vira 4!)
        $replayRequest = $this->makeSessionRequest([GuestCartService::SESSION_KEY => $staleSnapshot]);
        $replay = $service->mergeIntoTutorCart($replayRequest, $tutor);

        $this->assertSame('already_merged', $replay['status']);
        $this->assertSame(0, $replay['merged']);
        $this->assertSame(1, $replay['already_merged']);
        $this->assertSame(0, $replay['remaining_count']);
        $this->assertEmpty($service->rawItems($replayRequest));
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 3,
        ]);
    }

    public function test_guest_cart_merge_rolls_back_atomically_on_unexpected_failure_after_first_item_and_retry_transfers_without_duplication(): void
    {
        $secondProduct = $this->createSecondOnlineProduct();
        $tutor = $this->createTutorWithOtp('(44) 99931-1010', '5544999311010');

        // Subclasse do PortalCartService real que grava o 1º item no banco e dispara falha inesperada no 2º item na 1ª execução
        $failOnSecond = true;
        $flakyPortalCart = new class(
            app(OnlineCatalogService::class),
            app(\App\Services\OnlineOrders\OnlineOrderService::class),
            app(OnlineOrderConfigService::class),
            app(OnlineReservationService::class),
            app(OnlineOrderNotificationService::class),
            app(TutorPortalAuditLogger::class),
            $secondProduct->id,
            $failOnSecond
        ) extends PortalCartService {
            public int $firstItemRealWrites = 0;

            public function __construct(
                OnlineCatalogService $catalog,
                \App\Services\OnlineOrders\OnlineOrderService $orderService,
                OnlineOrderConfigService $config,
                OnlineReservationService $reservations,
                OnlineOrderNotificationService $notifier,
                TutorPortalAuditLogger $audit,
                private int $failingProductId,
                public bool &$shouldFail
            ) {
                parent::__construct($catalog, $orderService, $config, $reservations, $notifier, $audit);
            }

            public function addProduct(Tutor $tutor, int $productId, float $quantity = 1.0, string $pricingMode = 'unit'): PortalCartItem
            {
                if ($this->shouldFail && $productId === $this->failingProductId) {
                    throw new \RuntimeException('Falha inesperada simulada após transferência do primeiro item.');
                }

                $item = parent::addProduct($tutor, $productId, $quantity, $pricingMode);
                if ($productId !== $this->failingProductId) {
                    $this->firstItemRealWrites++;
                }

                return $item;
            }
        };

        $guestCart = new GuestCartService(
            app(OnlineCatalogService::class),
            app(OnlineOrderConfigService::class),
            app(OnlineReservationService::class),
            app(OnlineOrderNotificationService::class),
            $flakyPortalCart
        );

        $request = $this->makeSessionRequest();
        $guestCart->addProduct($request, $this->onlineProduct->id, 2);
        $guestCart->addProduct($request, $secondProduct->id, 1);

        // 1ª tentativa: 1º item executa gravação real, 2º item lança RuntimeException inesperada
        $firstAttempt = $guestCart->mergeIntoTutorCart($request, $tutor);

        $this->assertSame(1, $flakyPortalCart->firstItemRealWrites, '1º item deve ter sido efetivamente executado antes da falha no 2º.');
        $this->assertSame('interrupted', $firstAttempt['status']);
        $this->assertTrue($firstAttempt['interrupted']);
        $this->assertNotNull($firstAttempt['interrupted_reason']);
        $this->assertSame(0, $firstAttempt['merged']);
        $this->assertSame(2, $firstAttempt['remaining_count']);

        // Feedback ao tutor informa claramente que a transferência foi interrompida e os itens preservados
        $feedback = $guestCart->formatMergeFeedback($firstAttempt);
        $this->assertArrayHasKey('guest_cart_interrupted', $feedback['errors']);

        // Rollback atômico: NENHUM item e NENHUM claim permaneceram gravados no banco
        $this->assertSame(0, PortalCartItem::where('tutor_id', $tutor->id)->count());
        $this->assertSame(0, DB::table('guest_cart_merge_claims')->where('tutor_id', $tutor->id)->count());

        // Sessão do visitante manteve os 2 itens intactos (zero perda silenciosa)
        $this->assertCount(2, $guestCart->rawItems($request));

        // 2ª tentativa (retentativa após estabilização da falha): ambos transferidos SEM duplicação!
        $failOnSecond = false;
        $retryAttempt = $guestCart->mergeIntoTutorCart($request, $tutor);

        $this->assertSame('completed', $retryAttempt['status']);
        $this->assertFalse($retryAttempt['interrupted']);
        $this->assertSame(2, $retryAttempt['merged']);
        $this->assertSame(0, $retryAttempt['skipped']);
        $this->assertSame(0, $retryAttempt['remaining_count']);
        $this->assertEmpty($guestCart->rawItems($request));

        // Quantidades exatas no banco (2 e 1, jamais duplicadas!)
        $this->assertSame(2, PortalCartItem::where('tutor_id', $tutor->id)->count());
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $secondProduct->id,
            'quantity' => 1,
        ]);
        $this->assertSame(2, DB::table('guest_cart_merge_claims')->where('tutor_id', $tutor->id)->count());
    }

    public function test_guest_cart_merge_idempotency_prevents_duplication_across_repeated_requests_even_if_session_was_not_persisted(): void
    {
        $secondProduct = $this->createSecondOnlineProduct();
        $tutor = $this->createTutorWithOtp('(44) 99931-1011', '5544999311011');
        $service = app(GuestCartService::class);

        $requestA = $this->makeSessionRequest();
        $service->addProduct($requestA, $this->onlineProduct->id, 2);
        $service->addProduct($requestA, $secondProduct->id, 1);

        // Snapshot idêntico ao que uma requisição concorrente ou falha pós-commit de sessão enviaria
        $duplicatedSessionSnapshot = $service->rawItems($requestA);

        // Requisição 1 transfere normalmente e grava claims no banco
        $r1 = $service->mergeIntoTutorCart($requestA, $tutor);
        $this->assertSame('completed', $r1['status']);
        $this->assertSame(2, $r1['merged']);

        // Requisição 2 chega com o mesmo payload de sessão (simulando concorrência / perda de flush de sessão)
        $requestB = $this->makeSessionRequest([GuestCartService::SESSION_KEY => $duplicatedSessionSnapshot]);
        $r2 = $service->mergeIntoTutorCart($requestB, $tutor);

        $this->assertSame('already_merged', $r2['status']);
        $this->assertSame(0, $r2['merged']);
        $this->assertSame(2, $r2['already_merged']);
        $this->assertSame(0, $r2['skipped']);
        $this->assertEmpty($service->rawItems($requestB));

        // Banco permanece exatamente com qty 2 e qty 1 (zero duplicação!)
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $this->onlineProduct->id,
            'quantity' => 2,
        ]);
        $this->assertDatabaseHas('portal_cart_items', [
            'tutor_id' => $tutor->id,
            'product_id' => $secondProduct->id,
            'quantity' => 1,
        ]);
    }

    // -------------------------------------------------------------------------
    // Preservação segura do destino de agendamento e proteção contra Open Redirect
    // -------------------------------------------------------------------------

    public function test_guest_clicking_schedule_appointment_preserves_destination_across_otp_login(): void
    {
        $this->createTutorWithOtp('(44) 99941-2001', '5544999412001', '112233');

        // 1. Visitante clica em "Agendar Consulta" (/portal/appointments/create) -> guard redireciona para login OTP
        $this->get(route('portal.appointments.create'))
            ->assertRedirect(route('portal.login'));

        // 2. Após autenticar via OTP, tutor chega diretamente à tela de agendamento (não se perde no dashboard)
        $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99941-2001',
            'code' => '112233',
        ])->assertRedirect(route('portal.appointments.create'));
    }

    public function test_authenticated_tutor_accesses_schedule_appointment_directly_and_respects_safe_destino(): void
    {
        $tutor = $this->createTutorWithOtp('(44) 99941-2002', '5544999412002');

        // Acesso direto autenticado -> 200 OK
        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.appointments.create'))
            ->assertOk();

        // Acesso à tela de login com destino legítimo já autenticado -> direciona ao agendamento
        $this->actingAs($tutor, 'tutor')
            ->get(route('portal.login', ['destino' => '/portal/appointments/create']))
            ->assertRedirect(route('portal.appointments.create'));
    }

    public function test_invalid_portal_destination_falls_back_safely_to_dashboard(): void
    {
        $this->createTutorWithOtp('(44) 99941-2003', '5544999412003', '223344');

        // Destinos inválidos: rota inexistente, área administrativa (/dashboard) e logout
        foreach (['/portal/rota-que-nao-existe', '/dashboard', '/users', '/portal/logout', '/portal/login'] as $badDest) {
            $this->get(route('portal.login', ['destino' => $badDest]))->assertOk();
            $this->assertNull(session('url.intended'), "Destino inválido não deve ser gravado: {$badDest}");
        }

        // Mesmo após tentativas inválidas, OTP conclui com segurança no dashboard do Portal
        $this->post(route('portal.login.verify'), [
            'phone' => '(44) 99941-2003',
            'code' => '223344',
        ])->assertRedirect(route('portal.dashboard'));
    }

    public function test_external_open_redirect_attempts_are_blocked_before_and_after_otp_login(): void
    {
        $this->createTutorWithOtp('(44) 99941-2004', '5544999412004', '334455');

        $maliciousTargets = [
            'https://evil.example/phishing',
            'http://attacker.test/portal/appointments/create',
            '//evil.example/portal/appointments/create',
            'javascript:alert(1)',
            '/portal/appointments/create/../../dashboard',
            "https://evil.example\r\nSet-Cookie: x=1",
        ];

        foreach ($maliciousTargets as $target) {
            $this->get(route('portal.login', ['destino' => $target]))->assertOk();
            $this->assertNull(session('url.intended'), "Open redirect deve ser bloqueado: {$target}");
        }

        // Defesa em profundidade: mesmo se `url.intended` na sessão for adulterado externamente, verify() bloqueia
        $this->withSession(['url.intended' => 'https://evil.example/steal'])
            ->post(route('portal.login.verify'), [
                'phone' => '(44) 99941-2004',
                'code' => '334455',
            ])
            ->assertRedirect(route('portal.dashboard'));
    }

    public function test_public_health_and_service_links_preserve_intended_destination_across_otp_login(): void
    {
        $destinations = [
            ['phone' => '(44) 99941-2005', 'digits' => '5544999412005', 'code' => '445566', 'url' => route('portal.vaccinations.index')],
            ['phone' => '(44) 99941-2006', 'digits' => '5544999412006', 'code' => '556677', 'url' => route('portal.exams.index')],
            ['phone' => '(44) 99941-2007', 'digits' => '5544999412007', 'code' => '667788', 'url' => route('portal.store.index', ['aba' => 'servicos'])],
        ];

        foreach ($destinations as $case) {
            $this->createTutorWithOtp($case['phone'], $case['digits'], $case['code']);

            // Visitante acessa rota protegida diretamente -> guard guarda url.intended e envia ao login OTP
            $this->get($case['url'])->assertRedirect(route('portal.login'));

            // Após OTP, redireciona para o destino original exato
            $this->post(route('portal.login.verify'), [
                'phone' => $case['phone'],
                'code' => $case['code'],
            ])->assertRedirect($case['url']);

            // Encerra sessão do tutor antes da próxima iteração
            $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        }
    }
}
