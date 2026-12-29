<div class="provider-fields" data-provider="myzap" data-group="whatsapp" style="display:none;" id="myzap-painel">
    <div class="card border-success mt-3 mb-2">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap:8px;">
                <h6 class="text-success mb-0 font-weight-bold">
                    <i class="fab fa-whatsapp mr-1" aria-hidden="true"></i>MyZap 2.0 — WhatsApp local integrado ao Amigo Bicho
                </h6>
                <span id="myzap-status-badge" class="badge badge-secondary px-2 py-1" role="status" aria-live="polite">
                    Verificando...
                </span>
            </div>

            <div class="alert alert-warning small py-2 mb-3">
                <i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>
                Serviço local não oficial (via WhatsApp Web / WPPConnect). Evite disparos em massa sem autorização dos tutores para reduzir risco de bloqueio do número.
            </div>

            <div id="myzap-account-info" class="alert alert-success py-2 small mb-3" style="display:none;">
                <i class="fas fa-check-circle mr-1" aria-hidden="true"></i>
                <strong>Sessão ativa:</strong> <span id="myzap-account-label">WhatsApp conectado</span>
            </div>

            <div id="myzap-qr-box" class="text-center border rounded p-3 mb-3 bg-light" style="display:none;">
                <p class="small font-weight-bold mb-2 text-dark">
                    Abra o WhatsApp no celular da clínica → <em>Aparelhos conectados</em> → <em>Conectar um aparelho</em> e aponte a câmera:
                </p>
                <img id="myzap-qr" alt="QR Code temporário para pareamento do WhatsApp" width="260" height="260" class="img-thumbnail bg-white">
                <p class="small text-muted mt-2 mb-0">O QR Code é temporário e é removido automaticamente assim que conectado ou expirado.</p>
            </div>

            <div class="d-flex flex-wrap align-items-center mb-2" style="gap:8px;">
                <button type="button" id="myzap-conectar" class="btn btn-sm btn-success">
                    <i class="fas fa-qrcode mr-1" aria-hidden="true"></i> Conectar WhatsApp
                </button>
                <button type="button" id="myzap-desconectar" class="btn btn-sm btn-outline-danger" style="display:none;">
                    <i class="fas fa-unlink mr-1" aria-hidden="true"></i> Desconectar
                </button>
            </div>

            <small class="form-text text-muted mb-0">
                O serviço MyZap roda exclusivamente neste servidor (loopback local) com sessão, token e armazenamento isolados desta instalação.
            </small>
        </div>
    </div>
</div>

