<?php

namespace App\Console\Commands;

use App\Services\OnlineOrders\OnlineOrderNotificationService;
use App\Services\OnlineOrders\OnlineReservationService;
use Illuminate\Console\Command;

class ExpireOnlineOrdersCommand extends Command
{
    protected $signature = 'online-orders:expire';

    protected $description = 'Expira pedidos online com pagamento PIX vencido e libera reservas de estoque e horários.';

    public function handle(
        OnlineReservationService $reservationService,
        OnlineOrderNotificationService $notifier
    ): int {
        $count = $reservationService->expireStaleOrders($notifier);
        $this->info("Pedidos online expirados e reservas liberadas: {$count}");

        return self::SUCCESS;
    }
}
