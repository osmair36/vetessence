<?php

namespace Tests\Feature\Pricing;

use App\Livewire\ServiceForm;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CommercialPromotion;
use App\Models\Convenio;
use App\Models\ConvenioCoverageRule;
use App\Models\ConvenioSubscription;
use App\Models\CustomerGroup;
use App\Models\DiscountAuthorization;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Pet;
use App\Models\PriceHistory;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\ServicePriceTier;
use App\Models\Tutor;
use App\Models\User;
use App\Services\ConvenioService;
use App\Services\OnlineOrders\OnlineCatalogService;
use App\Services\Pricing\BulkPriceAdjustmentService;
use App\Services\Pricing\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CommercialPricingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private User $adminA;
    private User $tier1User;
    private User $tier2User;
    private User $branchBUser;
    private User $noAccessUser;
    private Category $catFood;
    private Category $catToys;
    private Product $productFood;
    private Product $productToy;
    private Service $serviceBath;
    private Tutor $tutorVip;
    private Pet $petDogLarge;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->branchA = Branch::create(['name' => 'Unidade Centro', 'slug' => 'unidade-centro', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Unidade Sul', 'slug' => 'unidade-sul', 'is_active' => true]);

        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador', 'guard_name' => 'web']);
        $tier1Role = Role::firstOrCreate(['slug' => 'receptionist'], ['name' => 'Recepção', 'guard_name' => 'web']);
        $tier2Role = Role::firstOrCreate(['slug' => 'supervisor'], ['name' => 'Supervisor', 'guard_name' => 'web']);
        $techRole = Role::firstOrCreate(['slug' => 'tecnico'], ['name' => 'Técnico', 'guard_name' => 'web']);

        $allPerms = [
            'pdv.access', 'pdv.discount', 'pdv.cancel', 'pdv.refund',
            'pricing.view', 'pricing.manage', 'pricing.bulk-adjust',
            'pricing.discount.tier1', 'pricing.discount.tier2', 'pricing.discount.unlimited',
        ];
        foreach ($allPerms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $spatieAdmin = SpatieRole::find($adminRole->id);
        $spatieTier1 = SpatieRole::find($tier1Role->id);
        $spatieTier2 = SpatieRole::find($tier2Role->id);

        $spatieAdmin->syncPermissions($allPerms);
        $spatieTier1->syncPermissions(['pdv.access', 'pdv.discount', 'pricing.view', 'pricing.discount.tier1']);
        $spatieTier2->syncPermissions(['pdv.access', 'pdv.discount', 'pricing.view', 'pricing.manage', 'pricing.discount.tier2']);

        $this->adminA = User::factory()->create(['role_id' => $adminRole->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);
        $this->adminA->assignRole($spatieAdmin);

        $this->tier1User = User::factory()->create(['role_id' => $tier1Role->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);
        $this->tier1User->assignRole($spatieTier1);

        $this->tier2User = User::factory()->create(['role_id' => $tier2Role->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);
        $this->tier2User->assignRole($spatieTier2);

        $this->branchBUser = User::factory()->create(['role_id' => $tier2Role->id, 'branch_id' => $this->branchB->id, 'is_active' => true]);
        $this->branchBUser->assignRole($spatieTier2);

        $this->noAccessUser = User::factory()->create(['role_id' => $techRole->id, 'branch_id' => $this->branchA->id, 'is_active' => true]);

        $this->catFood = Category::create(['name' => 'Rações', 'type' => 'product', 'is_active' => true]);
        $this->catToys = Category::create(['name' => 'Brinquedos', 'type' => 'product', 'is_active' => true]);

        $this->productFood = Product::create([
            'name' => 'Ração Super Premium 15kg',
            'sku' => 'SUP-15',
            'category_id' => $this->catFood->id,
            'cost_price' => 100.00,
            'sale_price' => 200.00,
            'stock' => 30,
            'min_stock' => 2,
            'stock_unit' => 'un',
            'is_active' => true,
            'available_online' => true,
        ]);

        $this->productToy = Product::create([
            'name' => 'Bola Resistente',
            'sku' => 'TOY-01',
            'category_id' => $this->catToys->id,
            'cost_price' => 20.00,
            'sale_price' => 50.00,
            'stock' => 25,
            'min_stock' => 2,
            'stock_unit' => 'un',
            'is_active' => true,
            'available_online' => true,
        ]);

        $this->serviceBath = Service::create([
            'name' => 'Banho e Tosa',
            'price' => 80.00,
            'duration' => 60,
            'is_active' => true,
            'available_online' => true,
        ]);

        ServicePriceTier::create([
            'service_id' => $this->serviceBath->id,
            'species' => 'dog',
            'size' => 'large',
            'price' => 120.00,
        ]);

        $this->tutorVip = Tutor::create([
            'name' => 'Juliana VIP',
            'phone' => '(44) 99988-7766',
            'created_at_branch_id' => $this->branchA->id,
        ]);

        $this->petDogLarge = Pet::create(['name' => 'Apolo', 'species' => 'dog', 'size' => 'large', 'is_active' => true]);
        $this->tutorVip->pets()->attach($this->petDogLarge->id, ['is_primary' => true]);
    }

    public function test_pricing_precedence_expiration_blocking_and_cross_channel_consistency(): void
    {
        $pricing = app(PricingService::class);
        $onlineCatalog = app(OnlineCatalogService::class);

        // 1. Preço base sem regras: produto R$ 200, serviço para dog/large R$ 120 (ServicePriceTier)
        $baseProd = $pricing->resolveProductPrice($this->productFood, 1, ['channel' => 'pdv', 'branch_id' => $this->branchA->id]);
        $this->assertEquals(200.00, $baseProd['unit_price']);

        $baseSrv = $pricing->resolveServicePrice($this->serviceBath, 1, ['channel' => 'pdv', 'pet' => $this->petDogLarge]);
        $this->assertEquals(120.00, $baseSrv['unit_price']);
        $this->assertSame('tier:dog:large', $baseSrv['pricing_rule_source']);

        // 2. Tabela expirada DEVE ser ignorada
        $expiredTable = PriceTable::create([
            'name' => 'Tabela Expirada',
            'scope' => PriceTable::SCOPE_GENERAL,
            'channel' => 'all',
            'starts_at' => now()->subDays(30),
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);
        PriceTableItem::create([
            'price_table_id' => $expiredTable->id,
            'item_type' => 'product',
            'product_id' => $this->productFood->id,
            'price' => 50.00,
            'is_active' => true,
        ]);
        $afterExpired = $pricing->resolveProductPrice($this->productFood, 1, ['channel' => 'pdv', 'branch_id' => $this->branchA->id]);
        $this->assertEquals(200.00, $afterExpired['unit_price']);

        // 3. Tabela Geral (R$ 190) vs Tabela de Filial (R$ 180) vs Tabela de Grupo VIP (R$ 170)
        $genTable = PriceTable::create(['name' => 'Tabela Geral', 'scope' => 'general', 'channel' => 'all', 'is_active' => true]);
        PriceTableItem::create(['price_table_id' => $genTable->id, 'item_type' => 'product', 'product_id' => $this->productFood->id, 'price' => 190.00, 'is_active' => true]);

        $branchTable = PriceTable::create(['name' => 'Tabela Centro', 'scope' => 'branch', 'branch_id' => $this->branchA->id, 'channel' => 'all', 'is_active' => true]);
        PriceTableItem::create(['price_table_id' => $branchTable->id, 'item_type' => 'product', 'product_id' => $this->productFood->id, 'price' => 180.00, 'is_active' => true]);

        $vipGroup = CustomerGroup::create(['name' => 'VIP', 'default_discount_percent' => 0, 'is_active' => true]);
        $vipGroup->tutors()->attach($this->tutorVip->id);

        $vipTable = PriceTable::create(['name' => 'Tabela VIP', 'scope' => 'customer_group', 'customer_group_id' => $vipGroup->id, 'channel' => 'all', 'is_active' => true]);
        PriceTableItem::create(['price_table_id' => $vipTable->id, 'item_type' => 'product', 'product_id' => $this->productFood->id, 'price' => 170.00, 'is_active' => true]);

        // Filial B sem grupo recebe Tabela Geral (R$ 190)
        $resB = $pricing->resolveProductPrice($this->productFood, 1, ['channel' => 'pdv', 'branch_id' => $this->branchB->id]);
        $this->assertEquals(190.00, $resB['unit_price']);
        $this->assertSame('price_table:Tabela Geral', $resB['pricing_rule_source']);

        // Filial A sem grupo recebe Tabela Centro (R$ 180)
        $resA = $pricing->resolveProductPrice($this->productFood, 1, ['channel' => 'pdv', 'branch_id' => $this->branchA->id]);
        $this->assertEquals(180.00, $resA['unit_price']);
        $this->assertSame('price_table:Tabela Centro', $resA['pricing_rule_source']);

        // Tutor VIP recebe Tabela VIP (R$ 170) tanto no PDV quanto no OnlineCatalogService (Loja Pública/Portal)!
        $resVipPdv = $pricing->resolveProductPrice($this->productFood, 1, ['channel' => 'pdv', 'branch_id' => $this->branchA->id, 'tutor' => $this->tutorVip]);
        $resVipOnline = $onlineCatalog->resolveProductPricing($this->productFood, 1, 'unit', $this->tutorVip, null, $this->branchA->id);
        $this->assertEquals(170.00, $resVipPdv['unit_price']);
        $this->assertEquals(170.00, $resVipOnline['unit_price']);

        // Checkout no PDV fatura exatamente R$ 170,00 gravando pricing_rule_source
        $this->actingAs($this->adminA);
        $checkout = $this->postJson(route('pdv.checkout'), [
            'tutor_id' => $this->tutorVip->id,
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1, 'price' => 1.00]], // tampering ignorado
            'payments' => [['method' => 'pix', 'amount' => 170.00, 'confirmed' => true]],
        ])->assertOk()->assertJsonPath('total', '170,00');

        $inv = Invoice::withoutBranch()->with('items')->findOrFail($checkout->json('invoice_id'));
        $this->assertEquals(170.00, (float) $inv->total);
        $this->assertSame('price_table:Tabela VIP', $inv->items->first()->pricing_rule_source);
    }

    public function test_non_stackable_promotions_block_incompatible_stacking_and_support_quantity_and_category(): void
    {
        $pricing = app(PricingService::class);

        // Grupo VIP com 5% de desconto padrão
        $vipGroup = CustomerGroup::create(['name' => 'VIP 5%', 'default_discount_percent' => 5.00, 'is_active' => true]);
        $vipGroup->tutors()->attach($this->tutorVip->id);

        // Promoção 1: exclusiva (stackable = false), prioridade 10, 15% na categoria Rações
        CommercialPromotion::create([
            'name' => 'Semana Rações 15%',
            'category_id' => $this->catFood->id,
            'rule_type' => CommercialPromotion::RULE_PERCENT_DISCOUNT,
            'value' => 15.00,
            'min_quantity' => 1,
            'channel' => 'all',
            'stackable' => false,
            'priority' => 10,
            'is_active' => true,
        ]);

        // Promoção 2: 10% por quantidade >= 3 (incompatível com a promoção exclusiva!)
        CommercialPromotion::create([
            'name' => 'Atacado 3+ 10%',
            'product_id' => $this->productFood->id,
            'rule_type' => CommercialPromotion::RULE_QUANTITY_TIER,
            'value' => 10.00,
            'min_quantity' => 3,
            'channel' => 'all',
            'stackable' => false,
            'priority' => 20,
            'is_active' => true,
        ]);

        // Para 3 unidades de Ração (R$ 200): aplica APENAS 15% (R$ 170), NÃO acumula 10% nem 5% VIP!
        $resFood = $pricing->resolveProductPrice($this->productFood, 3, ['channel' => 'pdv', 'tutor' => $this->tutorVip]);
        $this->assertEquals(170.00, $resFood['unit_price']);
        $this->assertEquals(510.00, $resFood['subtotal']);
        $this->assertCount(1, $resFood['blocked_promotions']);

        // Brinquedo (outra categoria, R$ 50): não entra na promoção de Rações, recebe 5% do Grupo VIP = R$ 47,50!
        $resToy = $pricing->resolveProductPrice($this->productToy, 1, ['channel' => 'pdv', 'tutor' => $this->tutorVip]);
        $this->assertEquals(47.50, $resToy['unit_price']);
        $this->assertSame('customer_group:VIP 5%', $resToy['pricing_rule_source']);
    }

    public function test_discount_tier_limits_enforce_role_ceilings_and_record_audit(): void
    {
        // 1. Tier 1 (máx 10%): desconto de 10% (R$ 20 em R$ 200) permitido + grava DiscountAuthorization
        $this->actingAs($this->tier1User);
        $ok10 = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'discount' => 20.00,
            'discount_reason' => 'Cortesia balcão 10%',
            'payments' => [['method' => 'dinheiro', 'amount' => 180.00, 'confirmed' => true]],
        ])->assertOk()->assertJsonPath('total', '180,00');

        $this->assertTrue(
            DiscountAuthorization::where('invoice_id', $ok10->json('invoice_id'))
                ->where('requested_by', $this->tier1User->id)
                ->where('discount_amount', 20.00)
                ->exists()
        );

        // Tier 1 tentando 15% (R$ 30 em R$ 200) -> BLOQUEADO 422!
        $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'discount' => 30.00,
            'discount_reason' => 'Acima da alçada',
            'payments' => [['method' => 'dinheiro', 'amount' => 170.00, 'confirmed' => true]],
        ])->assertStatus(422);

        // 2. Tier 2 (máx 25%): 20% permitido, 30% bloqueado
        $this->actingAs($this->tier2User);
        $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'discount' => 40.00,
            'discount_reason' => 'Alçada supervisão 20%',
            'payments' => [['method' => 'dinheiro', 'amount' => 160.00, 'confirmed' => true]],
        ])->assertOk()->assertJsonPath('total', '160,00');

        $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'discount' => 60.00,
            'discount_reason' => 'Acima da alçada supervisão',
            'payments' => [['method' => 'dinheiro', 'amount' => 140.00, 'confirmed' => true]],
        ])->assertStatus(422);

        // 3. Admin ilimitado: 30% (R$ 60) permitido
        $this->actingAs($this->adminA);
        $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'discount' => 60.00,
            'discount_reason' => 'Diretoria 30%',
            'payments' => [['method' => 'dinheiro', 'amount' => 140.00, 'confirmed' => true]],
        ])->assertOk()->assertJsonPath('total', '140,00');
    }

    public function test_bulk_price_adjustment_simulates_applies_records_immutable_history_and_preserves_old_invoices(): void
    {
        $this->actingAs($this->adminA);

        // Criar venda anterior pelo preço antigo (R$ 200,00)
        $oldSale = $this->postJson(route('pdv.checkout'), [
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'payments' => [['method' => 'pix', 'amount' => 200.00, 'confirmed' => true]],
        ])->assertOk();
        $oldInvoiceId = $oldSale->json('invoice_id');

        // 1. Simulação (+10% na categoria Rações) NÃO altera o banco
        $simResp = $this->postJson(route('pricing.bulk.simulate'), [
            'target_type' => 'products',
            'category_id' => $this->catFood->id,
            'adjustment_mode' => 'percent',
            'adjustment_value' => 10,
            'rounding' => 'none',
        ])->assertOk();

        $this->assertSame(1, $simResp->json('simulation.changed_items'));
        $this->assertEquals(220.00, (float) $simResp->json('simulation.items.0.new_price'));
        $this->assertEquals(200.00, (float) $this->productFood->fresh()->sale_price); // intacto após simulação!

        // 2. Aplicação real atualiza preço + grava PriceHistory imutável
        $applyResp = $this->postJson(route('pricing.bulk.apply'), [
            'target_type' => 'products',
            'category_id' => $this->catFood->id,
            'adjustment_mode' => 'percent',
            'adjustment_value' => 10,
            'rounding' => 'none',
            'reason' => 'Reajuste tabela fornecedor 2026',
        ])->assertOk();

        $this->assertSame(1, $applyResp->json('result.applied_count'));
        $this->assertEquals(220.00, (float) $this->productFood->fresh()->sale_price);
        $this->assertEquals(50.00, (float) $this->productToy->fresh()->sale_price); // outra categoria intacta!

        // Fatura histórica permanece intacta com R$ 200,00
        $this->assertEquals(200.00, (float) Invoice::withoutBranch()->findOrFail($oldInvoiceId)->total);

        // PriceHistory é imutável
        $history = PriceHistory::where('item_id', $this->productFood->id)->where('item_type', 'product')->firstOrFail();
        $this->assertEquals(200.00, (float) $history->old_price);
        $this->assertEquals(220.00, (float) $history->new_price);

        $blocked = false;
        try {
            $history->delete();
        } catch (\LogicException) {
            $blocked = true;
        }
        $this->assertTrue($blocked);
    }

    public function test_convenio_service_validates_validity_annual_limit_and_pre_authorization(): void
    {
        $convenioService = app(ConvenioService::class);

        $conv = Convenio::create([
            'name' => 'PetSaúde Ouro',
            'discount_percent' => 50,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'is_active' => true,
        ]);

        // Regra 1: serviço com pré-autorização obrigatória, teto de R$ 80,00 por item e limite anual de 1 utilização
        ConvenioCoverageRule::create([
            'convenio_id' => $conv->id,
            'service_id' => $this->serviceBath->id,
            'item_type' => 'service',
            'coverage_percent' => 50,
            'max_value' => 80.00,
            'annual_limit' => 1,
            'requires_pre_authorization' => true,
        ]);

        // 1. Assinatura com start_date futura -> NÃO elegível!
        $futureSub = ConvenioSubscription::create([
            'convenio_id' => $conv->id,
            'tutor_id' => $this->tutorVip->id,
            'discount_percent' => 50,
            'start_date' => now()->addDays(5)->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'is_active' => true,
        ]);
        $this->assertFalse($convenioService->isSubscriptionEligible($futureSub));

        // 2. Assinatura vigente
        $activeSub = ConvenioSubscription::create([
            'convenio_id' => $conv->id,
            'tutor_id' => $this->tutorVip->id,
            'discount_percent' => 50,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'is_active' => true,
        ]);

        $inv = Invoice::create([
            'invoice_number' => 'FAT-CONV-01',
            'tutor_id' => $this->tutorVip->id,
            'pet_id' => $this->petDogLarge->id,
            'branch_id' => $this->branchA->id,
            'subtotal' => 200.00,
            'discount' => 0,
            'total' => 200.00,
            'status' => 'pending',
            'due_date' => today(),
        ]);
        InvoiceItem::create([
            'invoice_id' => $inv->id,
            'description' => $this->serviceBath->name,
            'quantity' => 1,
            'unit_price' => 200.00,
            'total' => 200.00,
            'item_type' => 'service',
            'service_id' => $this->serviceBath->id,
            'branch_id' => $this->branchA->id,
        ]);

        // Sem pré-autorização -> não aplica desconto
        $convenioService->applyDiscount($inv->fresh('items'), $activeSub, preAuthorized: false);
        $this->assertNull($inv->fresh()->convenio_subscription_id);

        // Com pré-autorização -> 50% seria R$ 100, mas teto anual de R$ 80 limita a R$ 80!
        $convenioService->applyDiscount($inv->fresh('items'), $activeSub, preAuthorized: true);
        $inv->refresh();
        $this->assertEquals(80.00, (float) $inv->convenio_discount);
        $this->assertEquals(120.00, (float) $inv->total);
    }

    public function test_service_form_manages_price_tiers_and_pricing_ui_enforces_permissions_and_branch_isolation(): void
    {
        $this->actingAs($this->adminA);

        // 1. ServiceForm Livewire salva faixas por espécie/porte e grava PriceHistory ao mudar preço base
        Livewire::test(ServiceForm::class)
            ->call('load', $this->serviceBath->id)
            ->set('price', '95.00')
            ->set('tiers', [
                ['species' => 'dog', 'size' => 'small', 'price' => '85.00'],
                ['species' => 'cat', 'size' => '', 'price' => '75.00'],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(95.00, (float) $this->serviceBath->fresh()->price);
        $this->assertEquals(85.00, ServicePriceTier::getPrice($this->serviceBath->id, 'dog', 'small'));
        $this->assertEquals(75.00, ServicePriceTier::getPrice($this->serviceBath->id, 'cat', null));
        $this->assertTrue(PriceHistory::where('item_type', 'service')->where('item_id', $this->serviceBath->id)->exists());

        // 2. Views /precos e endpoint /precos/simular-item respondem 200 OK
        $this->get(route('pricing.index'))->assertOk()->assertSee('Políticas Comerciais');
        $this->postJson(route('pricing.simulate-item'), [
            'item_type' => 'service',
            'item_id' => $this->serviceBath->id,
            'channel' => 'pdv',
        ])->assertOk()->assertJsonPath('pricing.unit_price', 95);

        // 3. Permissões e isolamento multi-filial
        $tableA = PriceTable::create([
            'branch_id' => $this->branchA->id,
            'name' => 'Tabela Filial A',
            'scope' => 'branch',
            'channel' => 'all',
            'is_active' => true,
        ]);

        // Sem pricing.view -> bloqueado
        $this->actingAs($this->noAccessUser);
        $this->get(route('pricing.index'))->assertRedirect(route('dashboard'))->assertSessionHas('error');

        // Tier 1 sem pricing.bulk-adjust -> 403
        $this->actingAs($this->tier1User);
        $this->postJson(route('pricing.bulk.simulate'), [
            'target_type' => 'products',
            'adjustment_mode' => 'percent',
            'adjustment_value' => 5,
        ])->assertForbidden();

        // Operador da filial B NÃO pode excluir tabela da filial A -> 403
        $this->actingAs($this->branchBUser);
        $this->deleteJson(route('pricing.tables.destroy', $tableA))->assertForbidden();
    }
}
