<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (!Schema::hasColumn('products', 'available_online')) {
                    $table->boolean('available_online')->default(false)->after('is_active');
                }
                if (!Schema::hasColumn('products', 'online_image')) {
                    $table->string('online_image', 255)->nullable()->after('available_online');
                }
            });
        }

        if (Schema::hasTable('services')) {
            Schema::table('services', function (Blueprint $table) {
                if (!Schema::hasColumn('services', 'available_online')) {
                    $table->boolean('available_online')->default(false)->after('is_active');
                }
                if (!Schema::hasColumn('services', 'online_image')) {
                    $table->string('online_image', 255)->nullable()->after('available_online');
                }
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'origin')) {
                    $table->string('origin', 30)->nullable()->after('status');
                }
            });
        }

        if (Schema::hasTable('notification_logs')) {
            Schema::table('notification_logs', function (Blueprint $table) {
                if (!Schema::hasColumn('notification_logs', 'online_order_id')) {
                    $table->unsignedBigInteger('online_order_id')->nullable()->after('tutor_id');
                }
                if (!Schema::hasColumn('notification_logs', 'idempotency_key')) {
                    $table->string('idempotency_key', 191)->nullable()->unique()->after('online_order_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_logs')) {
            Schema::table('notification_logs', function (Blueprint $table) {
                if (Schema::hasColumn('notification_logs', 'idempotency_key')) {
                    $table->dropUnique(['idempotency_key']);
                    $table->dropColumn('idempotency_key');
                }
                if (Schema::hasColumn('notification_logs', 'online_order_id')) {
                    $table->dropColumn('online_order_id');
                }
            });
        }

        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'origin')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('origin');
            });
        }

        if (Schema::hasTable('services')) {
            Schema::table('services', function (Blueprint $table) {
                foreach (['online_image', 'available_online'] as $col) {
                    if (Schema::hasColumn('services', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                foreach (['online_image', 'available_online'] as $col) {
                    if (Schema::hasColumn('products', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
