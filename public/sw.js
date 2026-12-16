/* ==========================================================================
   AMIGO BICHO — SERVICE WORKER PWA (FASE 5)
   Política: Privacidade e Segurança acima de conveniência offline.
   - Cache estrito apenas para recursos públicos e estáticos explicitamente permitidos.
   - ZERO cache para /portal/*, /api/*, /admin/*, login/logout, exames, receitas,
     faturas, pedidos, carrinho, downloads ou qualquer resposta private/no-store.
   ========================================================================== */

const PWA_VERSION = 'v1.0.0';
const CACHE_PREFIX = 'ab-pwa-';
const STATIC_CACHE = `${CACHE_PREFIX}static-${PWA_VERSION}`;
const PUBLIC_CACHE = `${CACHE_PREFIX}public-${PWA_VERSION}`;

const OFFLINE_URL = '/offline';

const STATIC_PRECACHE_URLS = [
  OFFLINE_URL,
  '/instalar-app',
  '/manifest.webmanifest',
  '/css/amigobicho-design-system.css',
  '/css/portal.css',
  '/css/pwa.css',
  '/js/pwa.js',
  '/img/logo-amigobicho.png',
  '/img/pwa/icon-192.png',
  '/img/pwa/icon-512.png',
  '/img/pwa/apple-touch-icon.png',
  '/img/editorial/hero-clinic.jpg',
  '/img/editorial/pet-spa.jpg',
  '/img/editorial/store-editorial.jpg',
];

const PUBLIC_HTML_ALLOWLIST = new Set([
  '/',
  '/loja',
  '/instalar-app',
  '/offline',
]);

const STATIC_ASSET_PREFIXES = [
  '/css/',
  '/js/',
  '/img/',
];

const STATIC_EXACT_FILES = new Set([
  '/manifest.webmanifest',
  '/favicon.ico',
  '/amigo-bicho.ico',
]);

const PRIVATE_OR_SENSITIVE_PREFIXES = [
  '/portal',
  '/api',
  '/admin',
  '/login',
  '/logout',
  '/register',
  '/forgot-password',
  '/reset-password',
  '/password',
  '/verify-email',
  '/confirm-password',
  '/session',
  '/livewire',
  '/sanctum',
  '/online-store',
  '/loja/carrinho',
  '/pwa/health',
  '/r/',
  '/dashboard',
  '/tutors',
  '/pets',
  '/appointments',
  '/invoices',
  '/medical-records',
  '/exams',
  '/prescriptions',
  '/vaccinations',
  '/users',
  '/roles',
  '/settings',
  '/configuracoes',
  '/relatorios',
  '/estoque',
  '/pdv',
  '/docs',
  '/up',
];

function isPrivateOrSensitivePath(pathname) {
  const normalized = (pathname || '/').toLowerCase();
  return PRIVATE_OR_SENSITIVE_PREFIXES.some((prefix) => {
    if (prefix.endsWith('/')) {
      return normalized.startsWith(prefix);
    }
    return normalized === prefix || normalized.startsWith(prefix + '/');
  });
}

function isStaticAssetPath(pathname) {
  if (STATIC_EXACT_FILES.has(pathname)) {
    return true;
  }
  return STATIC_ASSET_PREFIXES.some((prefix) => pathname.startsWith(prefix));
}

function isPublicHtmlAllowed(pathname) {
  if (PUBLIC_HTML_ALLOWLIST.has(pathname)) {
    return true;
  }
  return /^\/loja\/produto\/\d+$/.test(pathname);
}

function isCacheablePublicResponse(response) {
  if (!response || response.status !== 200 || response.type !== 'basic' || response.redirected) {
    return false;
  }

  const cacheControl = (response.headers.get('Cache-Control') || '').toLowerCase();
  if (cacheControl.includes('no-store') || cacheControl.includes('private')) {
    return false;
  }

  const disposition = (response.headers.get('Content-Disposition') || '').toLowerCase();
  if (disposition.includes('attachment')) {
    return false;
  }

  return true;
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE).then(async (cache) => {
      await Promise.allSettled(
        STATIC_PRECACHE_URLS.map(async (url) => {
          const response = await fetch(new Request(url, { credentials: 'omit', cache: 'reload' }));
          if (isCacheablePublicResponse(response)) {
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
          .filter((key) => key.startsWith(CACHE_PREFIX) && key !== STATIC_CACHE && key !== PUBLIC_CACHE)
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

  // Nunca interceptar métodos de mutação (POST, PUT, PATCH, DELETE)
  if (!request || request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);

  // Nunca armazenar nem interceptar origens externas
  if (url.origin !== self.location.origin) {
    return;
  }

  // 1. ROTAS PRIVADAS, CLÍNICAS, AUTENTICAÇÃO, APIs E FINANCEIRO: NETWORK-ONLY ESTRITO
  if (isPrivateOrSensitivePath(url.pathname)) {
    if (request.mode === 'navigate') {
      event.respondWith(
        fetch(request).catch(async () => {
          const offline = await caches.match(OFFLINE_URL);
          if (offline) {
            return offline;
          }
          return new Response(
            '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sem conexão — Amigo Bicho</title></head><body style="font-family:sans-serif;background:#FAF8F4;color:#163026;padding:2rem;text-align:center;"><h1>Você está sem conexão</h1><p>Esta área do Amigo Bicho exige conexão com a internet por segurança.</p><button onclick="location.reload()">Tentar novamente</button></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
          );
        })
      );
    }
    return;
  }

  // 2. RECURSOS ESTÁTICOS PÚBLICOS (CSS, JS, IMAGENS, MANIFESTO): CACHE-FIRST CONTROLADO
  if (isStaticAssetPath(url.pathname)) {
    event.respondWith(
      caches.match(request).then(async (cached) => {
        if (cached) {
          return cached;
        }
        const response = await fetch(request);
        if (isCacheablePublicResponse(response)) {
          const cache = await caches.open(STATIC_CACHE);
          cache.put(request, response.clone());
        }
        return response;
      })
    );
    return;
  }

  // 3. PÁGINAS PÚBLICAS EXPLICITAMENTE AUTORIZADAS: NETWORK-FIRST COM FALLBACK SEGURO
  if (request.mode === 'navigate' && isPublicHtmlAllowed(url.pathname)) {
    event.respondWith(
      fetch(request)
        .then(async (response) => {
          if (isCacheablePublicResponse(response)) {
            const cache = await caches.open(PUBLIC_CACHE);
            cache.put(url.pathname, response.clone());
          }
          return response;
        })
        .catch(async () => {
          const cachedPublic = await caches.match(url.pathname);
          if (cachedPublic) {
            return cachedPublic;
          }
          const offline = await caches.match(OFFLINE_URL);
          return offline || Response.error();
        })
    );
    return;
  }

  // 4. DEMAIS ROTAS DESCONHECIDAS: NETWORK-ONLY (COM FALLBACK OFFLINE APENAS PARA NAVEGAÇÃO)
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(async () => {
        const offline = await caches.match(OFFLINE_URL);
        return offline || Response.error();
      })
    );
  }
});
