/* ==========================================================================
   AMIGO BICHO — SERVICE WORKER PWA (FASE 5 — CORREÇÃO DE SEGURANÇA v1.1.0)
   Política Estrita:
   - NENHUM HTML dependente de sessão, CSRF, carrinho ou autenticação é
     armazenado em cache (incluindo /, /loja, /instalar-app e /portal/*).
   - Cache exclusivo para recursos estáticos públicos (CSS, JS, imagens,
     ícones, manifesto) e a página estática pública /offline (sem CSRF/sessão).
   - Todas as navegações HTML são Network-Only com fallback exclusivamente
     para /offline estático e sem dados de usuário.
   - Mutações (POST, PUT, PATCH, DELETE) nunca são interceptadas ou cacheadas.
   ========================================================================== */

const PWA_VERSION = 'v1.2.0';
const CACHE_PREFIX = 'ab-pwa-';
const STATIC_CACHE = `${CACHE_PREFIX}static-${PWA_VERSION}`;

const OFFLINE_URL = '/offline';

const STATIC_PRECACHE_URLS = [
  OFFLINE_URL,
  '/manifest.webmanifest',
  '/css/amigobicho-design-system.css',
  '/css/portal-tailwind.css',
  '/css/portal.css',
  '/css/pwa.css',
  '/vendor/fontawesome/css/all.min.css',
  '/js/pwa.js',
  '/img/logo-amigobicho-sm.webp',
  '/img/pwa/icon-192.png',
  '/img/pwa/icon-512.png',
  '/img/pwa/apple-touch-icon.png',
  '/img/editorial/hero-clinic.webp',
  '/img/editorial/pet-spa.webp',
  '/img/editorial/store-editorial.webp',
];

const STATIC_ASSET_PREFIXES = [
  '/css/',
  '/js/',
  '/img/',
  '/vendor/fontawesome/',
];

const STATIC_EXACT_FILES = new Set([
  '/manifest.webmanifest',
  '/favicon.ico',
  '/amigo-bicho.ico',
]);

function isStaticAssetPath(pathname) {
  if (STATIC_EXACT_FILES.has(pathname)) {
    return true;
  }
  return STATIC_ASSET_PREFIXES.some((prefix) => pathname.startsWith(prefix));
}

function hasForbiddenCacheHeaders(response) {
  const cacheControl = (response.headers.get('Cache-Control') || '').toLowerCase();
  if (
    cacheControl.includes('no-store') ||
    cacheControl.includes('private') ||
    cacheControl.includes('no-cache')
  ) {
    return true;
  }

  const disposition = (response.headers.get('Content-Disposition') || '').toLowerCase();
  if (disposition.includes('attachment')) {
    return true;
  }

  if (response.headers.get('Set-Cookie')) {
    return true;
  }

  return false;
}

function isCacheableStaticAssetResponse(response) {
  if (!response || response.status !== 200 || response.type !== 'basic' || response.redirected) {
    return false;
  }

  if (hasForbiddenCacheHeaders(response)) {
    return false;
  }

  // Nenhuma resposta HTML é aceita no cache em tempo de execução
  const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
  if (contentType.includes('text/html')) {
    return false;
  }

  return true;
}

async function isSafeOfflineShellResponse(response) {
  if (!response || response.status !== 200 || response.type !== 'basic' || response.redirected) {
    return false;
  }

  if (hasForbiddenCacheHeaders(response)) {
    return false;
  }

  try {
    const body = await response.clone().text();
    if (/csrf-token|name=["']_token["']|data-portal-logged-out/i.test(body)) {
      return false;
    }
  } catch (e) {
    return false;
  }

  return true;
}

function fallbackOfflineResponse() {
  return caches.match(OFFLINE_URL).then((offline) => {
    if (offline) {
      return offline;
    }
    return new Response(
      '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sem conexão — Amigo Bicho</title></head><body style="font-family:sans-serif;background:#FAF8F4;color:#163026;padding:2rem;text-align:center;"><h1>Você está sem conexão</h1><p>Conecte-se à internet para acessar o Amigo Bicho com segurança.</p><button onclick="location.reload()">Tentar novamente</button></body></html>',
      {
        status: 503,
        headers: {
          'Content-Type': 'text/html; charset=utf-8',
          'Cache-Control': 'no-store',
        },
      }
    );
  });
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE).then(async (cache) => {
      await Promise.allSettled(
        STATIC_PRECACHE_URLS.map(async (url) => {
          const response = await fetch(new Request(url, { credentials: 'omit', cache: 'reload' }));
          if (url === OFFLINE_URL) {
            if (await isSafeOfflineShellResponse(response)) {
              await cache.put(OFFLINE_URL, response.clone());
            }
            return;
          }
          if (isCacheableStaticAssetResponse(response)) {
            await cache.put(url, response.clone());
          }
        })
      );
    })
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key.startsWith(CACHE_PREFIX) && key !== STATIC_CACHE)
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  const data = event.data || {};

  if (data.type === 'SKIP_WAITING') {
    self.skipWaiting();
    return;
  }

  if (data.type === 'CLEAR_PRIVATE_STATE') {
    // Limpa qualquer cache não-estático gerenciado pelo prefixo ab-pwa- (defesa em profundidade)
    event.waitUntil(
      caches.keys().then((keys) =>
        Promise.all(
          keys
            .filter((key) => key.startsWith(CACHE_PREFIX) && key !== STATIC_CACHE)
            .map((key) => caches.delete(key))
        )
      )
    );
  }
});

self.addEventListener('fetch', (event) => {
  const request = event.request;

  // 1. Nunca interceptar métodos de mutação (POST, PUT, PATCH, DELETE)
  if (!request || request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);

  // 2. Nunca armazenar nem interceptar origens externas
  if (url.origin !== self.location.origin) {
    return;
  }

  // 3. Apenas a página /offline estática precacheada pode ser servida offline diretamente
  if (url.pathname === OFFLINE_URL && request.mode === 'navigate') {
    event.respondWith(
      fetch(new Request(OFFLINE_URL, { credentials: 'omit' }))
        .then(async (response) => {
          if (await isSafeOfflineShellResponse(response)) {
            const cache = await caches.open(STATIC_CACHE);
            cache.put(OFFLINE_URL, response.clone());
          }
          return response;
        })
        .catch(() => fallbackOfflineResponse())
    );
    return;
  }

  // 4. Recursos estáticos públicos (CSS, JS, imagens, ícones, manifesto): Cache-First rigoroso
  if (isStaticAssetPath(url.pathname) && request.mode !== 'navigate') {
    event.respondWith(
      caches.match(request).then(async (cached) => {
        if (cached) {
          return cached;
        }
        const response = await fetch(request);
        if (isCacheableStaticAssetResponse(response)) {
          const cache = await caches.open(STATIC_CACHE);
          cache.put(request, response.clone());
        }
        return response;
      })
    );
    return;
  }

  // 5. TODAS as demais páginas HTML (/, /loja, /instalar-app, /portal/*, /admin/*, etc.)
  //    são estritamente NETWORK-ONLY (ZERO armazenamento em Cache Storage).
  //    Quando offline, navegação cai exclusivamente na página estática pública /offline.
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(() => fallbackOfflineResponse())
    );
    return;
  }

  // 6. APIs, downloads, Livewire, JSONs e quaisquer outras requisições GET:
  //    bypass total (network-only nativo do navegador, nunca armazenado em cache).
});
