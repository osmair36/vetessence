import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';

const SW_PATH = path.resolve(process.cwd(), 'public', 'sw.js');
const swSource = fs.readFileSync(SW_PATH, 'utf8');

function createSwHarness({ initialCaches = {}, fetchImpl } = {}) {
  const store = new Map();
  for (const [cacheName, entries] of Object.entries(initialCaches)) {
    store.set(cacheName, new Map(Object.entries(entries)));
  }

  const listeners = new Map();
  let skipWaitingCalled = false;
  let clientsClaimed = false;

  const cachesApi = {
    async open(name) {
      if (!store.has(name)) store.set(name, new Map());
      const bucket = store.get(name);
      return {
        async put(req, res) {
          const key = typeof req === 'string' ? req : new URL(req.url).pathname;
          bucket.set(key, res);
        },
        async match(req) {
          const key = typeof req === 'string' ? req : new URL(req.url).pathname;
          return bucket.get(key);
        },
      };
    },
    async keys() {
      return Array.from(store.keys());
    },
    async delete(name) {
      return store.delete(name);
    },
    async match(req) {
      const key = typeof req === 'string' ? req : new URL(req.url).pathname;
      for (const bucket of store.values()) {
        if (bucket.has(key)) return bucket.get(key);
      }
      return undefined;
    },
  };

  class MockResponse {
    constructor(body, init = {}) {
      this._body = body;
      this.status = init.status ?? 200;
      this.type = init.type ?? 'basic';
      this.redirected = init.redirected ?? false;
      const rawHeaders = init.headers ?? {};
      this.headers = {
        get(k) {
          const lower = k.toLowerCase();
          for (const [hk, hv] of Object.entries(rawHeaders)) {
            if (hk.toLowerCase() === lower) return hv;
          }
          return null;
        },
      };
    }
    clone() {
      return this;
    }
    async text() {
      return String(this._body ?? '');
    }
    static error() {
      return new MockResponse('', { status: 0, type: 'error' });
    }
  }

  class MockRequest {
    constructor(url, init = {}) {
      this.url = url.startsWith('http') ? url : `https://amigobicho.test${url}`;
      this.method = (init.method || 'GET').toUpperCase();
      this.mode = init.mode || 'cors';
      this.credentials = init.credentials || 'same-origin';
    }
  }

  const selfObj = {
    location: { origin: 'https://amigobicho.test' },
    addEventListener(type, fn) {
      listeners.set(type, fn);
    },
    skipWaiting() {
      skipWaitingCalled = true;
      return Promise.resolve();
    },
    clients: {
      claim() {
        clientsClaimed = true;
        return Promise.resolve();
      },
    },
  };

  const sandbox = {
    self: selfObj,
    caches: cachesApi,
    fetch: fetchImpl || (async () => new MockResponse('ok')),
    Request: MockRequest,
    Response: MockResponse,
    URL,
    Set,
    Promise,
  };

  vm.createContext(sandbox);
  vm.runInContext(swSource, sandbox, { filename: 'public/sw.js' });

  return {
    store,
    MockRequest,
    MockResponse,
    get skipWaitingCalled() { return skipWaitingCalled; },
    get clientsClaimed() { return clientsClaimed; },
    getAllCachedEntries() {
      const entries = [];
      for (const [cacheName, bucket] of store.entries()) {
        for (const [key, res] of bucket.entries()) {
          entries.push({ cacheName, key, res });
        }
      }
      return entries;
    },
    async dispatchLifecycle(type, data = {}) {
      const fn = listeners.get(type);
      assert.ok(fn, `Missing SW listener: ${type}`);
      let waited = Promise.resolve();
      const evt = {
        data,
        waitUntil(p) { waited = Promise.resolve(p); },
      };
      fn(evt);
      await waited;
    },
    async dispatchFetch(request) {
      const fn = listeners.get('fetch');
      assert.ok(fn, 'Missing SW fetch listener');
      let responded = false;
      let responsePromise = null;
      const evt = {
        request,
        respondWith(p) {
          responded = true;
          responsePromise = Promise.resolve(p);
        },
      };
      fn(evt);
      return { responded, response: responded ? await responsePromise : null };
    },
  };
}

