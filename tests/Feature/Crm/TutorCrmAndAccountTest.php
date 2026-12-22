<?php

namespace Tests\Feature\Crm;

use App\Livewire\TutorForm;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\CrmSegment;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Product;
use App\Models\Role;
use App\Models\Service;
use App\Models\Tutor;
use App\Models\TutorAccountEntry;
use App\Models\TutorContact;
use App\Models\User;
use App\Services\Crm\CrmAnalyticsService;
use App\Services\Crm\TutorAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TutorCrmAndAccountTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;
    private Branch $branchB;
    private User $adminA;
    private User $recepA;
    private User $recepB;
    private User $noAccessUser;
    private Category $catFood;
    private Category $catGroom;
    private Product $productFood;
    private Service $serviceBath;
    private Tutor $tutorA;
    private Tutor $tutorInactive;
    private Pet $petDog;
    private Pet $petCat;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->branchA = Branch::create(['name' => 'Unidade Centro', 'slug' => 'unidade-centro', 'is_active' => true]);
        $this->branchB = Branch::create(['name' => 'Unidade Sul', 'slug' => 'unidade-sul', 'is_active' => true]);

        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador', 'guard_name' => 'web']);
        $recepRole = Role::firstOrCreate(['slug' => 'receptionist'], ['name' => 'Recepção', 'guard_name' => 'web']);
        $techRole = Role::firstOrCreate(['slug' => 'tecnico'], ['name' => 'Técnico', 'guard_name' => 'web']);

        $spatieAdmin = SpatieRole::find($adminRole->id);
        $spatieRecep = SpatieRole::find($recepRole->id);

        $allPerms = [
            'tutors.view', 'tutors.create', 'tutors.edit',
            'invoices.view', 'invoices.edit', 'reports.view',
            'pdv.access', 'pdv.discount', 'pdv.cancel', 'pdv.refund',
            'cash-register.open', 'cash-register.supply', 'cash-register.bleed', 'cash-register.close', 'cash-register.reports',
            'crm.view', 'crm.contacts.create', 'crm.segments.manage',
            'tutor-account.view', 'tutor-account.credit', 'tutor-account.debit', 'tutor-account.adjust',
        ];
        foreach ($allPerms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $spatieAdmin->syncPermissions($allPerms);
        $spatieRecep->syncPermissions([
            'tutors.view', 'pdv.access', 'cash-register.open',
            'crm.view', 'crm.contacts.create',
            'tutor-account.view', 'tutor-account.credit',
        ]);

        $this->adminA = User::factory()->create([
            'role_id' => $adminRole->id,
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);
        $this->adminA->assignRole($spatieAdmin);

        $this->recepA = User::factory()->create([
            'role_id' => $recepRole->id,
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);
        $this->recepA->assignRole($spatieRecep);

        $this->recepB = User::factory()->create([
            'role_id' => $recepRole->id,
            'branch_id' => $this->branchB->id,
            'is_active' => true,
        ]);
        $this->recepB->assignRole($spatieRecep);

        $this->noAccessUser = User::factory()->create([
            'role_id' => $techRole->id,
            'branch_id' => $this->branchA->id,
            'is_active' => true,
        ]);

        $this->catFood = Category::create(['name' => 'Rações', 'type' => 'product', 'is_active' => true]);
        $this->catGroom = Category::create(['name' => 'Estética', 'type' => 'service', 'is_active' => true]);

        $this->productFood = Product::create([
            'name' => 'Ração Premier 15kg',
            'sku' => 'PRE-015',
            'barcode' => '7899990001112',
            'category_id' => $this->catFood->id,
            'cost_price' => 110.00,
            'sale_price' => 200.00,
            'stock' => 20,
            'min_stock' => 2,
            'stock_unit' => 'un',
            'is_active' => true,
        ]);

        $this->serviceBath = Service::create([
            'name' => 'Banho e Tosa Completo',
            'category_id' => $this->catGroom->id,
            'price' => 100.00,
            'duration' => 60,
            'is_active' => true,
        ]);

        $this->tutorA = Tutor::create([
            'name' => 'Carla Mendes',
            'phone' => '(44) 99911-2233',
            'email' => 'carla@example.com',
            'created_at_branch_id' => $this->branchA->id,
            'whatsapp_opt_in' => true,
            'notify_whatsapp' => true,
            'notify_email' => true,
            'notify_sms' => false,
            'portal_notify_marketing' => true,
        ]);

        $this->tutorInactive = Tutor::create([
            'name' => 'Roberto Inativo',
            'phone' => '(44) 98822-3344',
            'email' => 'roberto@example.com',
            'created_at_branch_id' => $this->branchA->id,
            'whatsapp_opt_in' => false,
            'notify_whatsapp' => false,
            'notify_email' => false,
            'notify_sms' => false,
            'portal_notify_marketing' => false,
        ]);

        $this->petDog = Pet::create(['name' => 'Thor', 'species' => 'dog', 'size' => 'large', 'is_active' => true]);
        $this->petCat = Pet::create(['name' => 'Mimi', 'species' => 'cat', 'size' => 'small', 'is_active' => true]);
        $this->tutorA->pets()->attach($this->petDog->id, ['is_primary' => true]);
        $this->tutorA->pets()->attach($this->petCat->id, ['is_primary' => false]);
    }

    public function test_tutor_account_ledger_is_immutable_idempotent_and_derives_balance(): void
    {
        $this->actingAs($this->adminA);
        $accountService = app(TutorAccountService::class);

        // 1. Abrir caixa e lançar crédito antecipado em dinheiro (registra também no caixa)
        $register = CashRegister::create(['branch_id' => $this->branchA->id, 'name' => 'Caixa CRM', 'code' => 'CX-CRM', 'is_active' => true]);
        $sessionId = $this->postJson(route('cash-sessions.open'), [
            'cash_register_id' => $register->id,
            'opening_balance' => 100.00,
        ])->assertOk()->json('session.id');

        $resp1 = $this->postJson(route('tutors.account.credit', $this->tutorA), [
            'amount' => 150.00,
            'payment_method' => 'dinheiro',
            'description' => 'Adiantamento pacote',
            'idempotency_key' => 'credit-idem-01',
        ])->assertStatus(201);
        $this->assertEquals(150.00, (float) $resp1->json('balance'));

        // Reenvio com mesma idempotency_key não duplica lançamento
        $respDup = $this->postJson(route('tutors.account.credit', $this->tutorA), [
            'amount' => 150.00,
            'payment_method' => 'dinheiro',
            'description' => 'Adiantamento pacote',
            'idempotency_key' => 'credit-idem-01',
        ])->assertStatus(201);
        $this->assertSame($resp1->json('entry.id'), $respDup->json('entry.id'));
        $this->assertEquals(150.00, $accountService->getBalance($this->tutorA, $this->branchA->id));

        // Confirma lançamento no caixa aberto
        $this->assertTrue(
            CashMovement::withoutBranch()
                ->where('cash_session_id', $sessionId)
                ->where('amount', 150.00)
                ->where('payment_method', 'dinheiro')
                ->exists()
        );

        // 2. Autorizar débito de R$ 200,00 -> saldo passa para -R$ 50,00
        $this->postJson(route('tutors.account.debit', $this->tutorA), [
            'amount' => 200.00,
            'justification' => 'Acordo parcelado no balcão',
        ])->assertStatus(201)->assertJsonPath('balance', -50);

        // 3. Quitação parcial de R$ 30,00 -> saldo passa para -R$ 20,00
        $this->postJson(route('tutors.account.settle', $this->tutorA), [
            'amount' => 30.00,
            'payment_method' => 'pix',
            'description' => 'Quitação parcial',
        ])->assertStatus(201)->assertJsonPath('balance', -20);

        // 4. Ajuste manual compensatório a crédito de R$ 20,00 -> saldo zera (R$ 0,00)
        $this->postJson(route('tutors.account.adjust', $this->tutorA), [
            'direction' => 'credit',
            'amount' => 20.00,
            'justification' => 'Bonificação comercial aprovada',
        ])->assertStatus(201)->assertJsonPath('balance', 0);

        $this->assertEquals(0.00, $accountService->getBalance($this->tutorA, $this->branchA->id));

        // 5. Imutabilidade do ledger: tentativa de update ou delete lança LogicException
        $entry = TutorAccountEntry::firstOrFail();
        $updateBlocked = false;
        try {
            $entry->update(['amount' => 999.00]);
        } catch (\LogicException) {
            $updateBlocked = true;
        }
        $this->assertTrue($updateBlocked);

        $deleteBlocked = false;
        try {
            $entry->delete();
        } catch (\LogicException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked);
    }

    public function test_pdv_uses_tutor_credit_blocks_overdraft_and_supports_authorized_debit_and_refund_credit(): void
    {
        $this->actingAs($this->adminA);
        $accountService = app(TutorAccountService::class);

        // Depositar R$ 80,00 de crédito
        $accountService->depositCredit($this->tutorA, 80.00, 'pix', $this->adminA, 'Crédito inicial', null, null, null, $this->branchA->id);

        // 1. Tentativa de gastar R$ 100,00 de crédito (só tem R$ 80,00) -> bloqueado 422!
        $this->postJson(route('pdv.checkout'), [
            'tutor_id' => $this->tutorA->id,
            'items' => [['type' => 'service', 'id' => $this->serviceBath->id, 'qty' => 1]],
            'payments' => [['method' => 'credito_tutor', 'amount' => 100.00, 'confirmed' => true]],
        ])->assertStatus(422);
        $this->assertEquals(80.00, $accountService->getBalance($this->tutorA, $this->branchA->id));

        // 2. Pagamento dividido no PDV: R$ 80,00 crédito do tutor + R$ 20,00 PIX = R$ 100,00
        $sale1 = $this->postJson(route('pdv.checkout'), [
            'idempotency_key' => 'pdv-credit-split-01',
            'tutor_id' => $this->tutorA->id,
            'pet_id' => $this->petDog->id,
            'items' => [['type' => 'service', 'id' => $this->serviceBath->id, 'qty' => 1]],
            'payments' => [
                ['method' => 'credito_tutor', 'amount' => 80.00, 'confirmed' => true],
                ['method' => 'pix', 'amount' => 20.00, 'confirmed' => true],
            ],
        ])->assertOk()->assertJsonPath('status', 'paid');

        $this->assertEquals(0.00, $accountService->getBalance($this->tutorA, $this->branchA->id));

        // 3. Estorno da venda convertido em crédito na conta-corrente do tutor
        $invoiceId = $sale1->json('invoice_id');
        $this->postJson(route('invoices.refund', $invoiceId), [
            'reason' => 'Cliente preferiu manter valor como crédito',
            'refund_method' => 'credito_tutor',
            'restock_items' => false,
        ])->assertOk()->assertJsonPath('total_refunded', 100);

        $this->assertEquals(100.00, $accountService->getBalance($this->tutorA, $this->branchA->id));

        // 4. Recepção SEM permissão tutor-account.debit é bloqueada ao tentar débito em conta no PDV
        $this->actingAs($this->recepA);
        $this->postJson(route('pdv.checkout'), [
            'tutor_id' => $this->tutorA->id,
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'payments' => [['method' => 'conta_corrente', 'amount' => 200.00, 'confirmed' => true, 'notes' => 'Fiado']],
        ])->assertStatus(422);

        // 5. Admin COM permissão autoriza débito em conta no PDV (R$ 100 crédito - R$ 200 débito = -R$ 100)
        $this->actingAs($this->adminA);
        $this->postJson(route('pdv.checkout'), [
            'tutor_id' => $this->tutorA->id,
            'items' => [['type' => 'product', 'id' => $this->productFood->id, 'qty' => 1]],
            'payments' => [['method' => 'conta_corrente', 'amount' => 200.00, 'confirmed' => true, 'notes' => 'Autorizado gerência']],
        ])->assertOk()->assertJsonPath('status', 'paid');

        $this->assertEquals(-100.00, $accountService->getBalance($this->tutorA, $this->branchA->id));
    }

    public function test_consolidated_statement_filters_by_pet_category_date_branch_and_status(): void
    {
        $this->actingAs($this->adminA);

        // Fatura 1: Pet Dog, categoria Rações (produto), paga, 10 dias atrás
        $inv1 = Invoice::create([
            'invoice_number' => 'FAT-CRM-001',
            'tutor_id' => $this->tutorA->id,
            'pet_id' => $this->petDog->id,
            'branch_id' => $this->branchA->id,
            'subtotal' => 200.00,
            'discount' => 0,
            'total' => 200.00,
            'status' => 'paid',
            'due_date' => now()->subDays(10)->toDateString(),
            'paid_at' => now()->subDays(10),
        ]);
        $inv1->created_at = now()->subDays(10);
        $inv1->save();
        InvoiceItem::create([
            'invoice_id' => $inv1->id,
            'description' => $this->productFood->name,
            'quantity' => 1,
            'unit_price' => 200.00,
            'total' => 200.00,
            'item_type' => 'product',
            'item_id' => $this->productFood->id,
            'product_id' => $this->productFood->id,
            'branch_id' => $this->branchA->id,
        ]);

        // Fatura 2: Pet Cat, categoria Estética (serviço), pendente, hoje
        $inv2 = Invoice::create([
            'invoice_number' => 'FAT-CRM-002',
            'tutor_id' => $this->tutorA->id,
            'pet_id' => $this->petCat->id,
            'branch_id' => $this->branchA->id,
            'subtotal' => 100.00,
            'discount' => 0,
            'total' => 100.00,
            'status' => 'pending',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        InvoiceItem::create([
            'invoice_id' => $inv2->id,
            'description' => $this->serviceBath->name,
            'quantity' => 1,
            'unit_price' => 100.00,
            'total' => 100.00,
            'item_type' => 'service',
            'item_id' => $this->serviceBath->id,
            'service_id' => $this->serviceBath->id,
            'branch_id' => $this->branchA->id,
        ]);

        // Filtro por petDog retorna apenas R$ 200,00
        $byPet = $this->getJson(route('tutors.statement', [
            'tutor' => $this->tutorA->id,
            'pet_id' => $this->petDog->id,
            'type' => 'invoices',
        ]))->assertOk();
        $this->assertEquals(200.00, (float) $byPet->json('filtered.billed'));
        $this->assertSame(1, (int) $byPet->json('filtered.invoices_count'));

        // Filtro por categoria Estética retorna apenas R$ 100,00 pendente
        $byCat = $this->getJson(route('tutors.statement', [
            'tutor' => $this->tutorA->id,
            'category_id' => $this->catGroom->id,
            'type' => 'invoices',
        ]))->assertOk();
        $this->assertEquals(100.00, (float) $byCat->json('filtered.billed'));
        $this->assertEquals(100.00, (float) $byCat->json('filtered.open'));

        // Filtro por status paid
        $byStatus = $this->getJson(route('tutors.statement', [
            'tutor' => $this->tutorA->id,
            'status' => 'paid',
            'type' => 'invoices',
        ]))->assertOk();
        $this->assertSame(1, (int) $byStatus->json('filtered.invoices_count'));

        // Filtro por período (últimos 2 dias -> apenas inv2)
        $byDate = $this->getJson(route('tutors.statement', [
            'tutor' => $this->tutorA->id,
            'date_from' => now()->subDays(2)->toDateString(),
            'date_to' => now()->toDateString(),
            'type' => 'invoices',
        ]))->assertOk();
        $this->assertEquals(100.00, (float) $byDate->json('filtered.billed'));
    }

    public function test_crm_indicators_segmentation_never_expose_clinical_data(): void
    {
        $this->actingAs($this->adminA);

        // Registrar prontuário com diagnóstico sensível para o pet do tutorA
        MedicalRecord::create([
            'pet_id' => $this->petDog->id,
            'user_id' => $this->adminA->id,
            'type' => 'consultation',
            'date' => now()->toDateString(),
            'anamnesis' => 'QUEIXA_CLINICA_PRIVADA',
            'diagnosis' => 'DIAGNOSTICO_CONFIDENCIAL_XYZ',
            'treatment' => 'TRATAMENTO_CONFIDENCIAL',
            'shared_with_tutor' => false,
        ]);

        // 2 compras recentes para tutorA (recorrente, R$ 300 total, ticket médio R$ 150)
        $invA1 = Invoice::create([
            'invoice_number' => 'FAT-REC-1',
            'tutor_id' => $this->tutorA->id,
            'branch_id' => $this->branchA->id,
            'subtotal' => 200.00,
            'discount' => 0,
            'total' => 200.00,
            'status' => 'paid',
            'due_date' => now()->subDays(20)->toDateString(),
            'paid_at' => now()->subDays(20),
        ]);
        InvoiceItem::create([
            'invoice_id' => $invA1->id,
            'description' => $this->productFood->name,
            'quantity' => 1,
            'unit_price' => 200.00,
            'total' => 200.00,
            'item_type' => 'product',
            'item_id' => $this->productFood->id,
            'product_id' => $this->productFood->id,
            'branch_id' => $this->branchA->id,
        ]);

        $invA2 = Invoice::create([
            'invoice_number' => 'FAT-REC-2',
            'tutor_id' => $this->tutorA->id,
            'branch_id' => $this->branchA->id,
            'subtotal' => 100.00,
            'discount' => 0,
            'total' => 100.00,
            'status' => 'paid',
            'due_date' => now()->subDays(5)->toDateString(),
            'paid_at' => now()->subDays(5),
        ]);
        InvoiceItem::create([
            'invoice_id' => $invA2->id,
            'description' => $this->serviceBath->name,
            'quantity' => 1,
            'unit_price' => 100.00,
            'total' => 100.00,
            'item_type' => 'service',
            'item_id' => $this->serviceBath->id,
            'service_id' => $this->serviceBath->id,
            'branch_id' => $this->branchA->id,
        ]);

        // 1 compra antiga (120 dias atrás) para tutorInactive -> inativo
        Invoice::create([
            'invoice_number' => 'FAT-INA-1',
            'tutor_id' => $this->tutorInactive->id,
            'branch_id' => $this->branchA->id,
            'subtotal' => 90.00,
            'discount' => 0,
            'total' => 90.00,
            'status' => 'paid',
            'due_date' => now()->subDays(120)->toDateString(),
            'paid_at' => now()->subDays(120),
        ]);

        // Verificar indicadores comerciais
        $analytics = app(CrmAnalyticsService::class);
        $indA = $analytics->getTutorIndicators($this->tutorA, $this->branchA->id);
        $this->assertEquals(300.00, $indA['total_spent']);
        $this->assertEquals(150.00, $indA['average_ticket']);
        $this->assertSame(2, $indA['paid_invoices_count']);
        $this->assertSame('ativo_recorrente', $indA['commercial_status']);
        $this->assertCount(1, $indA['top_products']);
        $this->assertCount(1, $indA['top_services']);

        // Segmentação comercial: somente opt-in WhatsApp retorna apenas tutorA (respeita opt-out de tutorInactive)
        $waOnly = $analytics->getPortfolioData(['only_whatsapp_opt_in' => 1], $this->branchA->id);
        $this->assertSame(1, $waOnly['matching_count']);
        $this->assertSame($this->tutorA->id, $waOnly['matching_collection']->first()['id']);

        // Segmentação inativos (> 90 dias) retorna tutorInactive
        $inactives = $analytics->getPortfolioData(['status' => 'inativo', 'inactive_days' => 90], $this->branchA->id);
        $this->assertSame(1, $inactives['matching_count']);
        $this->assertSame($this->tutorInactive->id, $inactives['matching_collection']->first()['id']);

        // Telas CRM, Ficha do Tutor, Extrato e Busca PDV renderizam 200 OK e NUNCA vazam dados clínicos
        $this->get(route('crm.index'))
            ->assertOk()
            ->assertSee('Carla Mendes')
            ->assertDontSee('DIAGNOSTICO_CONFIDENCIAL_XYZ')
            ->assertDontSee('QUEIXA_CLINICA_PRIVADA');

        $this->get(route('tutors.show', $this->tutorA))
            ->assertOk()
            ->assertSee('Carla Mendes')
            ->assertDontSee('DIAGNOSTICO_CONFIDENCIAL_XYZ');

        $this->get(route('tutors.statement', $this->tutorA))
            ->assertOk()
            ->assertDontSee('DIAGNOSTICO_CONFIDENCIAL_XYZ');

        $this->getJson(route('pdv.search', ['q' => 'Carla']))
            ->assertOk()
            ->assertDontSee('DIAGNOSTICO_CONFIDENCIAL_XYZ')
            ->assertJsonPath('0.name', 'Carla Mendes');
    }

    public function test_tutor_form_preserves_lgpd_opt_out_and_logs_contacts_and_enforces_permissions(): void
    {
        $this->actingAs($this->adminA);

        // 1. Correção LGPD no TutorForm: editar tutor que recusou SMS, e-mail, WhatsApp e marketing
        //    NÃO pode sobrescrever opt-out para true!
        Livewire::test(TutorForm::class)
            ->call('load', $this->tutorInactive->id)
            ->set('name', 'Roberto Inativo Editado')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $this->tutorInactive->fresh();
        $this->assertSame('Roberto Inativo Editado', $fresh->name);
        $this->assertFalse((bool) $fresh->notify_sms);
        $this->assertFalse((bool) $fresh->notify_email);
        $this->assertFalse((bool) $fresh->whatsapp_opt_in);
        $this->assertFalse((bool) $fresh->portal_notify_marketing);

        // 2. Registro de contato comercial CRM + salvar segmento comercial (sem campos clínicos)
        $this->postJson(route('tutors.contacts.store', $this->tutorA), [
            'channel' => 'whatsapp',
            'direction' => 'outbound',
            'category' => 'commercial_followup',
            'subject' => 'Oferta pacote mensal de banho',
            'summary' => 'Tutor demonstrou interesse em contratar plano mensal na próxima semana.',
            'outcome' => 'follow_up_needed',
        ])->assertStatus(201);

        $this->assertSame(1, TutorContact::where('tutor_id', $this->tutorA->id)->count());

        $segResp = $this->postJson(route('crm.segments.store'), [
            'name' => 'Recorrentes com Opt-in',
            'filters' => [
                'only_whatsapp_opt_in' => '1',
                'min_total_spent' => '100',
                'diagnosis' => 'MALICIOUS_CLINICAL_FILTER_MUST_BE_STRIPPED',
            ],
        ])->assertStatus(201);

        $segment = CrmSegment::findOrFail($segResp->json('segment.id'));
        $this->assertArrayHasKey('only_whatsapp_opt_in', $segment->filters);
        $this->assertArrayNotHasKey('diagnosis', $segment->filters);

        // 3. Permissões e isolamento multi-filial
        // Usuário sem permissão recebe 403/redirect
        $this->actingAs($this->noAccessUser);
        $this->get(route('crm.index'))->assertRedirect(route('dashboard'))->assertSessionHas('error');
        $this->getJson(route('tutors.statement', $this->tutorA))->assertForbidden();

        // Recepção SEM tutor-account.debit / adjust recebe 403
        $this->actingAs($this->recepA);
        $this->postJson(route('tutors.account.debit', $this->tutorA), [
            'amount' => 50.00,
            'justification' => 'Sem permissão',
        ])->assertForbidden();
        $this->postJson(route('tutors.account.adjust', $this->tutorA), [
            'direction' => 'credit',
            'amount' => 10.00,
            'justification' => 'Sem permissão',
        ])->assertForbidden();

        // Operador da filial B NÃO pode excluir segmento da filial A
        $this->actingAs($this->recepB);
        $this->deleteJson(route('crm.segments.destroy', $segment))->assertForbidden();
    }
}
