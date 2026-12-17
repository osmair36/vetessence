<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 — Índices compostos aditivos e reversíveis sustentados pela auditoria de queries
 * do Site Institucional, Loja Pública, Portal do Tutor e Disponibilidade Veterinária.
 *
 * Compatível com SQLite e MySQL 8.0 InnoDB Strict Mode.
 */
return new class extends Migration
{
    /**
     * @var array<int, array{table: string, name: string, columns: array<int, string>}>
     */
    private array $indexes = [
        ['table' => 'products', 'name' => 'idx_products_online_cat_stock', 'columns' => ['is_active', 'available_online', 'category_id', 'stock']],
        ['table' => 'services', 'name' => 'idx_services_online_cat', 'columns' => ['is_active', 'available_online', 'category_id']],
        ['table' => 'appointments', 'name' => 'idx_appts_vet_date_status', 'columns' => ['vet_id', 'date', 'status']],
        ['table' => 'appointments', 'name' => 'idx_appts_pet_date_status', 'columns' => ['pet_id', 'date', 'status']],
        ['table' => 'appointments', 'name' => 'idx_appts_branch_date_status', 'columns' => ['branch_id', 'date', 'status']],
        ['table' => 'pets', 'name' => 'idx_pets_microchip_number', 'columns' => ['microchip_number']],
        ['table' => 'pet_tutor', 'name' => 'idx_pet_tutor_tutor_pet', 'columns' => ['tutor_id', 'pet_id']],
        ['table' => 'medical_records', 'name' => 'idx_medrec_pet_shared_date', 'columns' => ['pet_id', 'shared_with_tutor', 'date']],
        ['table' => 'prescriptions', 'name' => 'idx_presc_pet_shared_created', 'columns' => ['pet_id', 'shared_with_tutor', 'created_at']],
        ['table' => 'exams', 'name' => 'idx_exams_pet_shared_result', 'columns' => ['pet_id', 'shared_with_tutor', 'result_date']],
        ['table' => 'pet_exam_results', 'name' => 'idx_per_pet_shared_del_date', 'columns' => ['pet_id', 'shared_with_tutor', 'deleted_at', 'exam_date']],
        ['table' => 'health_certificates', 'name' => 'idx_hc_pet_status_shared_date', 'columns' => ['pet_id', 'status', 'shared_with_tutor', 'issue_date']],
        ['table' => 'vaccinations', 'name' => 'idx_vacc_pet_next_date', 'columns' => ['pet_id', 'next_date']],
        ['table' => 'online_orders', 'name' => 'idx_oo_status_reserved_until', 'columns' => ['status', 'reserved_until']],
        ['table' => 'online_orders', 'name' => 'idx_oo_tutor_status', 'columns' => ['tutor_id', 'status']],
        ['table' => 'online_stock_reservations', 'name' => 'idx_osr_status_expires', 'columns' => ['status', 'expires_at']],
        ['table' => 'online_slot_reservations', 'name' => 'idx_oslr_prof_date_status_exp', 'columns' => ['professional_id', 'date', 'status', 'expires_at']],
        ['table' => 'online_slot_reservations', 'name' => 'idx_oslr_status_expires', 'columns' => ['status', 'expires_at']],
        ['table' => 'tutor_notifications', 'name' => 'idx_tn_tutor_created_id', 'columns' => ['tutor_id', 'created_at', 'id']],
        ['table' => 'invoices', 'name' => 'idx_invoices_tutor_status', 'columns' => ['tutor_id', 'status']],
        ['table' => 'weight_records', 'name' => 'idx_wr_pet_date_id', 'columns' => ['pet_id', 'measurement_date', 'id']],
        ['table' => 'staff_time_off', 'name' => 'idx_sto_user_status_dates', 'columns' => ['user_id', 'status', 'start_date', 'end_date']],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $def) {
            if (!Schema::hasTable($def['table']) || !$this->allColumnsExist($def['table'], $def['columns'])) {
                continue;
            }
            if ($this->indexExists($def['table'], $def['name'])) {
                continue;
            }

            Schema::table($def['table'], function (Blueprint $table) use ($def) {
                $table->index($def['columns'], $def['name']);
            });
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach (array_reverse($this->indexes) as $def) {
            if (!Schema::hasTable($def['table']) || !$this->indexExists($def['table'], $def['name'])) {
                continue;
            }

            // No MySQL/MariaDB InnoDB, índices compostos adicionados sobre colunas FK absorvem
            // o índice implícito da FK; antes de remover o índice composto, garantimos um índice
            // de suporte na coluna líder para não violar o erro 1553 (needed in a foreign key constraint).
            if (in_array($driver, ['mysql', 'mariadb'], true) && !empty($def['columns'])) {
                $this->ensureSupportingForeignKeyIndex($def['table'], $def['columns'][0], $def['name']);
            }

            Schema::table($def['table'], function (Blueprint $table) use ($def) {
                $table->dropIndex($def['name']);
            });
        }
    }

    private function ensureSupportingForeignKeyIndex(string $table, string $column, string $droppingIndex): void
    {
        $hasForeignKey = DB::selectOne(
            'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1',
            [$table, $column]
        );

        if (!$hasForeignKey) {
            return;
        }

        $otherLeadingIndex = DB::selectOne(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND SEQ_IN_INDEX = 1 AND COLUMN_NAME = ? AND INDEX_NAME <> ? LIMIT 1',
            [$table, $column, $droppingIndex]
        );

        if ($otherLeadingIndex) {
            return;
        }

        $supportName = substr("{$table}_{$column}", 0, 55) . '_foreign';
        if ($this->indexExists($table, $supportName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $supportName) {
            $blueprint->index($column, $supportName);
        });
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function allColumnsExist(string $table, array $columns): bool
    {
        foreach ($columns as $col) {
            if (!Schema::hasColumn($table, $col)) {
                return false;
            }
        }

        return true;
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $rows = DB::select("PRAGMA index_list('{$table}')");
            foreach ($rows as $row) {
                if (($row->name ?? null) === $indexName) {
                    return true;
                }
            }

            return false;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $rows = DB::select(
                'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
                [$table, $indexName]
            );

            return !empty($rows);
        }

        return false;
    }
};
