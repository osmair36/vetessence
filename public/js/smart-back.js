/* ==========================================================================
   Smart Back Navigation — Amigo Bicho / VetEssence
   Maintains a clean per-area navigation stack in sessionStorage so the
   "Voltar" button steps back screen-by-screen until reaching the area root
   (e.g. /dashboard in admin), without ping-pong loops or leaving the app.
   ========================================================================== */
(function () {
    if (window.__abSmartBackInitialized) return;
    window.__abSmartBackInitialized = true;

    var STORAGE_PREFIX = 'ab_nav_stack_v2:';
    var BACK_FLAG_KEY = 'ab_nav_going_back_v2';
    var MAX_STACK = 40;
    var IGNORED_PATHS = [
        '/login',
        '/logout',
        '/forgot-password',
        '/reset-password',
        '/portal/login',
        '/portal/logout',
        '/portal/otp'
    ];

    var AREA_ROOTS = {
        admin: '/dashboard',
        portal: '/portal/dashboard',
        public: '/',
        mobile: '/m'
    };

    function getArea(pathname) {
        if (pathname.indexOf('/portal') === 0) return 'portal';
        if (
            pathname === '/' ||
            pathname === '/servicos' ||
            pathname === '/a-clinica' ||
            pathname === '/contato' ||
            pathname === '/offline' ||
            pathname.indexOf('/loja') === 0 ||
            pathname.indexOf('/instalar-app') === 0
        ) {
            return 'public';
        }
        if (pathname === '/m' || pathname.indexOf('/m/') === 0) return 'mobile';
        return 'admin';
    }

    function normalizePathOnly(urlPath) {
        var p = (urlPath || '').split('?')[0].split('#')[0];
        if (p.length > 1 && p.charAt(p.length - 1) === '/') {
            p = p.slice(0, -1);
        }
        return p || '/';
    }

    function isIgnoredPath(urlPath) {
        var pathOnly = normalizePathOnly(urlPath);
        for (var i = 0; i < IGNORED_PATHS.length; i++) {
            if (pathOnly === IGNORED_PATHS[i] || pathOnly.indexOf(IGNORED_PATHS[i] + '/') === 0) {
                return true;
            }
        }
        return false;
    }

    function currentRelativeUrl() {
        return window.location.pathname + window.location.search;
    }

    function toRelativeUrl(rawUrl) {
        if (!rawUrl) return null;
        try {
            var u = new URL(rawUrl, window.location.origin);
            if (u.origin !== window.location.origin) return null;
            return u.pathname + u.search;
        } catch (e) {
            return rawUrl.charAt(0) === '/' ? rawUrl : null;
        }
    }

    function readStack(area) {
        try {
            var raw = sessionStorage.getItem(STORAGE_PREFIX + area);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function writeStack(area, stack) {
        try {
            sessionStorage.setItem(STORAGE_PREFIX + area, JSON.stringify(stack.slice(-MAX_STACK)));
        } catch (e) {
            // sessionStorage unavailable
        }
    }

    function recordCurrentVisit() {
        var curr = currentRelativeUrl();
        var currPath = normalizePathOnly(curr);
        if (isIgnoredPath(curr)) return;

        var area = getArea(currPath);
        var root = AREA_ROOTS[area] || '/';

        // Always anchor cleanly when landing on the area root (e.g. /dashboard)
        if (currPath === root) {
            try { sessionStorage.removeItem(BACK_FLAG_KEY); } catch (e) {}
            writeStack(area, [root]);
            return;
        }

        var stack = readStack(area);
        var goingBackTarget = null;
        try {
            goingBackTarget = sessionStorage.getItem(BACK_FLAG_KEY);
            if (goingBackTarget) {
                sessionStorage.removeItem(BACK_FLAG_KEY);
            }
        } catch (e) {}

        // Ensure stack is always rooted at the area root (e.g. /dashboard)
        if (stack.length === 0) {
            stack = [root];
        } else if (normalizePathOnly(stack[0]) !== root) {
            stack.unshift(root);
        }

        // If we just arrived via "Voltar" and stack top already matches curr, keep it intact
        if (goingBackTarget && stack.length > 0 && stack[stack.length - 1] === curr) {
            writeStack(area, stack);
            return;
        }

        // If curr already appears earlier in the stack, unwind forward cycle to avoid A <-> B loops
        var existingIdx = stack.lastIndexOf(curr);
        if (existingIdx !== -1) {
            stack = stack.slice(0, existingIdx + 1);
            writeStack(area, stack);
            return;
        }

        stack.push(curr);
        writeStack(area, stack);
    }

    function resolvePreviousUrl(fallbackUrl) {
        var curr = currentRelativeUrl();
        var currPath = normalizePathOnly(curr);
        var area = getArea(currPath);
        var root = AREA_ROOTS[area] || '/';
        var fallbackRel = toRelativeUrl(fallbackUrl) || root;
        var stack = readStack(area);

        // Remove current screen (and any consecutive duplicates) from the top of the stack
        while (stack.length > 0 && (stack[stack.length - 1] === curr || normalizePathOnly(stack[stack.length - 1]) === currPath)) {
            stack.pop();
        }

        // Pick the most recent valid prior screen in the stack
        while (stack.length > 0) {
            var candidate = stack[stack.length - 1];
            if (candidate && candidate !== curr && !isIgnoredPath(candidate)) {
                writeStack(area, stack);
                return candidate;
            }
            stack.pop();
        }

        // Stack exhausted: step back to module fallback (if different from current) or area root (/dashboard)
        writeStack(area, [root]);
        if (fallbackRel && normalizePathOnly(fallbackRel) !== currPath && !isIgnoredPath(fallbackRel)) {
            return fallbackRel;
        }

        return root;
    }

    recordCurrentVisit();
    document.addEventListener('livewire:navigated', recordCurrentVisit);

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.js-smart-back');
        if (!btn) return;
        // Allow middle-click / ctrl-click / cmd-click to open fallback link in new tab
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;

        e.preventDefault();
        var fallback = btn.getAttribute('data-fallback-url') || btn.getAttribute('href') || '/';
        var target = resolvePreviousUrl(fallback);
        try {
            sessionStorage.setItem(BACK_FLAG_KEY, target);
        } catch (err) {}
        window.location.assign(target);
    });
})();
