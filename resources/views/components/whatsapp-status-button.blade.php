<li class="nav-item dropdown ab-wa-status-item" id="abWaStatusItem">
    <button type="button"
            class="nav-link ab-wa-status-btn is-disconnected"
            id="abWaStatusBtn"
            data-status-url="{{ $statusUrl }}"
            data-connect-url="{{ $connectUrl }}"
            data-disconnect-url="{{ $disconnectUrl }}"
            data-can-manage="{{ $canManage ? '1' : '0' }}"
            data-connected="0"
            aria-haspopup="true"
            aria-expanded="false"
            aria-controls="abWaStatusPopover"
            aria-label="Status da Conexão — Desconectado"
            title="Status da Conexão — Desconectado">
        <span class="ab-wa-status-dot" aria-hidden="true"></span>
        <span class="ab-wa-status-label">
            <span class="ab-wa-status-prefix">Status da Conexão</span>
            <span class="ab-wa-status-sep" aria-hidden="true"> — </span>
            <span class="ab-wa-status-state" id="abWaStatusStateText">Desconectado</span>
        </span>
    </button>

    <div class="dropdown-menu dropdown-menu-right ab-wa-status-popover"
         id="abWaStatusPopover"
         role="dialog"
         aria-label="Detalhes da conexão WhatsApp">
        <div class="ab-wa-pop-header">
            <span class="ab-wa-pop-indicator" id="abWaPopIndicator"></span>
            <div>
                <div class="ab-wa-pop-title" id="abWaPopTitle">WhatsApp Conectado</div>
                <div class="ab-wa-pop-sub" id="abWaPopSub">Sessão local MyZap ativa</div>
            </div>
        </div>
        <div class="ab-wa-pop-body">
            <div class="ab-wa-pop-meta" id="abWaPopAccount" style="display:none;">
                <i class="fab fa-whatsapp text-success mr-1" aria-hidden="true"></i>
                <span id="abWaPopAccountText"></span>
            </div>
            <div class="ab-wa-pop-actions">
                @if($canManage)
                <a href="{{ $connectUrl }}" class="btn btn-xs btn-outline-secondary" id="abWaPopConfigLink">
                    <i class="fas fa-cog mr-1" aria-hidden="true"></i> Configurações
                </a>
                <button type="button" class="btn btn-xs btn-outline-danger" id="abWaPopDisconnectBtn">
                    <i class="fas fa-unlink mr-1" aria-hidden="true"></i> Desconectar
                </button>
                @endif
            </div>
        </div>
    </div>
</li>

<script>
(function () {
    if (window.__abWaStatusInit) return;
    window.__abWaStatusInit = true;

    var POLL_MS = 4000;
    var FETCH_TIMEOUT_MS = 3500;
    var pollTimer = null;
    var inFlight = false;
    var destroyed = false;

    function el(id) {
        return document.getElementById(id);
    }

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    function closePopover() {
        var pop = el('abWaStatusPopover');
        var btn = el('abWaStatusBtn');
        if (pop) pop.classList.remove('show');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    function applyState(data) {
        var btn = el('abWaStatusBtn');
        if (!btn) return;

        var connected = Boolean(data && data.connected);
        var stateText = connected ? 'Conectado' : 'Desconectado';
        var fullLabel = 'Status da Conexão — ' + stateText;

        btn.dataset.connected = connected ? '1' : '0';
        btn.classList.toggle('is-connected', connected);
        btn.classList.toggle('is-disconnected', !connected);
        btn.setAttribute('aria-label', fullLabel);
        btn.setAttribute('title', fullLabel);

        var stateNode = el('abWaStatusStateText');
        if (stateNode) stateNode.textContent = stateText;

        var accWrap = el('abWaPopAccount');
        var accText = el('abWaPopAccountText');
        if (accWrap && accText) {
            var parts = [];
            if (data && data.pushname) parts.push(data.pushname);
            if (data && data.phone) parts.push('+' + String(data.phone).replace(/^\+/, ''));
            if (connected && parts.length > 0) {
                accText.textContent = parts.join(' • ');
                accWrap.style.display = 'flex';
            } else {
                accWrap.style.display = 'none';
            }
        }

        if (!connected) {
            closePopover();
        }
    }

    function fetchStatus() {
        var btn = el('abWaStatusBtn');
        if (!btn || inFlight || destroyed) return Promise.resolve();
        var url = btn.dataset.statusUrl;
        if (!url) return Promise.resolve();

        inFlight = true;
        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timeoutId = controller ? setTimeout(function () { controller.abort(); }, FETCH_TIMEOUT_MS) : null;

        return fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            signal: controller ? controller.signal : undefined,
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(function (resp) {
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                return resp.json();
            })
            .then(function (json) {
                applyState(json);
            })
            .catch(function () {
                applyState({ connected: false, status: 'offline' });
            })
            .finally(function () {
                if (timeoutId) clearTimeout(timeoutId);
                inFlight = false;
            });
    }

    function scheduleNext() {
        if (destroyed) return;
        if (pollTimer) clearTimeout(pollTimer);
        pollTimer = setTimeout(function () {
            if (destroyed) return;
            if (document.hidden) {
                scheduleNext();
                return;
            }
            fetchStatus().finally(scheduleNext);
        }, POLL_MS);
    }

    function cleanup() {
        destroyed = true;
        if (pollTimer) {
            clearTimeout(pollTimer);
            pollTimer = null;
        }
    }

    function init() {
        var btn = el('abWaStatusBtn');
        var pop = el('abWaStatusPopover');
        if (!btn) return;

        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var isConnected = btn.dataset.connected === '1';
            if (!isConnected) {
                var target = btn.dataset.connectUrl;
                if (target) {
                    window.location.href = target;
                }
                return;
            }

            if (pop) {
                var willOpen = !pop.classList.contains('show');
                pop.classList.toggle('show', willOpen);
                btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            }
        });

        var disconnectBtn = el('abWaPopDisconnectBtn');
        if (disconnectBtn) {
            disconnectBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (!window.confirm('Deseja desconectar a sessão atual do WhatsApp?')) return;

                var disconnectUrl = btn.dataset.disconnectUrl;
                disconnectBtn.disabled = true;

                fetch(disconnectUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                    .then(function () {
                        applyState({ connected: false, status: 'disconnected' });
                        closePopover();
                    })
                    .catch(function () {
                        applyState({ connected: false, status: 'offline' });
                        closePopover();
                    })
                    .finally(function () {
                        disconnectBtn.disabled = false;
                    });
            });
        }

        document.addEventListener('click', function (e) {
            var item = el('abWaStatusItem');
            if (item && !item.contains(e.target)) {
                closePopover();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closePopover();
            }
        });

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && !destroyed) {
                fetchStatus();
            }
        });

        window.addEventListener('myzap:status-updated', function (e) {
            if (e && e.detail) {
                applyState(e.detail);
            }
        });

        fetchStatus().finally(scheduleNext);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.addEventListener('pagehide', cleanup);
    window.addEventListener('beforeunload', cleanup);
})();
</script>
