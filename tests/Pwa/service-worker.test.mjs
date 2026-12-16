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

test('install precaches static public assets and activate deletes ONLY outdated ab-pwa-* caches', async () => {
  const harness = createSwHarness({
    initialCaches: {
      'ab-pwa-static-v0.1': { '/old.css': 'old' },
      'ab-pwa-public-v0.1': { '/': 'old-home' },
      'external-unrelated-cache': { '/keep': 'preserve-me' },
    },
    fetchImpl: async (req) => new (createSwHarness().MockResponse)('asset:' + req.url, {
      status: 200,
      headers: { 'Cache-Control': 'public, max-age=3600' },
    }),
  });

  await harness.dispatchLifecycle('install');
  assert.ok(harness.store.has('ab-pwa-static-v1.0.0'));
  assert.ok(harness.store.get('ab-pwa-static-v1.0.0').has('/offline'));
  assert.ok(harness.store.get('ab-pwa-static-v1.0.0').has('/css/pwa.css'));
  assert.equal(harness.skipWaitingCalled, false, 'install must not auto-skipWaiting');

  await harness.dispatchLifecycle('activate');
  assert.equal(harness.store.has('ab-pwa-static-v0.1'), false);
  assert.equal(harness.store.has('ab-pwa-public-v0.1'), false);
  assert.equal(harness.store.has('external-unrelated-cache'), true, 'must never delete unrelated caches');
  assert.equal(harness.clientsClaimed, true);
});

test('private, clinical, auth, cart, and API routes are NEVER stored in Cache Storage', async () => {
  let MockResp;
  const harness = createSwHarness({
    fetchImpl: async (req) => new MockResp('PRIVATE_SECRET:' + req.url, {
      status: 200,
      headers: { 'Cache-Control': 'public' }, // mesmo se header viesse permissivo, blacklist por rota bloqueia!
    }),
  });
  MockResp = harness.MockResponse;

  const forbiddenPaths = [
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
    '/loja/carrinho',
    '/api/payments/webhook',
    '/admin',
    '/login',
    '/r/abc123',
  ];

  for (const p of forbiddenPaths) {
    const req = new harness.MockRequest(p, { method: 'GET', mode: 'navigate' });
    const result = await harness.dispatchFetch(req);
    assert.equal(result.responded, true);
    assert.match(await result.response.text(), /PRIVATE_SECRET/);
  }

  for (const [name, bucket] of harness.store.entries()) {
    assert.equal(bucket.size, 0, `Private route leaked into cache ${name}`);
  }
});

test('POST/PUT/DELETE mutations are never intercepted or cached by Service Worker', async () => {
  const harness = createSwHarness();
  for (const method of ['POST', 'PUT', 'PATCH', 'DELETE']) {
    const req = new harness.MockRequest('/portal/checkout', { method });
    const result = await harness.dispatchFetch(req);
    assert.equal(result.responded, false, `${method} must bypass Service Worker`);
  }
});

test('offline navigation to private portal falls back ONLY to public /offline page (zero private data)', async () => {
  const dummy = createSwHarness();
  const offlineResp = new dummy.MockResponse('STATIC_OFFLINE_PAGE', { status: 200 });

  const harness = createSwHarness({
    initialCaches: {
      'ab-pwa-static-v1.0.0': { '/offline': offlineResp },
    },
    fetchImpl: async () => { throw new Error('Network offline'); },
  });

  const req = new harness.MockRequest('/portal/exams', { method: 'GET', mode: 'navigate' });
  const result = await harness.dispatchFetch(req);
  assert.equal(result.responded, true);
  assert.equal(await result.response.text(), 'STATIC_OFFLINE_PAGE');
});

test('public / page uses network-first with offline fallback and CLEAR_PRIVATE_STATE purges runtime cache on logout', async () => {
  let online = true;
  let MockResp;
  const harness = createSwHarness({
    initialCaches: {
      'ab-pwa-static-v1.0.0': {},
    },
    fetchImpl: async () => {
      if (!online) throw new Error('offline');
      return new MockResp('PUBLIC_HOME_HTML', {
        status: 200,
        headers: { 'Cache-Control': 'public, max-age=300' },
      });
    },
  });
  MockResp = harness.MockResponse;

  // Online visit caches public home
  const res1 = await harness.dispatchFetch(new harness.MockRequest('/', { mode: 'navigate' }));
  assert.equal(await res1.response.text(), 'PUBLIC_HOME_HTML');
  assert.ok(harness.store.get('ab-pwa-public-v1.0.0')?.has('/'));

  // Offline visit serves cached public home
  online = false;
  const res2 = await harness.dispatchFetch(new harness.MockRequest('/', { mode: 'navigate' }));
  assert.equal(await res2.response.text(), 'PUBLIC_HOME_HTML');

  // Logout message purges runtime public cache while preserving static cache
  await harness.dispatchLifecycle('message', { type: 'CLEAR_PRIVATE_STATE' });
  assert.equal(harness.store.has('ab-pwa-public-v1.0.0'), false);
  assert.equal(harness.store.has('ab-pwa-static-v1.0.0'), true);
});

test('SKIP_WAITING message triggers controlled update only when explicitly invoked', async () => {
  const harness = createSwHarness();
  assert.equal(harness.skipWaitingCalled, false);
  await harness.dispatchLifecycle('message', { type: 'SKIP_WAITING' });
  assert.equal(harness.skipWaitingCalled, true);
});

test('responses with no-store, private, or Content-Disposition attachment are never cached even on static paths', async () => {
  let MockResp;
  let nextHeaders = {};
  const harness = createSwHarness({
    fetchImpl: async () => new MockResp('SENSITIVE_BODY', { status: 200, headers: nextHeaders }),
  });
  MockResp = harness.MockResponse;

  for (const headers of [
    { 'Cache-Control': 'no-store' },
    { 'Cache-Control': 'private, max-age=60' },
    { 'Content-Disposition': 'attachment; filename="laudo.pdf"' },
  ]) {
    nextHeaders = headers;
    await harness.dispatchFetch(new harness.MockRequest('/css/dynamic-check.css'));
  }

  const staticBucket = harness.store.get('ab-pwa-static-v1.0.0');
  assert.equal(staticBucket ? staticBucket.size : 0, 0);
});