<script>
(function () {
    var statusUrl = @json(route('configuracoes.notificacoes.myzap.status'));
    var connectUrl = @json(route('configuracoes.notificacoes.myzap.conectar'));
    var disconnectUrl = @json(route('configuracoes.notificacoes.myzap.desconectar'));
    var csrfToken = @json(csrf_token());

    var textos = {
        connected: 'Conectado',
        qrcode: 'Aguardando leitura do QR Code',
        starting: 'Iniciando serviço...',
        disconnected: 'Desconectado',
        stopped: 'Desconectado',
        error: 'Erro na conexão (verifique myzap/logs)',
        offline: 'Serviço local MyZap offline'
    };

    var badgeClasses = {
        connected: 'badge badge-success px-2 py-1',
        qrcode: 'badge badge-warning text-dark px-2 py-1',
        starting: 'badge badge-info px-2 py-1',
        disconnected: 'badge badge-danger px-2 py-1',
        stopped: 'badge badge-danger px-2 py-1',
        error: 'badge badge-danger px-2 py-1',
        offline: 'badge badge-danger px-2 py-1'
    };

    var pollTimer = null;
    var inFlight = false;
    var destroyed = false;

    function limparQr() {
        var qrBox = document.getElementById('myzap-qr-box');
        var qrImg = document.getElementById('myzap-qr');
        if (qrBox) qrBox.style.display = 'none';
        if (qrImg) qrImg.removeAttribute('src');
    }

    function mostrar(dados) {
        if (!dados || typeof dados !== 'object') {
            dados = { status: 'offline', connected: false };
        }
        var status = dados.status || (dados.connected ? 'connected' : 'offline');
        var connected = Boolean(dados.connected) || status === 'connected';

        var badge = document.getElementById('myzap-status-badge');
        if (badge) {
            badge.textContent = textos[status] || status;
            badge.className = badgeClasses[status] || 'badge badge-secondary px-2 py-1';
        }

        var accInfo = document.getElementById('myzap-account-info');
        var accLabel = document.getElementById('myzap-account-label');
        if (accInfo && accLabel) {
            if (connected) {
                var parts = [];
                if (dados.pushname) parts.push(dados.pushname);
                if (dados.phone) parts.push('+' + String(dados.phone).replace(/^\+/, ''));
                accLabel.textContent = parts.length ? parts.join(' — ') : 'WhatsApp conectado e pronto para envios';
                accInfo.style.display = 'block';
            } else {
                accInfo.style.display = 'none';
            }
        }

        var qrBox = document.getElementById('myzap-qr-box');
        var qrImg = document.getElementById('myzap-qr');
        if (!connected && status === 'qrcode' && dados.qrCode && typeof dados.qrCode === 'string') {
            if (qrImg) qrImg.src = dados.qrCode;
            if (qrBox) qrBox.style.display = 'block';
        } else {
            limparQr();
        }

        var btnConectar = document.getElementById('myzap-conectar');
        var btnDesconectar = document.getElementById('myzap-desconectar');
        if (btnConectar) {
            btnConectar.style.display = connected ? 'none' : 'inline-flex';
            btnConectar.disabled = (status === 'starting');
        }
        if (btnDesconectar) {
            btnDesconectar.style.display = (connected || dados.paired) ? 'inline-flex' : 'none';
        }

        window.dispatchEvent(new CustomEvent('myzap:status-updated', { detail: dados }));
    }

    function chamar(url, metodo) {
        if (inFlight && (!metodo || metodo === 'GET')) return Promise.resolve();
        inFlight = true;
        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timeoutId = controller ? setTimeout(function () { controller.abort(); }, 8000) : null;

        return fetch(url, {
            method: metodo || 'GET',
            credentials: 'same-origin',
            signal: controller ? controller.signal : undefined,
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(mostrar)
            .catch(function () {
                mostrar({ status: 'offline', connected: false, qrCode: null });
            })
            .finally(function () {
                if (timeoutId) clearTimeout(timeoutId);
                inFlight = false;
            });
    }

    function agendarProxima() {
        if (destroyed) return;
        if (pollTimer) clearTimeout(pollTimer);
        var painel = document.getElementById('myzap-painel');
        var visivel = Boolean(painel && painel.offsetParent !== null && !document.hidden);
        pollTimer = setTimeout(function () {
            if (destroyed) return;
            var p = document.getElementById('myzap-painel');
            var active = Boolean(p && p.offsetParent !== null && !document.hidden);
            if (active) {
                chamar(statusUrl, 'GET').finally(agendarProxima);
            } else {
                agendarProxima();
            }
        }, visivel ? 3500 : 1500);
    }

    function encerrarTimers() {
        destroyed = true;
        if (pollTimer) {
            clearTimeout(pollTimer);
            pollTimer = null;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        var btnConectar = document.getElementById('myzap-conectar');
        var btnDesconectar = document.getElementById('myzap-desconectar');

        if (btnConectar) {
            btnConectar.addEventListener('click', function () {
                chamar(connectUrl, 'POST');
            });
        }

        if (btnDesconectar) {
            btnDesconectar.addEventListener('click', function () {
                if (window.confirm('Desconectar a sessão atual do WhatsApp neste servidor?')) {
                    limparQr();
                    chamar(disconnectUrl, 'POST');
                }
            });
        }

        var painel = document.getElementById('myzap-painel');
        if (painel && painel.offsetParent !== null) {
            chamar(statusUrl, 'GET').finally(agendarProxima);
        } else {
            agendarProxima();
        }
    });

    window.addEventListener('pagehide', encerrarTimers);
    window.addEventListener('beforeunload', encerrarTimers);
})();
</script>
