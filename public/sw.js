/*
 * Service worker de Viatges (webapp instal·lable, 0.14.0).
 *
 * Només desa al dispositiu els fitxers estàtics de /assets/ (CSS, JS, fonts, icones) i la pàgina
 * «sense connexió». Les pàgines amb dades de la família sempre es demanen al servidor i mai es desen.
 * La versió arriba a l'URL de registre (/sw.js?v=X.Y.Z): cada actualització per OTA crea una memòria
 * nova i esborra l'anterior.
 */
'use strict';

const VERSION = new URL(self.location.href).searchParams.get('v') || '0';
const CACHE = 'viatges-' + VERSION;
const OFFLINE = '/app/sense-connexio';
const LANGS = ['ca', 'es'];
// Idioma de l'últim usuari (l'envia pwa.js): la pàgina sense connexió es mostra en aquest idioma.
const LANG_KEY = '/app/idioma-desat';

self.addEventListener('install', function (event) {
  event.waitUntil((async function () {
    const cache = await caches.open(CACHE);
    const assets = new Set();
    for (const lang of LANGS) {
      const url = OFFLINE + '?lang=' + lang;
      const page = await fetch(url, { credentials: 'omit', cache: 'no-store' });
      if (!page.ok) {
        throw new Error('No s\'ha pogut desar la pàgina sense connexió');
      }
      const html = await page.clone().text();
      await cache.put(url, page);
      collect(html, assets);
    }
    await cache.addAll(Array.from(assets));
    await self.skipWaiting();
  })());
});

/** Fitxers de /assets/ que fa servir una pàgina (amb la seva versió ?v=). */
function collect(html, assets) {
  for (const match of html.matchAll(/(?:href|src)="(\/assets\/[^"]+)"/g)) {
    // Sense el #fragment (p. ex. el sprite d'icones surt diverses vegades): addAll no admet repetits.
    assets.add(match[1].replace(/&amp;/g, '&').split('#')[0]);
  }
}

self.addEventListener('message', function (event) {
  const lang = event.data && event.data.lang;
  if (LANGS.includes(lang)) {
    event.waitUntil(caches.open(CACHE).then(function (cache) {
      return cache.put(LANG_KEY, new Response(lang));
    }));
  }
});

async function offlinePage() {
  const saved = await caches.match(LANG_KEY);
  const lang = saved ? await saved.text() : 'ca';
  return (await caches.match(OFFLINE + '?lang=' + (LANGS.includes(lang) ? lang : 'ca'))) || Response.error();
}

self.addEventListener('activate', function (event) {
  event.waitUntil((async function () {
    for (const name of await caches.keys()) {
      if (name.startsWith('viatges-') && name !== CACHE) {
        await caches.delete(name);
      }
    }
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', function (event) {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin) {
    return;
  }
  if (request.mode === 'navigate') {
    // Pàgines: sempre del servidor; sense xarxa, la pàgina «sense connexió».
    event.respondWith(fetch(request).catch(offlinePage));
    return;
  }
  if (url.pathname.startsWith('/assets/')) {
    // Fitxers estàtics (porten la versió a l'URL): primer la memòria del dispositiu.
    event.respondWith((async function () {
      const cached = await caches.match(request);
      if (cached) {
        return cached;
      }
      const response = await fetch(request);
      if (response.ok && response.type === 'basic') {
        const cache = await caches.open(CACHE);
        await cache.put(request, response.clone());
      }
      return response;
    })());
  }
});
