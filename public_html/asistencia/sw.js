// Solo guarda el aviso de "sin conexión". Los registros siempre se piden al servidor.
const C = 'asistencia-1';
self.addEventListener('install', (ev) => { ev.waitUntil(caches.open(C).then((c) => c.add('/sin-conexion.html')).then(() => self.skipWaiting())); });
self.addEventListener('activate', (ev) => { ev.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x !== C).map((x) => caches.delete(x)))).then(() => self.clients.claim())); });
self.addEventListener('fetch', (ev) => {
  if (ev.request.mode === 'navigate' && ev.request.method === 'GET') ev.respondWith(fetch(ev.request).catch(() => caches.match('/sin-conexion.html')));
});
