<?php

namespace App\Console\Commands;

use App\Models\Vaccination;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ClassifyLegacyVaccinationsCommand extends Command
{
    protected $signature = 'preventive:classify-legacy
        {--dry-run : Exibe o relatório detalhado sem alterar registros no banco}';

    protected $description = 'Classifica de forma auditável e idempotente os registros legados SisVetW em vaccinations usando exclusivamente a tabela fechada de códigos sisvetw_cod_vac';

    /**
     * Tabela fechada de códigos SisVetW auditados na Etapa 1.
     * Nunca utiliza dedução por texto livre para registros novos.
     *
     * @var array<string, array{record_type: string, parasite_subtype: ?string}>
     */
    public const LEGACY_CODE_MAP = [
        // Vermífugos (dewormer)
        '011' => ['record_type' => Vaccination::TYPE_DEWORMER, 'parasite_subtype' => 'intestinal'], // VERMIFUGO
        '032' => ['record_type' => Vaccination::TYPE_DEWORMER, 'parasite_subtype' => 'intestinal'], // VERMIFUGO FILHOTE
        '33'  => ['record_type' => Vaccination::TYPE_DEWORMER, 'parasite_subtype' => 'intestinal'], // VERMIFUGO FILHOTES
        '111' => ['record_type' => Vaccination::TYPE_DEWORMER, 'parasite_subtype' => 'intestinal'], // ENDOGARD 3 DIAS SEGUIDOS

        // Antiparasitários (antiparasitic)
        '024' => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // SIMPARIC
        '012' => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // EFFIPRO
        '30'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // REVOLUTION
        '033' => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // REVOLUTION A CADA 3 MESES
        '019' => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // ADVOCATE BAYER
        '50'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // ADVOCATE A CADA 3 MESES
        '11'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'flea'],        // CAPSTAR
        '36'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // BRAVECTO
        '51'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // BANNI
        '52'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // ECTOFEND (COLEIRA)
        '12'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // SERESTO COLEIRA
        '37'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // COLEIRA SCALIBOR
        '38'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // NEXGARD
        '39'  => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // CREDELI
        '023' => ['record_type' => Vaccination::TYPE_ANTIPARASITIC, 'parasite_subtype' => 'combination'], // APLICAÇÃO CYDECTIN
    ];

    public function handle(): int
    {
        if (!Schema::hasColumn('vaccinations', 'record_type') || !Schema::hasColumn('vaccinations', 'sisvetw_cod_vac')) {
            $this->error('Colunas record_type ou sisvetw_cod_vac não encontradas em vaccinations.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->info('=== CLASSIFICAÇÃO AUDITÁVEL DO LEGADO SISVETW (vaccinations) ===');
        $this->line('Modo: ' . ($dryRun ? 'SIMULAÇÃO (--dry-run)' : 'EXECUÇÃO REAL'));

        $reportRows = [];
        $totalUpdated = 0;

        foreach (self::LEGACY_CODE_MAP as $code => $target) {
            $matching = DB::table('vaccinations')
                ->where('sisvetw_cod_vac', $code)
                ->where('record_type', Vaccination::TYPE_VACCINE);

            $count = (int) $matching->count();
            if ($count === 0) {
                continue;
            }

            $sampleName = (string) (DB::table('vaccinations')->where('sisvetw_cod_vac', $code)->value('vaccine') ?? '-');

            if (!$dryRun) {
                DB::table('vaccinations')
                    ->where('sisvetw_cod_vac', $code)
                    ->where('record_type', Vaccination::TYPE_VACCINE)
                    ->update([
                        'record_type' => $target['record_type'],
                        'parasite_subtype' => $target['parasite_subtype'],
                        'updated_at' => now(),
                    ]);
            }

            $totalUpdated += $count;
            $reportRows[] = [$code, $sampleName, $target['record_type'], $target['parasite_subtype'] ?? '-', $count];
        }

        if (!empty($reportRows)) {
            $this->table(['Cód. SisVetW', 'Item (amostra)', 'Nova Classificação', 'Subtipo', 'Registros'], $reportRows);
        } else {
            $this->info('Nenhum registro legado pendente de reclassificação (execução idempotente).');
        }

        $this->info(($dryRun ? '[DRY-RUN] Total a reclassificar: ' : 'Total reclassificado com sucesso: ') . $totalUpdated);

        if (!$dryRun) {
            Cache::forget('vaccination_center_dashboard_stats');
            $summary = DB::table('vaccinations')
                ->select('record_type', DB::raw('COUNT(*) as total'))
                ->groupBy('record_type')
                ->pluck('total', 'record_type')
                ->toArray();

            Log::info('preventive:classify-legacy executed', [
                'updated' => $totalUpdated,
                'distribution_after' => $summary,
            ]);

            $this->line('Distribuição final em vaccinations: ' . json_encode($summary, JSON_UNESCAPED_UNICODE));
        }

        return self::SUCCESS;
    }
}
