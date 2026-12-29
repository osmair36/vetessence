<?php

use App\Services\Notification\WhatsApp\WhatsAppFooterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        if (Schema::hasTable('settings')) {
            $upsert = function (string $key, string $value) use ($now): void {
                $exists = DB::table('settings')->where('key', $key)->exists();
                if ($exists) {
                    DB::table('settings')->where('key', $key)->update([
                        'value' => $value,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('settings')->insert([
                        'key' => $key,
                        'value' => $value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            };

            // Contatos oficiais padrão da clínica Amigo Bicho
            $upsert('clinic.email', WhatsAppFooterService::DEFAULT_EMAIL);
            $upsert('clinic.phone', WhatsAppFooterService::DEFAULT_WHATSAPP);
            $upsert('clinic.whatsapp', WhatsAppFooterService::DEFAULT_WHATSAPP);

            // Desativa por padrão o botão/bloco de Loja Online nas notificações WhatsApp
            $upsert('online_orders.append_store_cta_default', '0');

            // Define e-mail remetente padrão se ainda estiver vazio
            $emailFrom = DB::table('settings')->where('key', 'notification_email_from')->value('value');
            if (trim((string) $emailFrom) === '') {
                $upsert('notification_email_from', WhatsAppFooterService::DEFAULT_EMAIL);
            }

            // Limpa blocos/links de compra online de templates de lembrete salvos em settings
            $footerService = new WhatsAppFooterService();
            $templateRows = DB::table('settings')
                ->where('key', 'like', 'vaccine_reminders.template_%')
                ->get();

            foreach ($templateRows as $row) {
                $original = (string) ($row->value ?? '');
                $cleaned = $footerService->stripLegacyOnlineStoreBlocks($original);
                if ($cleaned !== $original && $cleaned !== '') {
                    DB::table('settings')->where('id', $row->id)->update([
                        'value' => $cleaned,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (Schema::hasTable('branches')) {
            DB::table('branches')
                ->where(function ($q) {
                    $q->whereNull('email')
                        ->orWhere('email', '')
                        ->orWhere('email', 'contato@amigobicho.com.br');
                })
                ->update([
                    'email' => WhatsAppFooterService::DEFAULT_EMAIL,
                    'updated_at' => $now,
                ]);

            DB::table('branches')
                ->where(function ($q) {
                    $q->whereNull('phone')
                        ->orWhere('phone', '')
                        ->orWhere('phone', '(44) 3528-2481')
                        ->orWhere('phone', '(44) 99833-0660');
                })
                ->update([
                    'phone' => WhatsAppFooterService::DEFAULT_WHATSAPP,
                    'updated_at' => $now,
                ]);
        }

        if (Schema::hasTable('communication_templates') && Schema::hasColumn('communication_templates', 'body')) {
            $footerService = new WhatsAppFooterService();
            $rows = DB::table('communication_templates')->get();
            foreach ($rows as $row) {
                $original = (string) ($row->body ?? '');
                $cleaned = $footerService->stripLegacyOnlineStoreBlocks($original);
                if ($cleaned !== $original && $cleaned !== '') {
                    DB::table('communication_templates')->where('id', $row->id)->update([
                        'body' => $cleaned,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Preserva dados de contato e templates limpos em rollback.
    }
};
