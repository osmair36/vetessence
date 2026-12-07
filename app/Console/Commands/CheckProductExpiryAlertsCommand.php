<?php

namespace App\Console\Commands;

use App\Services\ProductExpiryAlertService;
use Illuminate\Console\Command;

class CheckProductExpiryAlertsCommand extends Command
{
    protected $signature = 'products:check-expiry-alerts';

    protected $description = 'Verifica produtos com data de validade e gera os 3 avisos internos configurados + alertas de vencidos sem duplicidade.';

    public function handle(ProductExpiryAlertService $service): int
    {
        $stats = $service->syncAllAlerts();
        $days = $service->getAlertDays();

        $this->info(sprintf(
            'Alertas de validade sincronizados (antecedências: %dd / %dd / %dd): %d novo(s) alerta(s), %d vencido(s), %d próximo(s) do vencimento.',
            $days['stage_1'],
            $days['stage_2'],
            $days['stage_3'],
            $stats['created'],
            $stats['expired'],
            $stats['expiring']
        ));

        return self::SUCCESS;
    }
}
