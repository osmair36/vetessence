<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\CommunicationQueue;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Tutor;
use App\Models\User;
use App\Models\Vaccination;
use App\Services\Backup\BackupService;
use App\Services\Vaccination\VaccinationNotificationCenterService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LgpdBackupAndSafeDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;
    protected User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::create([
            'name' => 'Amigo Bicho — Matriz',
            'slug' => 'amigo-bicho-matriz',
            'cnpj' => '14.961.720/0001-28',
            'phone' => '(44) 9833-0660',
            'email' => 'amigobicho665@gmail.com',
            'is_main' => true,
            'is_active' => true,
        ]);

        $role = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Administrador']);

        $this->super = User::factory()->create([
            'name' => 'Super Administrador',
            'email' => 'super@vet.com',
            'role_id' => $role->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
            'is_veterinarian' => true,
            'crmv' => '10554',
        ]);
    }

    public function test_lgpd_blocks_all_whatsapp_sends_when_tutor_not_explicitly_authorized(): void
    {
        Setting::set('vaccine_reminders.enable_birthdays', '1');
        Setting::set('vaccine_reminders.auto_send_enabled', '1');

        // Tutor com notify_whatsapp=true (legado), mas SEM autorização LGPD (whatsapp_opt_in=null)
        $unauthorizedTutor = Tutor::create([
            'name' => 'João Sem OptIn',
            'phone' => '(44) 99811-2233',
            'notify_whatsapp' => true,
            'notify_email' => false,
            'whatsapp_opt_in' => null,
            'created_at_branch_id' => $this->branch->id,
        ]);

        $pet = Pet::create([
            'name' => 'Bolinha',
            'species' => 'Canina',
            'birth_date' => now()->subYears(3)->toDateString(),
            'is_active' => true,
            'created_at_branch_id' => $this->branch->id,
        ]);
        $pet->tutors()->attach($unauthorizedTutor->id, ['is_primary' => true]);

        // 1. birthday:process NÃO enfileira WhatsApp
        Artisan::call('birthday:process');
        $this->assertSame(0, CommunicationQueue::where('channel', 'whatsapp')->count());

        // 2. appointments:remind NÃO enfileira WhatsApp
        Appointment::create([
            'branch_id' => $this->branch->id,
            'pet_id' => $pet->id,
            'date' => today()->addDay()->toDateString(),
            'time' => '10:00',
            'duration' => 30,
            'type' => 'consulta',
            'status' => 'scheduled',
        ]);
        Artisan::call('appointments:remind', ['--days' => 1]);
        $this->assertSame(0, CommunicationQueue::where('channel', 'whatsapp')->count());

        // 3. vaccines:remind e recall:process NÃO enfileiram WhatsApp
        $vac = Vaccination::create([
            'pet_id' => $pet->id,
            'vaccine' => 'V10',
            'date' => now()->subYear()->toDateString(),
            'next_date' => today()->addDays(2)->toDateString(),
            'status' => Vaccination::STATUS_APPLIED,
            'followup_status' => Vaccination::FOLLOWUP_PENDING,
            'record_type' => Vaccination::TYPE_VACCINE,
            'reminder_sent' => false,
        ]);
        Artisan::call('vaccines:remind', ['--days' => 7]);
        $this->assertSame(0, CommunicationQueue::where('channel', 'whatsapp')->count());

        // 4. Mesmo se um item entrar na fila manualmente com provedor ativo, queue:process bloqueia e cancela por LGPD
        Setting::set('notification_whatsapp_provider', 'cloudapi');
        $queued = CommunicationQueue::create([
            'tutor_id' => $unauthorizedTutor->id,
            'pet_id' => $pet->id,
            'channel' => 'whatsapp',
            'destination' => '5544998112233',
            'message_content' => 'Teste indevido',
            'scheduled_at' => now()->subMinute(),
            'status' => 'pending',
            'branch_id' => $this->branch->id,
        ]);
        Artisan::call('queue:process');
        $this->assertSame('cancelled', $queued->fresh()->status);
        $this->assertStringContainsString('LGPD', (string) $queued->fresh()->error_message);

        // 5. Envios manuais da Central também exigem LGPD
        $center = app(VaccinationNotificationCenterService::class);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('LGPD');
        $center->sendManualBirthdayWhatsApp($pet, $unauthorizedTutor, 'Parabéns!', $this->super->id);
    }

    public function test_birthday_process_uses_configured_item_5_template_and_deduplicates_for_authorized_tutor(): void
    {
        $customTemplate = "FELIZ NIVER PERSONALIZADO, {NOME_ANIMAL} ({IDADE_ANIMAL})!\nCaro(a) {NOME_TUTOR}, a {CLINICA} manda um abraço especial!";
        Setting::set('vaccine_reminders.enable_birthdays', '1');
        Setting::set('vaccine_reminders.auto_send_enabled', '1');
        Setting::set('vaccine_reminders.template_birthday', $customTemplate);

        $authorizedTutor = Tutor::create([
            'name' => 'Maria Autorizada',
            'phone' => '(44) 99833-0660',
            'notify_whatsapp' => true,
            'whatsapp_opt_in' => true,
            'created_at_branch_id' => $this->branch->id,
        ]);

        $pet = Pet::create([
            'name' => 'Mel',
            'species' => 'Canina',
            'birth_date' => now()->subYears(4)->toDateString(),
            'is_active' => true,
            'created_at_branch_id' => $this->branch->id,
        ]);
        $pet->tutors()->attach($authorizedTutor->id, ['is_primary' => true]);

        Artisan::call('birthday:process');

        $queued = CommunicationQueue::where('channel', 'whatsapp')->where('pet_id', $pet->id)->get();
        $this->assertCount(1, $queued);
        $msg = (string) $queued->first()->message_content;

        $this->assertStringContainsString('FELIZ NIVER PERSONALIZADO, Mel', $msg);
        $this->assertStringContainsString('Maria Autorizada', $msg);
        $this->assertStringContainsString('amigobicho665@gmail.com', $msg);
        $this->assertStringContainsString('(44) 9833-0660', $msg);
        $this->assertStringNotContainsString('Feliz aniversário, Mel! 🎉', $msg);

        // Segunda execução no mesmo dia NÃO duplica
        Artisan::call('birthday:process');
        $this->assertSame(1, CommunicationQueue::where('channel', 'whatsapp')->where('pet_id', $pet->id)->count());
    }

    public function test_backup_listing_uses_application_local_timezone_not_utc(): void
    {
        config(['app.timezone' => 'America/Sao_Paulo']);

        $testFilename = 'backup-tz-test.sqlite';
        $relPath = 'backups/' . $testFilename;
        Storage::put($relPath, 'dummy');
        $fullPath = storage_path('app/' . $relPath);

        $fixedEpoch = Carbon::create(2026, 12, 31, 11, 30, 0, 'America/Sao_Paulo')->timestamp;
        touch($fullPath, $fixedEpoch);

        try {
            $service = app(BackupService::class);
            $item = $service->listBackups()->firstWhere('name', $testFilename);

            $this->assertNotNull($item);
            $this->assertSame('31/12/2026 11:30:00', $item['formatted_date']);
        } finally {
            Storage::delete($relPath);
        }
    }

    public function test_deleting_product_with_stock_and_history_preserves_invoices_and_movements_and_frees_sku(): void
    {
        $this->actingAs($this->super);

        $product = Product::create([
            'name' => 'Ração Premium Teste',
            'sku' => 'RAC-001',
            'cost_price' => 50,
            'sale_price' => 100,
            'stock' => 15,
            'is_active' => true,
        ]);

        $tutor = Tutor::create([
            'name' => 'Carlos Cliente',
            'phone' => '(44) 99900-1122',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-TEST-001',
            'tutor_id' => $tutor->id,
            'user_id' => $this->super->id,
            'branch_id' => $this->branch->id,
            'status' => 'paid',
            'due_date' => today()->toDateString(),
            'subtotal' => 100,
            'total' => 100,
        ]);

        $invoiceItem = InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'product_id' => $product->id,
            'description' => 'Ração Premium Teste',
            'quantity' => 1,
            'unit_price' => 100,
            'total' => 100,
        ]);

        $movement = StockMovement::create([
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->super->id,
            'type' => 'sale',
            'quantity' => 1,
            'unit' => 'un',
            'balance_after' => 14,
            'notes' => 'Venda teste',
        ]);

        // Index e Show exibem botão de exclusão
        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee(route('products.destroy', $product), false);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee(route('products.destroy', $product), false);

        // Excluir produto mesmo com estoque > 0 e lançamentos vinculados
        $this->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'));

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertNull(Product::find($product->id));

        // Históricos permanecem 100% intactos e legíveis via withTrashed()
        $this->assertDatabaseHas('invoice_items', ['id' => $invoiceItem->id, 'product_id' => $product->id, 'total' => 100]);
        $this->assertDatabaseHas('stock_movements', ['id' => $movement->id, 'product_id' => $product->id, 'quantity' => 1]);
        $this->assertSame('Ração Premium Teste', $invoiceItem->fresh()->product->name);
        $this->assertSame('Ração Premium Teste', $movement->fresh()->product->name);

        // SKU original fica livre para novo cadastro
        $recreated = Product::create([
            'name' => 'Ração Premium Nova',
            'sku' => 'RAC-001',
            'sale_price' => 110,
            'stock' => 5,
            'is_active' => true,
        ]);
        $this->assertNotNull($recreated->id);
    }

    public function test_deleting_medical_record_preserves_invoices_and_prescriptions(): void
    {
        $this->actingAs($this->super);

        $tutor = Tutor::create([
            'name' => 'Ana Tutora',
            'phone' => '(44) 99900-3344',
            'created_at_branch_id' => $this->branch->id,
        ]);

        $pet = Pet::create([
            'name' => 'Rex',
            'species' => 'Canina',
            'is_active' => true,
            'created_at_branch_id' => $this->branch->id,
        ]);
        $pet->tutors()->attach($tutor->id, ['is_primary' => true]);

        $record = MedicalRecord::create([
            'pet_id' => $pet->id,
            'user_id' => $this->super->id,
            'branch_id' => $this->branch->id,
            'date' => today()->toDateString(),
            'type' => 'consulta',
            'diagnosis' => 'Otite leve',
        ]);

        $prescription = Prescription::create([
            'medical_record_id' => $record->id,
            'pet_id' => $pet->id,
            'tutor_id' => $tutor->id,
            'vet_id' => $this->super->id,
            'branch_id' => $this->branch->id,
            'medication' => 'Otomax',
            'dosage' => '2 gotas',
            'frequency' => '12/12h',
            'duration' => '7 dias',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-MR-001',
            'tutor_id' => $tutor->id,
            'pet_id' => $pet->id,
            'user_id' => $this->super->id,
            'branch_id' => $this->branch->id,
            'medical_record_id' => $record->id,
            'status' => 'paid',
            'due_date' => today()->toDateString(),
            'subtotal' => 150,
            'total' => 150,
        ]);

        $this->get(route('medical-records.index'))
            ->assertOk()
            ->assertSee(route('medical-records.destroy', $record), false);

        $this->get(route('medical-records.show', $record))
            ->assertOk()
            ->assertSee(route('medical-records.destroy', $record), false);

        $this->delete(route('medical-records.destroy', $record))
            ->assertRedirect(route('medical-records.index'));

        $this->assertSoftDeleted('medical_records', ['id' => $record->id]);
        $this->assertNull(MedicalRecord::find($record->id));

        // Fatura e prescrição continuam 100% intactas
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'medical_record_id' => $record->id, 'total' => 150]);
        $this->assertDatabaseHas('prescriptions', ['id' => $prescription->id, 'medical_record_id' => $record->id]);
        $this->assertSame('Otite leve', $invoice->fresh()->medicalRecord->diagnosis);
    }
}
