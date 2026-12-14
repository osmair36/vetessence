<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Pedidos Online' }} — {{ branding('clinic_name', 'Amigo Bicho') }}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        :root {
            --ab-primary: {{ branding('primary_color', '#1E7E34') }};
            --ab-primary-dark: #155d27;
            --ab-accent: {{ branding('accent_color', '#d6c38d') }};
            --ab-bg: #f4f6f5;
            --ab-card: #ffffff;
            --ab-text: #1f2937;
            --ab-muted: #6b7280;
            --ab-border: #e5e7eb;
            --ab-danger: #dc2626;
            --ab-warning: #d97706;
            --ab-info: #0284c7;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: var(--ab-bg);
            color: var(--ab-text);
            -webkit-font-smoothing: antialiased;
            padding-bottom: 90px;
        }
        .ab-header {
            background: linear-gradient(135deg, var(--ab-primary) 0%, var(--ab-primary-dark) 100%);
            color: #fff;
            padding: 14px 16px;
            position: sticky;
            top: 0;
            z-index: 40;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .12);
        }
        .ab-header-inner {
            max-width: 960px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .ab-brand {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .ab-brand img {
            height: 40px;
            width: 40px;
            object-fit: contain;
            background: #fff;
            border-radius: 10px;
            padding: 3px;
        }
        .ab-brand-title {
            font-weight: 700;
            font-size: 1.05rem;
            line-height: 1.2;
        }
        .ab-brand-sub {
            font-size: 0.78rem;
            opacity: .9;
        }
        .ab-container {
            max-width: 960px;
            margin: 16px auto;
            padding: 0 12px;
        }
        .ab-card {
            background: var(--ab-card);
            border: 1px solid var(--ab-border);
            border-radius: 14px;
            padding: 16px;
            margin-bottom: 14px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .04);
        }
        .ab-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border: none;
            border-radius: 10px;
            padding: 10px 16px;
            font-weight: 600;
            font-size: 0.92rem;
            cursor: pointer;
            text-decoration: none;
            transition: opacity .15s, transform .08s;
        }
        .ab-btn:active { transform: scale(.98); }
        .ab-btn:disabled { opacity: .55; cursor: not-allowed; }
        .ab-btn-primary { background: var(--ab-primary); color: #fff; }
        .ab-btn-outline { background: #fff; color: var(--ab-primary); border: 1.5px solid var(--ab-primary); }
        .ab-btn-secondary { background: #eef2f0; color: var(--ab-text); }
        .ab-btn-danger { background: var(--ab-danger); color: #fff; }
        .ab-btn-sm { padding: 7px 12px; font-size: 0.84rem; border-radius: 8px; }
        .ab-btn-block { width: 100%; }
        .ab-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
        }
        .ab-badge-success { background: #dcfce7; color: #166534; }
        .ab-badge-warning { background: #fef3c7; color: #92400e; }
        .ab-badge-info { background: #e0f2fe; color: #075985; }
        .ab-badge-danger { background: #fee2e2; color: #991b1b; }
        .ab-badge-primary { background: #dbeafe; color: #1e40af; }
        .ab-badge-dark, .ab-badge-secondary { background: #e5e7eb; color: #374151; }
        .ab-input, .ab-select, .ab-textarea {
            width: 100%;
            border: 1.5px solid #d1d5db;
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 0.95rem;
            background: #fff;
            color: var(--ab-text);
            outline: none;
        }
        .ab-input:focus, .ab-select:focus, .ab-textarea:focus {
            border-color: var(--ab-primary);
            box-shadow: 0 0 0 3px rgba(30, 126, 52, .12);
        }
        .ab-label {
            display: block;
            font-size: 0.82rem;
            font-weight: 600;
            color: #374151;
            margin-bottom: 5px;
        }
        .ab-alert {
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 0.9rem;
            margin-bottom: 12px;
        }
        .ab-alert-danger { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .ab-alert-warning { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
        .ab-alert-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .ab-alert-info { background: #e0f2fe; color: #075985; border: 1px solid #bae6fd; }
        .ab-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 12px;
        }
        .ab-muted { color: var(--ab-muted); font-size: 0.85rem; }
        .ab-price { font-size: 1.12rem; font-weight: 700; color: var(--ab-primary); }
    </style>
    @stack('styles')
</head>
<body>
    <header class="ab-header">
        <div class="ab-header-inner">
            <div class="ab-brand">
                @php $logoUrl = branding('logo_url'); @endphp
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ branding('clinic_name', 'Amigo Bicho') }}">
                @else
                    <div style="width:40px;height:40px;border-radius:10px;background:#fff;color:var(--ab-primary);display:flex;align-items:center;justify-content:center;font-size:1.3rem;">
                        <i class="fas fa-paw"></i>
                    </div>
                @endif
                <div>
                    <div class="ab-brand-title">{{ branding('clinic_name', 'Amigo Bicho') }}</div>
                    <div class="ab-brand-sub"><i class="fab fa-whatsapp"></i> Pedidos Online &amp; Agendamentos</div>
                </div>
            </div>
            @yield('header_right')
        </div>
    </header>

    <main class="ab-container">
        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
