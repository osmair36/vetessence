<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Etiquetas — {{ $label['title'] }}</title>
    <style>
        @page {
            margin: {{ $label['format_meta']['page'] === 'thermal' ? '2mm' : '8mm' }};
        }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            margin: 0;
            padding: {{ $label['format_meta']['page'] === 'thermal' ? '1mm' : '4mm' }};
            color: #111827;
            background: #ffffff;
        }
        .no-print {
            margin-bottom: 12px;
            padding: 10px 14px;
            background: #f3f4f6;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 13px;
        }
        .no-print button {
            background: #0f5132;
            color: #fff;
            border: none;
            padding: 6px 14px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
        }
        @media print {
            .no-print { display: none !important; }
        }
        table.sheet-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: {{ $label['format_meta']['page'] === 'thermal' ? '0' : '3mm' }};
        }
        td.label-cell {
            width: {{ number_format(100 / $label['format_meta']['cols'], 2, '.', '') }}%;
            vertical-align: top;
            border: 1px dashed #cbd5e1;
            padding: {{ $label['format_meta']['page'] === 'thermal' ? '1.5mm' : '2.5mm' }};
            page-break-inside: avoid;
        }
        .label-top {
            width: 100%;
            border-collapse: collapse;
        }
        .label-title {
            font-size: {{ $label['format_meta']['page'] === 'thermal' ? '8px' : '10px' }};
            font-weight: bold;
            line-height: 1.2;
            margin-bottom: 2px;
        }
        .label-sub {
            font-size: {{ $label['format_meta']['page'] === 'thermal' ? '7px' : '8.5px' }};
            color: #4b5563;
        }
        .label-expiry {
            font-size: {{ $label['format_meta']['page'] === 'thermal' ? '7px' : '8.5px' }};
            color: #b91c1c;
            font-weight: bold;
            margin-top: 2px;
        }
        .label-price {
            font-size: {{ $label['format_meta']['page'] === 'thermal' ? '10px' : '12px' }};
            font-weight: bold;
            color: #065f46;
            margin-top: 2px;
        }
        .label-barcode {
            text-align: center;
            margin-top: 3px;
        }
        .label-barcode svg {
            max-width: 100%;
            height: {{ $label['format_meta']['page'] === 'thermal' ? '24px' : '32px' }};
        }
        .label-code {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 0.8px;
            margin-top: 1px;
        }
        .qr-img {
            width: {{ $label['format_meta']['page'] === 'thermal' ? '34px' : '46px' }};
            height: {{ $label['format_meta']['page'] === 'thermal' ? '34px' : '46px' }};
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div>
            <strong>Amigo Bicho — Etiquetas</strong> · {{ $label['format_meta']['label'] }} ·
            {{ $label['copies'] }} cópia(s) · Registro #{{ $log->id }} {{ $log->is_reprint ? '(Reimpressão)' : '(1ª Emissão)' }}
        </div>
        <button type="button" onclick="window.print()">Imprimir Agora</button>
    </div>

    @php
        $cols = max(1, (int) $label['format_meta']['cols']);
        $copies = max(1, (int) $label['copies']);
        $rows = (int) ceil($copies / $cols);
        $rendered = 0;
    @endphp

    <table class="sheet-grid">
        @for($r = 0; $r < $rows; $r++)
            <tr>
                @for($c = 0; $c < $cols; $c++)
                    @if($rendered < $copies)
                        @php $rendered++; @endphp
                        <td class="label-cell">
                            <table class="label-top">
                                <tr>
                                    <td style="vertical-align: top; padding-right: 4px;">
                                        <div class="label-title">{{ \Illuminate\Support\Str::limit($label['title'], 38) }}</div>
                                        <div class="label-sub">{{ $label['subtitle'] }}</div>
                                        @if($label['include_expiry'] && $label['expiry_text'])
                                            <div class="label-expiry">Val: {{ $label['expiry_text'] }}</div>
                                        @endif
                                        @if($label['include_price'])
                                            <div class="label-price">R$ {{ number_format((float) $label['price'], 2, ',', '.') }}</div>
                                        @endif
                                    </td>
                                    <td style="width: 48px; text-align: right; vertical-align: top;">
                                        <img src="{{ $label['qr_data_uri'] }}" alt="QR" class="qr-img">
                                    </td>
                                </tr>
                            </table>
                            <div class="label-barcode">
                                {!! $label['barcode_svg'] !!}
                                <div class="label-code">{{ $label['code_value'] }}</div>
                            </div>
                        </td>
                    @else
                        <td style="width: {{ number_format(100 / $cols, 2, '.', '') }}%;"></td>
                    @endif
                @endfor
            </tr>
        @endfor
    </table>
</body>
</html>
