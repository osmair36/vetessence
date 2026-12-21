/* ==========================================================================
   Smart Back Navigation — Amigo Bicho / VetEssence
   Maintains a clean per-area navigation stack in sessionStorage so the
   "Voltar" button always returns to the real previous screen without
   leaving the application or looping on POST redirects.
   ========================================================================== */
(function () {
    if (window.__abSmartBackInitialized) return;
    window.__abSmartBackInitialized = true;

    var STORAGE_PREFIX = 'ab_nav_stack_v1:';
    var BACK_FLAG_KEY = 'ab_nav_going_back_v1';
    var MAX_STACK = 30;
    var IGNORED_PATHS = [
        '/login',
        '/logout',
        '/forgot-password',
        '/reset-password',
        '/portal/login',
        '/portal/logout',
        '/portal/otp'
    ];

    function getArea(pathname) {
        if (pathname.indexOf('/portal') === 0) return 'portal';
        if (pathname === '/' || pathname.indexOf('/loja') === 0 || pathname.indexOf('/instalar-app') === 0) return 'public';
        if (pathname === '/m' || pathname.indexOf('/m/') === 0) return 'mobile';
        return 'admin';
    }

    function isIgnoredPath(urlPath) {
        var pathOnly = (urlPath || '').split('?')[0].split('#')[0];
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
        if (isIgnoredPath(curr)) return;

        var area = getArea(window.location.pathname);
        var stack = readStack(area);

        var goingBackTarget = null;
        try {
            goingBackTarget = sessionStorage.getItem(BACK_FLAG_KEY);
            if (goingBackTarget) {
                sessionStorage.removeItem(BACK_FLAG_KEY);
            }
        } catch (e) {}

        if (goingBackTarget && stack.length > 0 && stack[stack.length - 1] === curr) {
            return;
        }

        if (stack.length === 0 || stack[stack.length - 1] !== curr) {
            stack.push(curr);
            writeStack(area, stack);
        }
    }

    function getSameOriginReferrerRelative() {
        if (!document.referrer) return null;
        try {
            var ref = new URL(document.referrer);
            if (ref.origin !== window.location.origin) return null;
            var rel = ref.pathname + ref.search;
            if (rel === currentRelativeUrl() || isIgnoredPath(rel)) return null;
            return rel;
        } catch (e) {
            return null;
        }
    }

    function resolvePreviousUrl(fallbackUrl) {
        var curr = currentRelativeUrl();
        var area = getArea(window.location.pathname);
        var stack = readStack(area);

        // Remove current entry (and any consecutive duplicates) from top of stack
        while (stack.length > 0 && stack[stack.length - 1] === curr) {
            stack.pop();
        }

        while (stack.length > 0) {
            var candidate = stack[stack.length - 1];
            if (candidate && candidate !== curr && !isIgnoredPath(candidate)) {
                writeStack(area, stack);
                return candidate;
            }
            stack.pop();
        }

        writeStack(area, stack);

        var refRel = getSameOriginReferrerRelative();
        if (refRel) {
            return refRel;
        }

        return fallbackUrl || '/';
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
