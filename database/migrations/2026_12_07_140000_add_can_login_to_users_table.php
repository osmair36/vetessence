<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'can_login')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('can_login')->default(true)->after('is_active');
                $table->index(['is_active', 'can_login'], 'idx_users_active_can_login');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'can_login')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex('idx_users_active_can_login');
                $table->dropColumn('can_login');
            });
        }
    }
};
