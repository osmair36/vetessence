<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Verificação de Prescrição Veterinária</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: #f5f5f5;
            color: #333;
            min-height: 100vh;
        }
        .header {
            background: #163026;
            color: #FAF8F4;
            padding: 1.5rem;
            text-align: center;
        }
        .header h1 { font-size: 1.25rem; font-weight: 600; }
        .header p { font-size: 0.875rem; color: #FAF8F4; margin-top: 0.25rem; }
        .skip-link {
            position: absolute;
            left: -9999px;
            top: 8px;
            z-index: 100;
            padding: 10px 16px;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            border-radius: 10px;
            background: #163026;
            color: #FFFFFF;
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
        }
        .skip-link:focus { left: 16px; }
        :focus-visible { outline: 2.5px solid #163026; outline-offset: 2px; }
        .header :focus-visible { outline-color: #FAF8F4; }
        main[tabindex="-1"]:focus { outline: none; }
        .container { max-width: 640px; margin: 0 auto; padding: 1rem; }
        .card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,.1);
            padding: 1.5rem;
            margin-bottom: 1rem;
        }
        .card-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #eee;
        }
        .field { margin-bottom: 0.75rem; }
        .field-label { font-size: 0.75rem; color: #666; text-transform: uppercase; letter-spacing: .5px; }
        .field-value { font-size: 1rem; color: #111; margin-top: 0.125rem; }
        .alert {
            padding: 1rem;
            border-radius: 8px;
            text-align: center;
            margin-bottom: 1rem;
        }
        .alert-success { background: #e6f4ea; color: #1e7e34; }
        .alert-danger { background: #fce8e6; color: #c5221f; }
        .alert-icon { font-size: 2rem; margin-bottom: 0.5rem; }
        .badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .badge-valid { background: #e6f4ea; color: #1e7e34; }
        .badge-invalid { background: #fce8e6; color: #c5221f; }
        .clinic-logo {
            max-width: 120px;
            max-height: 60px;
            margin-bottom: 0.5rem;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.625rem 1.25rem;
            border-radius: 8px;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            border: 1.5px solid transparent;
            text-decoration: none;
        }
        .btn-primary { background: #163026; color: #fff; }
        .btn-primary:hover { background: #264E3F; }
        .btn-outline {
            background: #fff;
            color: #163026;
            border-color: #163026;
        }
        .btn-outline:hover { background: #E8EFEA; }
        .manual-form {
            margin-top: 1.25rem;
            padding-top: 1rem;
            border-top: 1px solid #eee;
            text-align: left;
        }
        .manual-form label { display: block; font-size: 0.8125rem; font-weight: 600; color: #232925; margin-bottom: 0.35rem; }
        .manual-form-row { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .manual-input {
            flex: 1;
            min-width: 180px;
            min-height: 44px;
            padding: 0.5rem 0.75rem;
            border: 1.5px solid #8F8575;
            border-radius: 8px;
            font-size: 0.9375rem;
            color: #111;
        }
        #scanner {
            width: 100%;
            max-width: 400px;
            margin: 1rem auto;
            border-radius: 12px;
            overflow: hidden;
        }
        #scanner video { border-radius: 12px; }
        .scanner-controls { text-align: center; margin-top: 0.75rem; }
        .footer {
            text-align: center;
            font-size: 0.75rem;
            color: #555555;
            padding: 1.5rem;
        }
    </style>
</head>
<body>
<a href="#conteudo-principal" class="skip-link">Pular para o conteúdo principal</a>

<header class="header">
    <h1>{{ config('app.name', 'Clínica Veterinária') }}</h1>
    <p>Verificação Digital de Prescrição</p>
</header>

<main id="conteudo-principal" tabindex="-1" class="container">

    @if(isset($valid) && $valid)
        <div class="card" style="text-align: center;">
            <div class="alert alert-success" role="status">
                <div class="alert-icon" aria-hidden="true">&#10003;</div>
                <strong>{{ $message }}</strong>
            </div>
            <span class="badge badge-valid">Prescrição Verificada</span>
        </div>

        <div class="card">
            <h2 class="card-title">Paciente</h2>
            <div class="field">
                <div class="field-label">Pet</div>
                <div class="field-value">{{ $pet_name }}</div>
            </div>
            <div class="field">
                <div class="field-label">Tutor</div>
                <div class="field-value">{{ $tutor_name }}</div>
            </div>
            <div class="field">
                <div class="field-label">Data da Prescrição</div>
                <div class="field-value">{{ $created_at->format('d/m/Y') }}</div>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title">Medicação Prescrita</h2>
            <div class="field">
                <div class="field-label">Medicamento</div>
                <div class="field-value">{{ $medication }}</div>
            </div>
            <div class="field">
                <div class="field-label">Dosagem</div>
                <div class="field-value">{{ $dosage }}</div>
            </div>
            <div class="field">
                <div class="field-label">Frequência</div>
                <div class="field-value">{{ $frequency }}</div>
            </div>
            <div class="field">
                <div class="field-label">Duração</div>
                <div class="field-value">{{ $duration }}</div>
            </div>
            @if($instructions)
            <div class="field">
                <div class="field-label">Instruções</div>
                <div class="field-value">{{ $instructions }}</div>
            </div>
            @endif
        </div>

        <div class="card">
            <h2 class="card-title">Veterinário Responsável</h2>
            <div class="field">
                <div class="field-label">Nome</div>
                <div class="field-value">{{ $vet_name }}</div>
            </div>
            <div class="field">
                <div class="field-label">CRM/V</div>
                <div class="field-value">{{ $crmv }}</div>
            </div>
            @if($signed_at)
            <div class="field">
                <div class="field-label">Assinada em</div>
                <div class="field-value">{{ $signed_at->format('d/m/Y H:i') }}</div>
            </div>
            @endif
        </div>
    @elseif(isset($valid) && !$valid)
        <div class="card" style="text-align: center;">
            <div class="alert alert-danger" role="alert">
                <div class="alert-icon" aria-hidden="true">&#10007;</div>
                <strong>{{ $message }}</strong>
            </div>
            <span class="badge badge-invalid">Prescrição Não Encontrada</span>
        </div>
    @endif

    <div class="card" style="text-align: center;">
        <h2 class="card-title">Escanear outra Prescrição</h2>
        <p style="font-size: 0.875rem; color: #555555; margin-bottom: 1rem;">
            Aponte a câmera para o QR Code da prescrição
        </p>
        <div id="scanner"></div>
        <div id="scannerFeedback" role="alert" style="display:none; margin-top:0.75rem;" class="alert alert-danger"></div>
        <div class="scanner-controls">
            <button type="button" id="startScanBtn" class="btn btn-primary">Abrir Câmera</button>
            <button type="button" id="stopScanBtn" class="btn btn-outline" style="display:none;">Parar</button>
        </div>
        <form id="manualCodeForm" class="manual-form" onsubmit="event.preventDefault(); var c=document.getElementById('rxCodeInput').value.trim(); if(c) window.location.href='{{ url('/r') }}/'+encodeURIComponent(c);">
            <label for="rxCodeInput">Ou digite o código da prescrição manualmente</label>
            <div class="manual-form-row">
                <input id="rxCodeInput" type="text" class="manual-input" placeholder="Ex.: a1b2c3d4..." required>
                <button type="submit" class="btn btn-outline">Verificar código</button>
            </div>
        </form>
    </div>

</main>

<footer class="footer">
    {{ config('app.name', 'Amigo Bicho') }} — Documento verificado digitalmente
</footer>

<script>
(function() {
    let html5QrCode = null;
    const scannerDiv = document.getElementById('scanner');
    const startBtn = document.getElementById('startScanBtn');
    const stopBtn = document.getElementById('stopScanBtn');

    function onScanSuccess(decodedText) {
        try {
            stopScanner();
            const url = new URL(decodedText);
            if (url.pathname.startsWith('/r/')) {
                window.location.href = decodedText;
                return;
            }
        } catch (_) {}
        const match = decodedText.match(/\/r\/([a-f0-9]+)/i);
        if (match) {
            window.location.href = '{{ url('/r') }}/' + match[1];
        } else {
            window.location.href = decodedText;
        }
    }

    function startScanner() {
        if (html5QrCode) {
            html5QrCode.resume();
            return;
        }
        html5QrCode = new Html5Qrcode("scanner");
        html5QrCode.start(
            { facingMode: "environment" },
            { fps: 10, qrbox: { width: 250, height: 250 } },
            onScanSuccess
        ).then(() => {
            startBtn.style.display = 'none';
            stopBtn.style.display = 'inline-block';
        }).catch(() => {
            const fb = document.getElementById('scannerFeedback');
            if (fb) {
                fb.textContent = 'Não foi possível acessar a câmera. Verifique as permissões do navegador ou digite o código manualmente.';
                fb.style.display = 'block';
            }
        });
    }

    function stopScanner() {
        if (html5QrCode) {
            html5QrCode.stop().then(() => {
                html5QrCode.clear();
                html5QrCode = null;
            }).catch(() => {});
        }
        startBtn.style.display = 'inline-block';
        stopBtn.style.display = 'none';
    }

    startBtn.addEventListener('click', startScanner);
    stopBtn.addEventListener('click', stopScanner);
})();
</script>
</body>
</html>
