<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('appointments')) {
            Schema::table('appointments', function (Blueprint $table) {
                if (!Schema::hasColumn('appointments', 'pet_shop_subscription_id')) {
                    $table->unsignedBigInteger('pet_shop_subscription_id')->nullable()->index();
                }
                if (!Schema::hasColumn('appointments', 'package_session_number')) {
                    $table->unsignedSmallInteger('package_session_number')->nullable();
                }
            });

            // Permite agendamento de Banho & Tosa sem veterinário obrigatório (apenas tosador/banhista)
            Schema::table('appointments', function (Blueprint $table) {
                $table->unsignedBigInteger('vet_id')->nullable()->change();
            });
        }

        if (Schema::hasTable('pet_shop_packages')) {
            Schema::table('pet_shop_packages', function (Blueprint $table) {
                if (!Schema::hasColumn('pet_shop_packages', 'default_frequency')) {
                    $table->string('default_frequency', 20)->nullable();
                }
            });
        }

        if (Schema::hasTable('pet_shop_subscriptions')) {
            Schema::table('pet_shop_subscriptions', function (Blueprint $table) {
                if (!Schema::hasColumn('pet_shop_subscriptions', 'preferred_weekday')) {
                    $table->unsignedTinyInteger('preferred_weekday')->nullable();
                }
                if (!Schema::hasColumn('pet_shop_subscriptions', 'preferred_time')) {
                    $table->string('preferred_time', 5)->nullable();
                }
                if (!Schema::hasColumn('pet_shop_subscriptions', 'groomer_id')) {
                    $table->unsignedBigInteger('groomer_id')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('appointments')) {
            try {
                Schema::table('appointments', fn(Blueprint $table) => $table->dropIndex('appointments_pet_shop_subscription_id_index'));
            } catch (\Throwable $e) {
            }

            Schema::table('appointments', function (Blueprint $table) {
                $cols = array_filter(
                    ['pet_shop_subscription_id', 'package_session_number'],
                    fn($c) => Schema::hasColumn('appointments', $c)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('pet_shop_packages') && Schema::hasColumn('pet_shop_packages', 'default_frequency')) {
            Schema::table('pet_shop_packages', function (Blueprint $table) {
                $table->dropColumn('default_frequency');
            });
        }

        if (Schema::hasTable('pet_shop_subscriptions')) {
            Schema::table('pet_shop_subscriptions', function (Blueprint $table) {
                $cols = array_filter(
                    ['preferred_weekday', 'preferred_time', 'groomer_id'],
                    fn($c) => Schema::hasColumn('pet_shop_subscriptions', $c)
                );
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
