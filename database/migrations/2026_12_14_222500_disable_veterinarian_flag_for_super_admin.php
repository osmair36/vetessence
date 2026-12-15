<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_veterinarian')) {
            DB::table('users')
                ->where('email', 'super@vet.com')
                ->update(['is_veterinarian' => false]);
        }
    }

    public function down(): void
    {
        // Migration de ajuste de dado cadastral: não força reativação de is_veterinarian no rollback.
    }
};
