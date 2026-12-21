<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('invoices', 'cash_session_id')) {
                $table->foreignId('cash_session_id')->nullable()->after('user_id')
                    ->constrained('cash_sessions')->nullOnDelete();
            }
            if (!Schema::hasColumn('invoices', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('invoice_number');
            }
            if (!Schema::hasColumn('invoices', 'refunded_amount')) {
                $table->decimal('refunded_amount', 12, 2)->default(0)->after('total');
            }
            if (!Schema::hasColumn('invoices', 'cancelled_at')) {
                $table->dateTime('cancelled_at')->nullable()->after('paid_at');
            }
            if (!Schema::hasColumn('invoices', 'cancelled_by')) {
                $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('invoices', 'cancellation_reason')) {
                $table->text('cancellation_reason')->nullable()->after('cancelled_by');
            }
            if (!Schema::hasColumn('invoices', 'discount_authorized_by')) {
                $table->foreignId('discount_authorized_by')->nullable()->after('discount')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('invoices', 'discount_reason')) {
                $table->string('discount_reason', 255)->nullable()->after('discount_authorized_by');
            }
        });

        // Expandir status (para partially_paid e refunded) e promover paid_at para datetime
        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'pending'");
            DB::statement("ALTER TABLE `invoices` MODIFY COLUMN `paid_at` DATETIME NULL");
        } else {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('status', 30)->default('pending')->change();
                $table->dateTime('paid_at')->nullable()->change();
            });
        }

        Schema::table('invoice_items', function (Blueprint $table) {
            if (!Schema::hasColumn('invoice_items', 'pricing_rule_source')) {
                $table->string('pricing_rule_source', 80)->nullable()->after('pricing_mode');
            }
        });

        Schema::table('commission_logs', function (Blueprint $table) {
            if (!Schema::hasColumn('commission_logs', 'invoice_item_id')) {
                $table->foreignId('invoice_item_id')->nullable()->after('invoice_id')
                    ->constrained('invoice_items')->nullOnDelete();
            }
            if (!Schema::hasColumn('commission_logs', 'reversed_at')) {
                $table->dateTime('reversed_at')->nullable()->after('paid_at');
            }
            if (!Schema::hasColumn('commission_logs', 'reversed_by')) {
                $table->foreignId('reversed_by')->nullable()->after('reversed_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('commission_logs', 'reversal_reason')) {
                $table->string('reversal_reason', 255)->nullable()->after('reversed_by');
            }
            $table->index(['invoice_item_id', 'invoice_id', 'user_id'], 'commission_logs_invoice_user_item_idx');
        });
    }

    public function down(): void
    {
        // 1. Remover FKs antes de remover índice e colunas (compatível com MySQL 8.0 InnoDB e SQLite)
        Schema::table('commission_logs', function (Blueprint $table) {
            foreach (['invoice_item_id', 'reversed_by'] as $fkCol) {
                if (Schema::hasColumn('commission_logs', $fkCol)) {
                    $table->dropForeign([$fkCol]);
                }
            }
        });

        Schema::table('commission_logs', function (Blueprint $table) {
            $table->dropIndex('commission_logs_invoice_user_item_idx');
        });

        Schema::table('commission_logs', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['invoice_item_id', 'reversed_at', 'reversed_by', 'reversal_reason'],
                fn (string $col) => Schema::hasColumn('commission_logs', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            if (Schema::hasColumn('invoice_items', 'pricing_rule_source')) {
                $table->dropColumn('pricing_rule_source');
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            foreach (['cash_session_id', 'cancelled_by', 'discount_authorized_by'] as $fkCol) {
                if (Schema::hasColumn('invoices', $fkCol)) {
                    $table->dropForeign([$fkCol]);
                }
            }
            if (Schema::hasColumn('invoices', 'idempotency_key')) {
                $table->dropUnique(['idempotency_key']);
            }
        });

        Schema::table('invoices', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['cash_session_id', 'cancelled_by', 'discount_authorized_by', 'idempotency_key', 'refunded_amount', 'cancelled_at', 'cancellation_reason', 'discount_reason'],
                fn (string $col) => Schema::hasColumn('invoices', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
