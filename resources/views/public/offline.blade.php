<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#163026">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ $clinicName }}">
    <title>Sem conexão — {{ $clinicName }}</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('img/pwa/apple-touch-icon.png') }}">
    <link rel="icon" type="image/png" href="{{ asset('img/pwa/icon-192.png') }}">
    <link rel="stylesheet" href="{{ asset('css/amigobicho-design-system.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pwa.css') }}">
    <style>
        .offline-wrap {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 28px 16px;
            background:
                radial-gradient(circle at 12% 16%, rgba(124, 154, 136, 0.16), transparent 45%),
                radial-gradient(circle at 86% 84%, rgba(184, 107, 75, 0.1), transparent 42%),
                var(--ab-cream-50, #FAF8F4);
        }
        .offline-card {
            width: 100%;
            max-width: 680px;
            background: #FFFFFF;
            border: 1px solid var(--ab-sand-200, #E4DCCE);
            border-radius: 24px;
            padding: 28px 24px;
            box-shadow: var(--ab-shadow-md, 0 12px 32px rgba(22, 48, 38, 0.09));
        }
        @media (min-width: 640px) {
            .offline-card { padding: 40px 38px; }
        }
        .offline-header {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 20px;
        }
        .offline-logo {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            border: 1px solid var(--ab-sand-200, #E4DCCE);
            object-fit: contain;
            background: var(--ab-cream-50, #FAF8F4);
            padding: 4px;
        }
        .offline-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 9999px;
            background: var(--ab-warning-bg, #FBF3E2);
            color: var(--ab-warning-text, #855A10);
            border: 1px solid var(--ab-warning-border, #EFE0BC);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }
        .offline-badge--online {
            background: var(--ab-success-bg, #E8EFEA);
            color: var(--ab-success-text, #1E4D3B);
            border-color: var(--ab-success-border, #C7DDD0);
        }
        .offline-title {
            font-family: var(--ab-font-display, Georgia, serif);
            font-size: clamp(1.5rem, 3vw, 2rem);
            color: var(--ab-forest-900, #163026);
            margin: 14px 0 8px;
            line-height: 1.2;
        }
        .offline-cols {
            display: grid;
            grid-template-columns: 1fr;
            gap: 14px;
            margin: 22px 0;
        }
        @media (min-width: 640px) {
            .offline-cols { grid-template-columns: 1fr 1fr; }
        }
        .offline-box {
            border-radius: 16px;
            padding: 16px 18px;
            border: 1px solid var(--ab-sand-200, #E4DCCE);
            background: var(--ab-cream-50, #FAF8F4);
        }
        .offline-box h2 {
            margin: 0 0 8px;
            font-size: 14px;
            font-weight: 700;
            color: var(--ab-forest-900, #163026);
        }
        .offline-box ul {
            margin: 0;
            padding-left: 18px;
            font-size: 13px;
            color: var(--ab-ink-600, #414B45);
            line-height: 1.6;
        }
        .offline-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 22px;
        }
    </style>
</head>
<body>
<a href="#conteudo-offline" class="ab-skip-link">Pular para o conteúdo principal</a>

<main id="conteudo-offline" tabindex="-1" class="offline-wrap">
    <section class="offline-card" aria-labelledby="offline-heading">
        <div class="offline-header">
            <img src="{{ asset('img/pwa/icon-192.png') }}" alt="{{ $clinicName }}" class="offline-logo" width="52" height="52">
            <div>
                <div id="offline-status-pill" class="offline-badge" role="status" aria-live="polite">
                    Sem conexão com a internet
                </div>
                <p style="margin:4px 0 0;font-size:13px;color:#5C6760;">{{ $clinicName }} — Clínica Veterinária &amp; Pet Shop</p>
            </div>
        </div>

        <h1 id="offline-heading" class="offline-title">Você está offline no momento</h1>
        <p style="margin:0;color:#414B45;font-size:15px;line-height:1.6;">
            Não foi possível alcançar o servidor da clínica. Por segurança e privacidade, informações clínicas, dados pessoais e operações financeiras exigem conexão ativa.
        </p>

        <div class="offline-cols">
            <div class="offline-box">
                <h2>Disponível sem conexão</h2>
                <ul>
                    <li>Estrutura visual, ícones e estilos locais do aplicativo.</li>
                    <li>Esta página pública de orientações e canais oficiais da clínica.</li>
                    <li>Verificação automática de retorno da conexão com o servidor.</li>
                </ul>
            </div>

            <div class="offline-box">
                <h2>Exigem conexão com a internet</h2>
                <ul>
                    <li>Login por código OTP no WhatsApp.</li>
                    <li>Prontuários, vacinas, exames PDF e receitas.</li>
                    <li>Agendamentos, cancelamentos e atualização de cadastro.</li>
                    <li>Preços, estoque em tempo real, pedidos e pagamentos PIX.</li>
                </ul>
            </div>
        </div>

        @if($clinicPhone || $clinicCity)
            <div style="padding:14px 16px;border-radius:14px;background:#F2ECE1;color:#163026;font-size:13px;">
                <strong>Canais oficiais da clínica:</strong>
                @if($clinicPhone) Telefone/WhatsApp {{ $clinicPhone }} @endif
                @if($clinicPhone && $clinicCity) &middot; @endif
                @if($clinicCity) {{ $clinicCity }} @endif
            </div>
        @endif

        <div class="offline-actions">
            <button type="button" id="offline-retry-btn" class="ab-btn ab-btn-primary" style="min-height:48px;">
                Tentar novamente
            </button>
            <a href="{{ route('home') }}" class="ab-btn ab-btn-secondary" style="min-height:48px;">
                Ir para a página inicial
            </a>
            <a href="{{ route('pwa.install') }}" class="ab-btn ab-btn-secondary" style="min-height:48px;">
                Guia de instalação
            </a>
        </div>
    </section>
</main>

<script>
(function () {
    const retryBtn = document.getElementById('offline-retry-btn');
    const pill = document.getElementById('offline-status-pill');

    async function checkOnline() {
        try {
            const res = await fetch('/pwa/health', { cache: 'no-store', credentials: 'omit' });
            if (res.ok) {
                pill.textContent = 'Conexão restabelecida';
                pill.classList.add('offline-badge--online');
                return true;
            }
        } catch (e) {}
        pill.textContent = 'Sem conexão com a internet';
        pill.classList.remove('offline-badge--online');
        return false;
    }

    if (retryBtn) {
        retryBtn.addEventListener('click', async function () {
            retryBtn.disabled = true;
            retryBtn.textContent = 'Verificando conexão...';
            const ok = await checkOnline();
            if (ok) {
                window.location.href = '/';
                return;
            }
            retryBtn.disabled = false;
            retryBtn.textContent = 'Tentar novamente';
        });
    }

    window.addEventListener('online', function () {
        checkOnline();
    });
})();
</script>
</body>
</html>
