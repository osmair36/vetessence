@extends('layouts.print', [
    'title' => 'Relatório de Produtos Próximos ao Vencimento / Vencidos',
    'subtitle' => 'Janela: próximos ' . $days . ' dias — Total: ' . $products->count() . ' item(ns) — ' . branding_clinic_name(),
    'docTitle' => 'Validades ' . date('d-m-Y'),
    'pageOrientation' => 'landscape',
    'pdfUrl' => $pdfUrl ?? route('stock.expiring.pdf', ['days' => $days]),
])

@section('content')
@php
    $normalizedProducts = collect($products)->map(fn($item) => isset($item->product) ? $item->product : $item)->filter();
    $expiredCount = $normalizedProducts->filter(fn($p) => $p->expiration_date && $p->expiration_date->lt(today()))->count();
    $respName = \App\Models\Setting::get('clinic.technical_responsible', 'Responsável Técnico');
    $respCrmv = \App\Models\Setting::get('clinic.crmv', '');
@endphp
<div style="display: flex; gap: 15px; margin-bottom: 12px;">
    <div style="flex: 1; border: 1px solid #132E27; border-radius: 4px; padding: 8px 12px; background: #f8faf9;">
        <span style="font-size: 10px; color: #555; text-transform: uppercase;">Produtos em Alerta</span>
        <div style="font-size: 16px; font-weight: bold; color: #132E27;">{{ $normalizedProducts->count() }} item(ns)</div>
    </div>
    <div style="flex: 1; border: 1px solid #dc3545; border-radius: 4px; padding: 8px 12px; background: #fff8f8;">
        <span style="font-size: 10px; color: #555; text-transform: uppercase;">Produtos Já Vencidos</span>
        <div style="font-size: 16px; font-weight: bold; color: #dc3545;">{{ $expiredCount }} item(ns)</div>
    </div>
    <div style="flex: 1; border: 1px solid #ffc107; border-radius: 4px; padding: 8px 12px; background: #fffdf0;">
        <span style="font-size: 10px; color: #555; text-transform: uppercase;">Janela de Monitoramento</span>
        <div style="font-size: 16px; font-weight: bold; color: #d39e00;">Próximos {{ $days }} dias</div>
    </div>
    <div style="flex: 1; border: 1px solid #6c757d; border-radius: 4px; padding: 8px 12px; background: #f8f9fa;">
        <span style="font-size: 10px; color: #555; text-transform: uppercase;">Data de Emissão</span>
        <div style="font-size: 13px; font-weight: bold; color: #333;">{{ now()->format('d/m/Y H:i') }}</div>
    </div>
</div>

<table class="table-doc">
    <thead>
        <tr>
            <th style="width: 10%;">SKU / Cód.</th>
            <th style="width: 30%;">Descrição do Produto</th>
            <th style="width: 15%;">Lote</th>
            <th style="width: 12%; text-align: center;">Data Validade</th>
            <th style="width: 11%; text-align: center;">Dias Restantes</th>
            <th style="width: 10%; text-align: center;">Estoque</th>
            <th style="width: 12%; text-align: right;">Custo Estimado</th>
        </tr>
    </thead>
    <tbody>
        @forelse($normalizedProducts as $p)
        @php
            $isExpired = $p->expiration_date && $p->expiration_date->lt(today());
            $daysLeft = $p->expiration_date ? (int) today()->diffInDays($p->expiration_date->copy()->startOfDay(), false) : null;
        @endphp
        <tr>
            <td class="font-bold">{{ $p->sku ?: '-' }}</td>
            <td>
                <span class="font-bold">{{ $p->name }}</span>
                @if($p->manufacturer || $p->category)
                    <br><small class="text-muted">{{ implode(' • ', array_filter([$p->manufacturer, $p->category?->name])) }}</small>
                @endif
            </td>
            <td>{{ $p->batch_number ?: ($p->lot_number ?: '-') }}</td>
            <td style="text-align: center;" class="font-bold {{ $isExpired ? 'text-danger' : '' }}">
                {{ $p->expiration_date ? $p->expiration_date->format('d/m/Y') : '-' }}
            </td>
            <td style="text-align: center;">
                @if($isExpired)
                    <span class="badge badge-danger">VENCIDO ({{ abs($daysLeft) }}d atrás)</span>
                @elseif($daysLeft === 0)
                    <span class="badge badge-danger">VENCE HOJE</span>
                @elseif($daysLeft <= 15)
                    <span class="badge badge-danger">{{ $daysLeft }} dia(s)</span>
                @else
                    <span class="badge badge-warning">{{ $daysLeft }} dia(s)</span>
                @endif
            </td>
            <td style="text-align: center;" class="font-bold">
                {{ $p->formatted_stock }} {{ $p->stock_unit ?? $p->unit ?? 'un' }}
            </td>
            <td style="text-align: right;">
                R$ {{ number_format((float) ($p->stock ?? 0) * (float) ($p->cost_price ?? 0), 2, ',', '.') }}
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" style="text-align: center; padding: 25px; color: #666;">
                Nenhum produto vencendo nos próximos {{ $days }} dias.
            </td>
        </tr>
        @endforelse
    </tbody>
</table>

<div class="signature-area" style="margin-top: 30px;">
    <div class="signature-col">
        <div class="signature-line">
            <span class="font-bold">Responsável Técnico</span>
            <br>
            <span style="font-size: 10px;">{{ $respName }}{{ $respCrmv ? ' — ' . $respCrmv : '' }}</span>
        </div>
    </div>
    <div class="signature-col">
        <div class="signature-line">
            <span class="font-bold">Coordenação de Estoque</span>
            <br>
            <span style="font-size: 10px;">{{ branding_clinic_name() }} — Gestão de Validades</span>
        </div>
    </div>
</div>
@endsection
