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
        <span class="ab-wa-3d-icon-wrap" aria-hidden="true">
            <svg class="ab-wa-3d-svg" viewBox="0 0 36 36" width="22" height="22" focusable="false" aria-hidden="true">
                <defs>
                    <linearGradient id="abWa3dFill" x1="15%" y1="10%" x2="85%" y2="90%">
                        <stop offset="0%" stop-color="#4ADE80"/>
                        <stop offset="48%" stop-color="#22C55E"/>
                        <stop offset="100%" stop-color="#15803D"/>
                    </linearGradient>
                    <linearGradient id="abWa3dGloss" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#FFFFFF" stop-opacity="0.72"/>
                        <stop offset="55%" stop-color="#FFFFFF" stop-opacity="0.10"/>
                        <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>
                    </linearGradient>
                    <linearGradient id="abWa3dRim" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#DCFCE7"/>
                        <stop offset="100%" stop-color="#14532D"/>
                    </linearGradient>
                    <filter id="abWa3dShadow" x="-15%" y="-15%" width="130%" height="140%">
                        <feDropShadow dx="0" dy="1.4" stdDeviation="1.2" flood-color="#0F291E" flood-opacity="0.32"/>
                    </filter>
                </defs>
                <g filter="url(#abWa3dShadow)">
                    <path d="M18 3.2C9.82 3.2 3.2 9.65 3.2 17.6c0 2.66.74 5.16 2.02 7.3L3.3 32.3l7.68-1.97a15.02 15.02 0 0 0 7.02 1.74c8.18 0 14.8-6.45 14.8-14.47S26.18 3.2 18 3.2z"
                          fill="url(#abWa3dFill)" stroke="url(#abWa3dRim)" stroke-width="1.35"/>
                    <ellipse cx="18" cy="10.2" rx="10.2" ry="5.2" fill="url(#abWa3dGloss)"/>
                    <path d="M24.2 21.15c-.34-.17-2.01-.99-2.32-1.1-.31-.12-.54-.17-.77.17-.22.34-.88 1.1-1.08 1.33-.2.22-.4.25-.74.08-.34-.17-1.44-.53-2.74-1.69-1.01-.9-1.7-2.02-1.9-2.36-.2-.34-.02-.52.15-.69.15-.15.34-.4.51-.6.17-.2.23-.34.34-.57.11-.23.06-.43-.03-.6-.08-.17-.77-1.85-1.05-2.53-.28-.67-.56-.58-.77-.59h-.66c-.23 0-.6.09-.91.43-.31.34-1.2 1.17-1.2 2.85s1.23 3.31 1.4 3.54c.17.23 2.41 3.68 5.84 5.16.82.35 1.45.56 1.95.72.82.26 1.56.22 2.15.13.66-.1 2.01-.82 2.29-1.61.28-.79.28-1.47.2-1.61-.09-.14-.31-.23-.65-.4z"
                          fill="#FFFFFF"/>
                </g>
            </svg>
            <span class="ab-wa-status-dot" aria-hidden="true"></span>
        </span>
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