test('install precaches ONLY static public assets and stateless /offline; activate purges legacy v1.0.0/v1.1.0 caches', async () => {
  let MockResp;
  const harness = createSwHarness({
    initialCaches: {
      'ab-pwa-static-v1.0.0': { '/old.css': 'old' },
      'ab-pwa-static-v1.1.0': { '/img/editorial/hero-clinic.jpg': 'heavy-legacy' },
      'ab-pwa-public-v1.0.0': { '/': '<meta name="csrf-token" content="leaked">' },
      'external-unrelated-cache': { '/keep': 'preserve-me' },
    },
    fetchImpl: async (req) => {
      const pathname = new URL(req.url).pathname;
      if (pathname === '/offline') {
        return new MockResp('<html><body><h1>Você está offline</h1></body></html>', {
          status: 200,
          headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'public, max-age=3600' },
        });
      }
      return new MockResp('STATIC_ASSET:' + pathname, {
        status: 200,
        headers: { 'Content-Type': 'text/css', 'Cache-Control': 'public, max-age=3600' },
      });
    },
  });
  MockResp = harness.MockResponse;

  await harness.dispatchLifecycle('install');
  const staticBucket = harness.store.get('ab-pwa-static-v1.2.0');
  assert.ok(staticBucket, 'Expected ab-pwa-static-v1.2.0');
  assert.ok(staticBucket.has('/offline'));
  assert.ok(staticBucket.has('/css/pwa.css'));
  assert.ok(staticBucket.has('/css/portal-tailwind.css'));
  assert.ok(staticBucket.has('/vendor/fontawesome/css/all.min.css'));
  assert.ok(staticBucket.has('/manifest.webmanifest'));
  assert.equal(staticBucket.has('/'), false, 'Home HTML must never be precached');
  assert.equal(staticBucket.has('/loja'), false, 'Store HTML must never be precached');
  assert.equal(staticBucket.has('/instalar-app'), false, 'Session-dependent install HTML must never be precached');
  assert.equal(harness.skipWaitingCalled, false, 'install must not auto-skipWaiting');

  await harness.dispatchLifecycle('activate');
  assert.equal(harness.store.has('ab-pwa-static-v1.0.0'), false);
  assert.equal(harness.store.has('ab-pwa-static-v1.1.0'), false, 'Legacy v1.1.0 static cache must be purged on activate');
  assert.equal(harness.store.has('ab-pwa-public-v1.0.0'), false, 'Legacy public HTML cache must be purged on activate');
  assert.equal(harness.store.has('external-unrelated-cache'), true, 'Must never delete unrelated caches');
  assert.equal(harness.clientsClaimed, true);
});

test('HTML pages (/, /loja, /loja/produto/1, /instalar-app, /portal/*) with CSRF, cart or auth state are NEVER stored in Cache Storage', async () => {
  let MockResp;
  const harness = createSwHarness({
    fetchImpl: async (req) => {
      const pathname = new URL(req.url).pathname;
      return new MockResp(
        `<!DOCTYPE html><html><head><meta name="csrf-token" content="SECRET_CSRF_TOKEN_123"></head><body>Meu Portal · Ver Carrinho (3) · Helena PWA · ${pathname}</body></html>`,
        {
          status: 200,
          headers: {
            'Content-Type': 'text/html; charset=utf-8',
            'Cache-Control': 'public, max-age=300', // Mesmo se servidor retornasse public por engano, SW recusa HTML!
          },
        }
      );
    },
  });
  MockResp = harness.MockResponse;

  const htmlRoutes = [
    '/',
    '/loja',
    '/loja/produto/1',
    '/loja/carrinho',
    '/instalar-app',
    '/portal/dashboard',
    '/portal/pets/1/saude',
    '/portal/exams',
    '/portal/exams/anexos/9/baixar',
    '/portal/medical-records/4',
    '/portal/prescriptions/2/pdf',
    '/portal/invoices/10',
    '/portal/orders/7',
    '/portal/account',
    '/portal/login',
    '/admin',
    '/login',
    '/r/abc123',
  ];

  for (const p of htmlRoutes) {
    const req = new harness.MockRequest(p, { method: 'GET', mode: 'navigate' });
    const result = await harness.dispatchFetch(req);
    assert.equal(result.responded, true);
    const body = await result.response.text();
    assert.match(body, /SECRET_CSRF_TOKEN_123/);
  }

  // Inspeção efetiva do Cache Storage: ZERO entradas gravadas!
  assert.equal(harness.getAllCachedEntries().length, 0, 'No session/CSRF HTML may ever be stored in Cache Storage');
});

