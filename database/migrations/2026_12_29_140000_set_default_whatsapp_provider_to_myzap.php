<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $existing = DB::table('settings')
            ->where('key', 'notification_whatsapp_provider')
            ->first();

        if ($existing === null) {
            DB::table('settings')->insert([
                'key' => 'notification_whatsapp_provider',
                'value' => 'myzap',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif (trim((string) ($existing->value ?? '')) === '') {
            DB::table('settings')
                ->where('key', 'notification_whatsapp_provider')
                ->update([
                    'value' => 'myzap',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Intencionalmente nao remove preferencias gravadas pelo usuario.
    }
};
