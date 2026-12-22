<?php

namespace App\Services;

use App\Models\ConvenioSubscription;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Pet;
use App\Models\Tutor;
use Carbon\Carbon;

class ConvenioService
{
    public function findActiveSubscription(Tutor $tutor, Pet $pet, ?Carbon $at = null): ?ConvenioSubscription
    {
        $now = $at ?? now();
        $sub = $tutor->activeConvenioSubscriptionForPet($pet);

        if (!$sub || !$this->isSubscriptionEligible($sub, $now)) {
            return null;
        }

        return $sub;
    }

    public function isSubscriptionEligible(ConvenioSubscription $subscription, ?Carbon $at = null): bool
    {
        $now = ($at ?? now())->copy()->startOfDay();
        $convenio = $subscription->convenio;

        if (!$subscription->is_active || !$convenio || !$convenio->is_active) {
            return false;
        }
        if ($convenio->start_date && $now->lt($convenio->start_date->copy()->startOfDay())) {
            return false;
        }
        if ($convenio->end_date && $now->gt($convenio->end_date->copy()->startOfDay())) {
            return false;
        }
        if ($subscription->start_date && $now->lt($subscription->start_date->copy()->startOfDay())) {
            return false;
        }
        if ($subscription->end_date && $now->gt($subscription->end_date->copy()->startOfDay())) {
            return false;
        }

        return true;
    }

    public function applyDiscount(Invoice $invoice, ConvenioSubscription $subscription, bool $preAuthorized = false): void
    {
        if ($invoice->convenio_subscription_id) {
            return;
        }

        if (!$this->isSubscriptionEligible($subscription)) {
            return;
        }

        $convenio = $subscription->convenio;
        $rules = $convenio->coverageRules;
        $totalDiscount = 0.0;

        foreach ($invoice->items as $item) {
            $itemTotal = (float) $item->total;
            if ($itemTotal <= 0) {
                continue;
            }

            $discountPercent = (float) $subscription->discount_percent;
            $rule = null;

            if ($rules->isNotEmpty()) {
                $rule = $rules->firstWhere('service_id', $item->service_id)
                    ?? $rules->firstWhere('item_type', $item->item_type);

                if (!$rule) {
                    continue;
                }
                if (($rule->requires_pre_authorization || $convenio->pre_authorization_required) && !$preAuthorized) {
                    continue;
                }

                // Verificar limite anual de utilizações (ConvenioCoverageRule.annual_limit)
                if (!empty($rule->annual_limit) && (int) $rule->annual_limit > 0) {
                    $usedCount = InvoiceItem::withoutBranch()
                        ->whereHas('invoice', function ($q) use ($subscription, $invoice) {
                            $q->withoutBranch()
                                ->where('convenio_subscription_id', $subscription->id)
                                ->where('id', '!=', $invoice->id)
                                ->whereYear('created_at', now()->year)
                                ->whereNotIn('status', ['cancelled', 'refunded']);
                        })
                        ->when($rule->service_id, fn ($q) => $q->where('service_id', $rule->service_id))
                        ->when(!$rule->service_id && $rule->item_type, fn ($q) => $q->where('item_type', $rule->item_type))
                        ->count();

                    if ($usedCount >= (int) $rule->annual_limit) {
                        continue;
                    }
                }

                $discountPercent = (float) $rule->coverage_percent;
                if ($rule->max_value && $itemTotal * ($discountPercent / 100) > (float) $rule->max_value) {
                    $discountPercent = ((float) $rule->max_value / $itemTotal) * 100;
                }
            } elseif ($item->item_type === 'product') {
                continue;
            }

            if ($discountPercent <= 0) {
                continue;
            }

            $itemDiscount = round($itemTotal * (min(100.0, $discountPercent) / 100), 2);
            $totalDiscount += $itemDiscount;
        }

        $maxAvailable = max(0.0, round((float) $invoice->subtotal - (float) ($invoice->discount ?? 0), 2));
        $totalDiscount = min($totalDiscount, $maxAvailable);

        if ($totalDiscount <= 0.0) {
            return;
        }

        InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'description' => 'Desconto Convênio (' . $convenio->name . ')',
            'quantity' => 1,
            'unit_price' => -$totalDiscount,
            'total' => -$totalDiscount,
            'item_type' => 'avulso',
            'branch_id' => $invoice->branch_id,
        ]);

        $invoice->convenio_subscription_id = $subscription->id;
        $invoice->convenio_discount = round($totalDiscount, 2);
        $invoice->discount = round((float) ($invoice->discount ?? 0) + $totalDiscount, 2);
        $invoice->total = max(0.0, round((float) $invoice->subtotal - (float) $invoice->discount, 2));
        $invoice->save();
    }
}