test('even /offline is REJECTED from cache if its response body accidentally contains csrf-token, _token or Set-Cookie', async () => {
  let MockResp;
  let variant = 0;
  const harness = createSwHarness({
    fetchImpl: async () => {
      variant++;
      if (variant === 1) {
        return new MockResp('<html><meta name="csrf-token" content="abc"></html>', {
          status: 200,
          headers: { 'Content-Type': 'text/html', 'Cache-Control': 'public' },
        });
      }
      if (variant === 2) {
        return new MockResp('<html><input name="_token" value="xyz"></html>', {
          status: 200,
          headers: { 'Content-Type': 'text/html', 'Cache-Control': 'public' },
        });
      }
      return new MockResp('<html>Offline limpo</html>', {
        status: 200,
        headers: { 'Content-Type': 'text/html', 'Cache-Control': 'public', 'Set-Cookie': 'session=leak' },
      });
    },
  });
  MockResp = harness.MockResponse;

  for (let i = 0; i < 3; i++) {
    await harness.dispatchFetch(new harness.MockRequest('/offline', { method: 'GET', mode: 'navigate' }));
  }

  assert.equal(harness.getAllCachedEntries().length, 0, 'Unsafe /offline with CSRF or Set-Cookie must never be cached');
});

test('public static assets (/css, /js, /img, /manifest.webmanifest) are cached in static cache and served cache-first', async () => {
  let networkCalls = 0;
  let MockResp;
  const harness = createSwHarness({
    fetchImpl: async (req) => {
      networkCalls++;
      return new MockResp('body{background:#FAF8F4}', {
        status: 200,
        headers: { 'Content-Type': 'text/css; charset=utf-8', 'Cache-Control': 'public, max-age=86400' },
      });
    },
  });
  MockResp = harness.MockResponse;

  const r1 = await harness.dispatchFetch(new harness.MockRequest('/css/amigobicho-design-system.css', { mode: 'no-cors' }));
  assert.equal(await r1.response.text(), 'body{background:#FAF8F4}');
  assert.equal(networkCalls, 1);

  const cached = harness.store.get('ab-pwa-static-v1.2.0')?.get('/css/amigobicho-design-system.css');
  assert.ok(cached, 'Static CSS asset must be stored in ab-pwa-static-v1.2.0');

  // Segunda leitura vem direto do cache (zero chamada de rede)
  const r2 = await harness.dispatchFetch(new harness.MockRequest('/css/amigobicho-design-system.css', { mode: 'no-cors' }));
  assert.equal(await r2.response.text(), 'body{background:#FAF8F4}');
  assert.equal(networkCalls, 1);
});

