@extends('layouts.print', ['title' => 'Relatório de Fechamento de Caixa #' . $cashSession->id])

@section('content')
<div style="font-family: Arial, sans-serif; font-size: 13px; color: #1f2937;">
    <h2 style="margin: 0 0 4px 0;">Relatório de Fechamento de Caixa — Sessão #{{ $cashSession->id }}</h2>
    <p style="margin: 0 0 12px 0; color: #4b5563;">
        Terminal: <strong>{{ $cashSession->cashRegister->name ?? 'Caixa' }}</strong> ({{ $cashSession->cashRegister->code ?? '-' }}) |
        Status: <strong>{{ $cashSession->isOpen() ? 'ABERTO' : 'FECHADO' }}</strong>
    </p>

    <table style="width:100%; border-collapse: collapse; margin-bottom: 14px;">
        <tr>
            <td style="padding:4px 0;"><strong>Abertura:</strong> {{ $cashSession->opened_at?->format('d/m/Y H:i') }} — {{ $cashSession->opener->name ?? '-' }}</td>
            <td style="padding:4px 0;"><strong>Fechamento:</strong> {{ $cashSession->closed_at?->format('d/m/Y H:i') ?? 'Em aberto' }} — {{ $cashSession->closer->name ?? '-' }}</td>
        </tr>
    </table>

    <h4 style="margin: 12px 0 6px;">Resumo Financeiro da Gaveta (Espécie)</h4>
    <table style="width:100%; border-collapse: collapse; border: 1px solid #d1d5db; margin-bottom: 14px;">
        <tr><td style="padding:6px; border:1px solid #d1d5db;">Saldo Inicial</td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;">R$ {{ number_format($summary['opening_balance'], 2, ',', '.') }}</td></tr>
        <tr><td style="padding:6px; border:1px solid #d1d5db;">Vendas em Dinheiro</td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;">+ R$ {{ number_format($summary['cash_sales_total'], 2, ',', '.') }}</td></tr>
        <tr><td style="padding:6px; border:1px solid #d1d5db;">Suprimentos</td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;">+ R$ {{ number_format($summary['supplies_total'], 2, ',', '.') }}</td></tr>
        <tr><td style="padding:6px; border:1px solid #d1d5db;">Sangrias</td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;">- R$ {{ number_format($summary['bleeds_total'], 2, ',', '.') }}</td></tr>
        <tr><td style="padding:6px; border:1px solid #d1d5db;">Estornos em Dinheiro</td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;">- R$ {{ number_format($summary['cash_refunds_total'], 2, ',', '.') }}</td></tr>
        <tr style="background:#f3f4f6;"><td style="padding:6px; border:1px solid #d1d5db;"><strong>Esperado em Gaveta</strong></td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;"><strong>R$ {{ number_format($summary['expected_cash_balance'], 2, ',', '.') }}</strong></td></tr>
        @if(!$cashSession->isOpen())
        <tr><td style="padding:6px; border:1px solid #d1d5db;">Conferido</td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;">R$ {{ number_format((float) $cashSession->counted_balance, 2, ',', '.') }}</td></tr>
        <tr><td style="padding:6px; border:1px solid #d1d5db;"><strong>Divergência</strong></td><td style="padding:6px; border:1px solid #d1d5db; text-align:right;"><strong>R$ {{ number_format((float) $cashSession->divergence_amount, 2, ',', '.') }}</strong></td></tr>
        @endif
    </table>

    @if($cashSession->divergence_justification)
    <p style="background:#fef3c7; padding:8px; border:1px solid #f59e0b;"><strong>Justificativa da divergência:</strong> {{ $cashSession->divergence_justification }}</p>
    @endif

    <h4 style="margin: 12px 0 6px;">Totais Recebidos por Forma de Pagamento</h4>
    <table style="width:100%; border-collapse: collapse; border: 1px solid #d1d5db; margin-bottom: 14px;">
        @forelse($summary['sales_by_method'] as $method => $amt)
        <tr>
            <td style="padding:6px; border:1px solid #d1d5db;">{{ ucfirst(str_replace('_', ' ', $method)) }}</td>
            <td style="padding:6px; border:1px solid #d1d5db; text-align:right;">R$ {{ number_format($amt, 2, ',', '.') }}</td>
        </tr>
        @empty
        <tr><td colspan="2" style="padding:6px; text-align:center;">Nenhum recebimento registrado.</td></tr>
        @endforelse
    </table>

    <h4 style="margin: 12px 0 6px;">Movimentações</h4>
    <table style="width:100%; border-collapse: collapse; border: 1px solid #d1d5db; font-size: 11px;">
        <thead>
            <tr style="background:#f3f4f6;">
                <th style="padding:5px; border:1px solid #d1d5db; text-align:left;">Horário</th>
                <th style="padding:5px; border:1px solid #d1d5db; text-align:left;">Tipo</th>
                <th style="padding:5px; border:1px solid #d1d5db; text-align:left;">Método</th>
                <th style="padding:5px; border:1px solid #d1d5db; text-align:left;">Descrição</th>
                <th style="padding:5px; border:1px solid #d1d5db; text-align:right;">Valor</th>
            </tr>
        </thead>
        <tbody>
            @foreach($cashSession->movements as $m)
            <tr>
                <td style="padding:5px; border:1px solid #d1d5db;">{{ $m->occurred_at?->format('d/m H:i') }}</td>
                <td style="padding:5px; border:1px solid #d1d5db;">{{ $m->type_label }}</td>
                <td style="padding:5px; border:1px solid #d1d5db;">{{ ucfirst(str_replace('_', ' ', $m->payment_method)) }}</td>
                <td style="padding:5px; border:1px solid #d1d5db;">{{ $m->description }}@if($m->justification) — {{ $m->justification }}@endif</td>
                <td style="padding:5px; border:1px solid #d1d5db; text-align:right;">{{ $m->isOutflow() ? '-' : '+' }} R$ {{ number_format((float) $m->amount, 2, ',', '.') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
