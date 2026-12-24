<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')
                ->where('key', 'clinic.phone')
                ->whereIn('value', ['(44) 3528-2481', '4435282481', '3528-2481'])
                ->update(['value' => '(44) 9833-0660']);
        }

        if (Schema::hasTable('branches')) {
            DB::table('branches')
                ->whereIn('phone', ['(44) 3528-2481', '4435282481', '3528-2481'])
                ->update(['phone' => '(44) 9833-0660']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')
                ->where('key', 'clinic.phone')
                ->where('value', '(44) 9833-0660')
                ->update(['value' => '(44) 3528-2481']);
        }

        if (Schema::hasTable('branches')) {
            DB::table('branches')
                ->where('slug', 'matriz')
                ->where('phone', '(44) 9833-0660')
                ->update(['phone' => '(44) 3528-2481']);
        }
    }
};