test('responses with no-store, private, no-cache, Set-Cookie, attachment, or text/html are NEVER cached even under /css or /js', async () => {
  let MockResp;
  let nextHeaders = {};
  const harness = createSwHarness({
    fetchImpl: async () => new MockResp('SENSITIVE_PAYLOAD', { status: 200, headers: nextHeaders }),
  });
  MockResp = harness.MockResponse;

  const forbiddenHeaderSets = [
    { 'Content-Type': 'text/css', 'Cache-Control': 'no-store' },
    { 'Content-Type': 'text/css', 'Cache-Control': 'private, max-age=60' },
    { 'Content-Type': 'text/css', 'Cache-Control': 'no-cache' },
    { 'Content-Type': 'text/css', 'Set-Cookie': 'amigobicho_session=secret' },
    { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename="laudo.pdf"' },
    { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'public' },
  ];

  for (let i = 0; i < forbiddenHeaderSets.length; i++) {
    nextHeaders = forbiddenHeaderSets[i];
    await harness.dispatchFetch(new harness.MockRequest(`/css/probe-${i}.css`, { mode: 'cors' }));
  }

  assert.equal(harness.getAllCachedEntries().length, 0);
});

test('POST, PUT, PATCH and DELETE requests bypass the Service Worker without interception or caching', async () => {
  const harness = createSwHarness();
  for (const method of ['POST', 'PUT', 'PATCH', 'DELETE']) {
    const req = new harness.MockRequest('/portal/checkout', { method });
    const result = await harness.dispatchFetch(req);
    assert.equal(result.responded, false, `${method} must never be intercepted by SW`);
  }
  assert.equal(harness.getAllCachedEntries().length, 0);
});

test('offline navigation to private or public session routes (/, /loja, /portal/exams) and /offline returns ONLY static /offline', async () => {
  const dummy = createSwHarness();
  const offlineResp = new dummy.MockResponse('STATIC_PUBLIC_OFFLINE_ONLY', {
    status: 200,
    headers: { 'Content-Type': 'text/html; charset=utf-8' },
  });

  const harness = createSwHarness({
    initialCaches: {
      'ab-pwa-static-v1.2.0': { '/offline': offlineResp },
    },
    fetchImpl: async () => { throw new Error('Network offline'); },
  });

  for (const route of ['/portal/dashboard', '/portal/exams', '/', '/loja', '/offline']) {
    const result = await harness.dispatchFetch(new harness.MockRequest(route, { method: 'GET', mode: 'navigate' }));
    assert.equal(result.responded, true);
    assert.equal(await result.response.text(), 'STATIC_PUBLIC_OFFLINE_ONLY');
  }
});

test('CLEAR_PRIVATE_STATE purges any non-static ab-pwa-* caches on logout and SKIP_WAITING activates only on explicit message', async () => {
  const harness = createSwHarness({
    initialCaches: {
      'ab-pwa-static-v1.2.0': { '/offline': 'ok' },
      'ab-pwa-unexpected-runtime': { '/leaked': 'bad' },
      'other-origin-cache': { '/untouched': 'keep' },
    },
  });

  assert.equal(harness.skipWaitingCalled, false);
  await harness.dispatchLifecycle('message', { type: 'CLEAR_PRIVATE_STATE' });
  assert.equal(harness.store.has('ab-pwa-unexpected-runtime'), false);
  assert.equal(harness.store.has('ab-pwa-static-v1.2.0'), true);
  assert.equal(harness.store.has('other-origin-cache'), true);

  await harness.dispatchLifecycle('message', { type: 'SKIP_WAITING' });
  assert.equal(harness.skipWaitingCalled, true);
});

test('self-hosted /vendor/fontawesome/ assets are cached cache-first while HTML/private responses under /vendor are still rejected', async () => {
  let MockResp;
  let calls = 0;
  const harness = createSwHarness({
    fetchImpl: async (req) => {
      calls++;
      const pathname = new URL(req.url).pathname;
      if (pathname.endsWith('.html')) {
        return new MockResp('<html>forbidden</html>', {
          status: 200,
          headers: { 'Content-Type': 'text/html', 'Cache-Control': 'public' },
        });
      }
      return new MockResp('WOFF2_BINARY', {
        status: 200,
        headers: { 'Content-Type': 'font/woff2', 'Cache-Control': 'public, max-age=31536000' },
      });
    },
  });
  MockResp = harness.MockResponse;

  const fontReq = new harness.MockRequest('/vendor/fontawesome/webfonts/fa-solid-900.woff2', { mode: 'cors' });
  const r1 = await harness.dispatchFetch(fontReq);
  assert.equal(await r1.response.text(), 'WOFF2_BINARY');
  assert.equal(calls, 1);

  const r2 = await harness.dispatchFetch(fontReq);
  assert.equal(await r2.response.text(), 'WOFF2_BINARY');
  assert.equal(calls, 1, 'Second font read must come from static cache');

  await harness.dispatchFetch(new harness.MockRequest('/vendor/fontawesome/evil.html', { mode: 'cors' }));
  assert.equal(harness.store.get('ab-pwa-static-v1.2.0')?.has('/vendor/fontawesome/evil.html'), false);
});

test('pwa.js suppresses automatic location.reload() on initial controllerchange without user update action', async () => {
  const pwaPath = path.resolve(process.cwd(), 'public', 'js', 'pwa.js');
  const pwaSource = fs.readFileSync(pwaPath, 'utf8');

  const swListeners = {};
  const winListeners = {};
  let reloadCount = 0;

  const sandbox = {
    window: {
      location: { pathname: '/', reload() { reloadCount += 1; } },
      matchMedia: () => ({ matches: false }),
      addEventListener: (ev, cb) => { winListeners[ev] = cb; },
    },
    document: {
      documentElement: {},
      body: null,
      addEventListener: () => {},
      querySelector: () => null,
      querySelectorAll: () => [],
      getElementById: () => null,
      createElement: () => ({ style: {}, setAttribute() {}, appendChild() {}, addEventListener() {} }),
    },
    navigator: {
      onLine: true,
      userAgent: 'node-test',
      serviceWorker: {
        controller: null,
        addEventListener: (ev, cb) => { swListeners[ev] = cb; },
        register: () => Promise.resolve({ addEventListener() {} }),
      },
    },
    setTimeout,
    clearTimeout,
    URL,
    Event: class {},
  };
  sandbox.self = sandbox.window;
  sandbox.globalThis = sandbox;

  vm.createContext(sandbox);
  vm.runInContext(pwaSource, sandbox, { filename: 'pwa.js' });

  assert.equal(typeof winListeners.load, 'function');
  winListeners.load();
  await Promise.resolve();

  assert.equal(typeof swListeners.controllerchange, 'function');
  swListeners.controllerchange();
  assert.equal(reloadCount, 0, 'First-visit clients.claim() must not trigger window.location.reload()');
});
