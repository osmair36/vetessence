<?php

namespace App\Console\Commands;

use App\Models\ParasiteControl;
use App\Models\Vaccination;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class MigrateParasiteControlsCommand extends Command
{
    protected $signature = 'preventive:migrate-parasite-controls
        {--dry-run : Simula a migração sem gravar alterações no banco de dados}';

    protected $description = 'Migra de forma controlada e idempotente os registros de parasite_controls para vaccinations preservando integralmente a tabela original';

    public function handle(): int
    {
        if (!Schema::hasTable('parasite_controls')) {
            $this->warn('Tabela parasite_controls não encontrada.');
            return self::SUCCESS;
        }

        if (!Schema::hasColumn('vaccinations', 'record_type') || !Schema::hasColumn('vaccinations', 'legacy_parasite_control_id')) {
            $this->error('As colunas unificadas ainda não existem em vaccinations. Execute php artisan migrate antes.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $sourceRows = DB::table('parasite_controls')->orderBy('id')->get();
        $totalSource = $sourceRows->count();
        $existingBefore = DB::table('vaccinations')->whereNotNull('legacy_parasite_control_id')->count();

        $migrated = 0;
        $alreadyMigrated = 0;
        $orphans = 0;
        $errors = 0;

        $this->info('=== MIGRAÇÃO CONTROLADA: parasite_controls -> vaccinations ===');
        $this->line('Modo: ' . ($dryRun ? 'SIMULAÇÃO (--dry-run)' : 'EXECUÇÃO REAL'));
        $this->line("Registros em parasite_controls: {$totalSource} | Já migrados antes: {$existingBefore}");

        foreach ($sourceRows as $row) {
            // Idempotência estrita via legacy_parasite_control_id
            $already = DB::table('vaccinations')
                ->where('legacy_parasite_control_id', $row->id)
                ->exists();

            if ($already) {
                $alreadyMigrated++;
                continue;
            }

            // Verifica integridade do relacionamento com pet
            $petExists = DB::table('pets')->where('id', $row->pet_id)->exists();
            if (!$petExists) {
                $orphans++;
                $this->warn("  [ÓRFÃO] parasite_controls.id={$row->id} referencia pet_id={$row->pet_id} inexistente — ignorado.");
                continue;
            }

            $recordType = $this->mapRecordType((string) ($row->type ?? ''));
            $status = (string) ($row->status ?? Vaccination::STATUS_APPLIED);
            if (!in_array($status, [Vaccination::STATUS_APPLIED, Vaccination::STATUS_SCHEDULED, Vaccination::STATUS_CANCELLED], true)) {
                $status = Vaccination::STATUS_APPLIED;
            }

            $followupStatus = match (true) {
                $status === Vaccination::STATUS_CANCELLED => Vaccination::FOLLOWUP_CANCELLED,
                $status === Vaccination::STATUS_SCHEDULED => Vaccination::FOLLOWUP_PENDING,
                !empty($row->next_due_date) => Vaccination::FOLLOWUP_PENDING,
                default => Vaccination::FOLLOWUP_NONE,
            };

            $payload = [
                'pet_id' => $row->pet_id,
                'record_type' => $recordType,
                'parasite_subtype' => $row->type ?: null,
                'vet_id' => $row->vet_id,
                'medical_record_id' => $row->medical_record_id ?? null,
                'product_id' => $row->product_id ?? null,
                'vaccine' => $row->product_name,
                'active_ingredient' => $row->active_ingredient ?? null,
                'batch' => $row->batch ?? null,
                'lot' => $row->batch ?? null,
                'dose' => $row->dose ?? null,
                'date' => !empty($row->application_date) ? substr((string) $row->application_date, 0, 10) : null,
                'scheduled_date' => !empty($row->scheduled_date) ? substr((string) $row->scheduled_date, 0, 10) : null,
                'next_date' => !empty($row->next_due_date) ? substr((string) $row->next_due_date, 0, 10) : null,
                'status' => $status,
                'followup_status' => $followupStatus,
                'schedule_group_id' => $row->schedule_group_id ?? null,
                'sequence_number' => $row->sequence_number ?? null,
                'sequence_total' => $row->sequence_total ?? null,
                'interval_days' => $row->interval_days ?? null,
                'completed_at' => $row->completed_at ?? null,
                'cancelled_at' => $row->cancelled_at ?? null,
                'cancellation_reason' => $row->cancellation_reason ?? null,
                'notes' => $row->notes ?? null,
                'branch_id' => $row->branch_id ?? null,
                'reminder_sent' => 0,
                'legacy_parasite_control_id' => $row->id,
                'created_at' => $row->created_at ?? now(),
                'updated_at' => $row->updated_at ?? now(),
            ];

            if ($dryRun) {
                $this->line("  [DRY-RUN] Migrar parasite_controls#{$row->id} ({$row->product_name}) -> record_type={$recordType}, status={$status}");
                $migrated++;
                continue;
            }

            try {
                DB::table('vaccinations')->insert($payload);
                $migrated++;
            } catch (\Throwable $e) {
                $errors++;
                $this->error("  [ERRO] parasite_controls#{$row->id}: " . $e->getMessage());
                Log::error('preventive:migrate-parasite-controls failed row', ['id' => $row->id, 'error' => $e->getMessage()]);
            }
        }

        $totalMigratedAfter = $dryRun
            ? ($existingBefore + $migrated)
            : DB::table('vaccinations')->whereNotNull('legacy_parasite_control_id')->count();

        $duplicates = DB::table('vaccinations')
            ->whereNotNull('legacy_parasite_control_id')
            ->select('legacy_parasite_control_id')
            ->groupBy('legacy_parasite_control_id')
            ->havingRaw('COUNT(*) > 1')
            ->count();

        $this->table(
            ['Indicador de Integridade', 'Quantidade'],
            [
                ['Registros na tabela antiga (parasite_controls)', $totalSource],
                ['Migrados nesta execução', $migrated],
                ['Já migrados anteriormente (ignorados)', $alreadyMigrated],
                ['Registros órfãos ignorados', $orphans],
                ['Erros', $errors],
                ['Total vinculado em vaccinations após operação', $totalMigratedAfter],
                ['Duplicidades por legacy_parasite_control_id', $duplicates],
            ]
        );

        if (!$dryRun) {
            Log::info('preventive:migrate-parasite-controls completed', compact(
                'totalSource', 'migrated', 'alreadyMigrated', 'orphans', 'errors', 'totalMigratedAfter', 'duplicates'
            ));
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    protected function mapRecordType(string $legacyType): string
    {
        return match (mb_strtolower(trim($legacyType))) {
            'intestinal', 'dewormer', 'vermifugo' => Vaccination::TYPE_DEWORMER,
            default => Vaccination::TYPE_ANTIPARASITIC,
        };
    }
}
