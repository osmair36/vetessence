@if(auth()->check() && empty($isPdf))
@php
    $tabGuardToken = session('tab_guard_token');
    if (empty($tabGuardToken)) {
        $tabGuardToken = \Illuminate\Support\Str::random(40);
        session(['tab_guard_token' => $tabGuardToken]);
    }
    $tabGuardJustLoggedIn = (bool) session()->pull('tab_guard_pending_seed', false);
@endphp
<script>
(function() {
    var serverToken = @json($tabGuardToken);
    var justLoggedIn = @json($tabGuardJustLoggedIn);
    var logoutUrl = @json(\Illuminate\Support\Facades\Route::has('session.tab-logout') ? route('session.tab-logout') : route('logout'));
    var loginUrl = @json(route('login'));
    var csrfToken = @json(csrf_token());

    var SESSION_KEY = 'ab_tab_auth_token';
    var UNLOADED_KEY = 'ab_tab_unloaded_at';
    var TAB_ID_KEY = 'ab_tab_id';
    var OPEN_TABS_KEY = 'ab_open_tabs_v1';
    var CHILD_INTENT_KEY = 'ab_child_tab_intent';
    var HEARTBEAT_MS = 5000;
    var STALE_TAB_MS = 20000;
    var RESTORE_GAP_MS = 15000;
    var CHILD_INTENT_TTL_MS = 8000;

    function nowMs() {
        return Date.now ? Date.now() : (new Date()).getTime();
    }

    function readOpenTabs() {
        try {
            var raw = localStorage.getItem(OPEN_TABS_KEY);
            var parsed = raw ? JSON.parse(raw) : {};
            if (!parsed || typeof parsed !== 'object') return {};
            var now = nowMs();
            var clean = {};
            Object.keys(parsed).forEach(function(id) {
                var item = parsed[id];
                if (item && item.token && typeof item.ts === 'number' && (now - item.ts) < STALE_TAB_MS) {
                    clean[id] = item;
                }
            });
            return clean;
        } catch (e) {
            return {};
        }
    }

    function writeOpenTabs(map) {
        try {
            localStorage.setItem(OPEN_TABS_KEY, JSON.stringify(map));
        } catch (e) {}
    }

    function hasActiveSiblingTab(token, ownTabId) {
        var tabs = readOpenTabs();
        var ids = Object.keys(tabs);
        for (var i = 0; i < ids.length; i++) {
            var id = ids[i];
            if (ownTabId && id === ownTabId) continue;
            if (tabs[id] && tabs[id].token === token) {
                return true;
            }
        }
        return false;
    }

    function hasFreshChildIntent(token) {
        try {
            var raw = localStorage.getItem(CHILD_INTENT_KEY);
            if (!raw) return false;
            var intent = JSON.parse(raw);
            if (!intent || intent.token !== token || typeof intent.ts !== 'number') return false;
            return (nowMs() - intent.ts) <= CHILD_INTENT_TTL_MS;
        } catch (e) {
            return false;
        }
    }

    function stampChildIntent() {
        try {
            localStorage.setItem(CHILD_INTENT_KEY, JSON.stringify({
                token: serverToken,
                ts: nowMs()
            }));
        } catch (e) {}
    }

    function forceLogoutAndRedirect() {
        try {
            document.documentElement.style.visibility = 'hidden';
        } catch (e) {}
        try {
            sessionStorage.removeItem(SESSION_KEY);
            sessionStorage.removeItem(UNLOADED_KEY);
            sessionStorage.removeItem(TAB_ID_KEY);
        } catch (e) {}

        var redirected = false;
        function goLogin() {
            if (redirected) return;
            redirected = true;
            window.location.replace(loginUrl);
        }

        if (window.fetch) {
            fetch(logoutUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(goLogin, goLogin);
            setTimeout(goLogin, 1500);
        } else {
            window.addEventListener('DOMContentLoaded', function() {
                var f = document.createElement('form');
                f.method = 'POST';
                f.action = logoutUrl;
                var inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = '_token';
                inp.value = csrfToken;
                f.appendChild(inp);
                document.body.appendChild(f);
                f.submit();
            });
            setTimeout(goLogin, 1500);
        }
    }

    var authorized = false;
    var tabId = null;

    try {
        tabId = sessionStorage.getItem(TAB_ID_KEY);
        if (!tabId) {
            tabId = 'tab_' + nowMs() + '_' + Math.random().toString(36).slice(2, 10);
            sessionStorage.setItem(TAB_ID_KEY, tabId);
        }

        var storedToken = sessionStorage.getItem(SESSION_KEY);
        var unloadedRaw = sessionStorage.getItem(UNLOADED_KEY);
        var unloadedAt = unloadedRaw ? parseInt(unloadedRaw, 10) : 0;

        if (justLoggedIn) {
            sessionStorage.setItem(SESSION_KEY, serverToken);
            sessionStorage.removeItem(UNLOADED_KEY);
            authorized = true;
        } else if (storedToken === serverToken) {
            // Protege também contra "Continuar de onde parei" / Ctrl+Shift+T do Chrome que restaura sessionStorage
            var restoredAfterClose = unloadedAt > 0 && (nowMs() - unloadedAt) > RESTORE_GAP_MS && !hasActiveSiblingTab(serverToken, tabId);
            if (!restoredAfterClose) {
                sessionStorage.removeItem(UNLOADED_KEY);
                authorized = true;
            }
        } else {
            // Nova aba sem token: permite SOMENTE se aberta a partir de uma aba já autenticada (ex.: imprimir / target="_blank")
            var sameOriginReferrer = Boolean(document.referrer && document.referrer.indexOf(window.location.origin) === 0);
            var hasOpener = false;
            try { hasOpener = Boolean(window.opener && !window.opener.closed); } catch (e) {}
            var childNav = sameOriginReferrer || hasOpener || hasFreshChildIntent(serverToken);

            if (childNav && hasActiveSiblingTab(serverToken, tabId)) {
                sessionStorage.setItem(SESSION_KEY, serverToken);
                sessionStorage.removeItem(UNLOADED_KEY);
                authorized = true;
            }
        }
    } catch (e) {
        // Se o navegador bloquear storage (modo muito restritivo), não quebra o uso contínuo na sessão atual
        authorized = true;
    }

    if (!authorized) {
        forceLogoutAndRedirect();
        return;
    }

    function registerHeartbeat() {
        var tabs = readOpenTabs();
        tabs[tabId] = { token: serverToken, ts: nowMs() };
        writeOpenTabs(tabs);
    }

    function unregisterTab() {
        var tabs = readOpenTabs();
        if (tabs[tabId]) {
            delete tabs[tabId];
            writeOpenTabs(tabs);
        }
    }

    registerHeartbeat();
    setInterval(registerHeartbeat, HEARTBEAT_MS);

    // Marca intenção ao abrir links em nova aba (impressão, PDF, novo produto etc.)
    document.addEventListener('click', function(e) {
        var anchor = e.target && e.target.closest ? e.target.closest('a[target="_blank"]') : null;
        if (anchor) {
            stampChildIntent();
        }
    }, true);

    if (typeof window.open === 'function') {
        var nativeOpen = window.open;
        window.open = function() {
            stampChildIntent();
            return nativeOpen.apply(window, arguments);
        };
    }

    // Limpa estado ao acionar logoff explícito
    document.addEventListener('submit', function(e) {
        var form = e.target;
        if (form && form.action && /\/logout\b/i.test(form.action)) {
            try {
                sessionStorage.removeItem(SESSION_KEY);
                sessionStorage.removeItem(UNLOADED_KEY);
                var tabs = readOpenTabs();
                Object.keys(tabs).forEach(function(id) {
                    if (tabs[id] && tabs[id].token === serverToken) {
                        delete tabs[id];
                    }
                });
                writeOpenTabs(tabs);
            } catch (err) {}
        }
    }, true);

    window.addEventListener('pagehide', function() {
        unregisterTab();
        try {
            sessionStorage.setItem(UNLOADED_KEY, String(nowMs()));
        } catch (e) {}
    });

    window.addEventListener('beforeunload', function() {
        unregisterTab();
    });

    window.addEventListener('pageshow', function() {
        try {
            sessionStorage.removeItem(UNLOADED_KEY);
        } catch (e) {}
        registerHeartbeat();
    });
})();
</script>
@endif
