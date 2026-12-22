<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Models\CommissionLog;
use App\Models\CommissionRate;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Support\Facades\Schema;

class CalculateCommissionOnPaid
{
    public function handle(InvoicePaid $event): void
    {
        $invoice = $event->invoice->fresh(['appointments', 'items']);
        if (!$invoice || $invoice->status !== 'paid') {
            return;
        }

        $appointments = $invoice->appointments;
        $userIds = collect();

        if ($appointments->isNotEmpty()) {
            $userIds = $appointments->pluck('vet_id')
                ->merge($appointments->pluck('user_id'))
                ->merge($appointments->pluck('groomer_id'))
                ->unique()
                ->filter();
        } elseif ($invoice->user_id) {
            // Vendas PDV / balcão atribuem comissão configurada ao vendedor/operador da fatura
            $userIds = collect([$invoice->user_id]);
        }

        if ($userIds->isEmpty()) {
            return;
        }

        $hasItemCol = Schema::hasColumn('commission_logs', 'invoice_item_id');

        foreach ($userIds as $userId) {
            $rates = CommissionRate::where('user_id', $userId)
                ->where('is_active', true)
                ->get();

            if ($rates->isEmpty()) {
                continue;
            }

            foreach ($invoice->items as $item) {
                $baseValue = round((float) $item->total, 2);
                if ($baseValue <= 0) {
                    continue;
                }

                $itemMorphType = $item->item_type === 'product'
                    ? Product::class
                    : ($item->item_type === 'service' ? Service::class : null);
                $itemMorphId = $item->item_type === 'product'
                    ? $item->product_id
                    : ($item->item_type === 'service' ? $item->service_id : $item->item_id);

                // Seleciona taxa específica do item; se não houver, usa taxa genérica (commissionable_id nulo/0)
                $matchingRates = $rates->filter(function (CommissionRate $rate) use ($itemMorphType, $itemMorphId) {
                    if (!$rate->commissionable_type || !$rate->commissionable_id) {
                        return true;
                    }
                    return $rate->commissionable_type === $itemMorphType
                        && (int) $rate->commissionable_id === (int) $itemMorphId;
                });

                foreach ($matchingRates as $rate) {
                    // Idempotência: nunca duplicar comissão para o mesmo (invoice, user, rate, item)
                    $existsQuery = CommissionLog::where('invoice_id', $invoice->id)
                        ->where('user_id', $userId)
                        ->where('commission_rate_id', $rate->id);

                    if ($hasItemCol) {
                        $existsQuery->where('invoice_item_id', $item->id);
                    } else {
                        $existsQuery->where('description', $item->description ?? 'Item da fatura');
                    }

                    if ($existsQuery->exists()) {
                        continue;
                    }

                    if ($rate->rate_type === 'percentage') {
                        $commissionValue = round($baseValue * ((float) $rate->rate_value / 100), 2);
                    } else {
                        $commissionValue = round((float) $rate->rate_value * max(1, (float) $item->quantity), 2);
                    }

                    $logData = [
                        'user_id' => $userId,
                        'invoice_id' => $invoice->id,
                        'commission_rate_id' => $rate->id,
                        'description' => $item->description ?? 'Item da fatura',
                        'base_value' => $baseValue,
                        'commission_value' => $commissionValue,
                        'status' => 'pending',
                    ];

                    if ($hasItemCol) {
                        $logData['invoice_item_id'] = $item->id;
                    }

                    CommissionLog::create($logData);
                }
            }
        }
    }
}
