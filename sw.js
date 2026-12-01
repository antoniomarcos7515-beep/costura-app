// Service worker: guarda o "casco" do app para abrir rápido e sem tela branca.
// Os dados (api.php) NUNCA são guardados aqui: sempre vêm do banco de dados.
const V = 'encomendas-v2';
const SHELL = ['./', './index.html', './manifest.webmanifest', './icon-192.png', './icon-512.png', './apple-touch-icon.png', './logo.png', './favicon.png'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(V).then(c => c.addAll(SHELL)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== V).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET') return;
  if (url.hostname === 'api.github.com') return; // dados do GitHub: sempre rede
  if (url.pathname.endsWith('/api.php') || url.pathname.endsWith('api.php')) return; // dados: sempre rede
  // página: tenta a rede (pega atualizações) e cai no cache se estiver offline
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then(r => { caches.open(V).then(c => c.put('./index.html', r.clone())); return r; })
      .catch(() => caches.match('./index.html')));
    return;
  }
  // demais arquivos (ícones, biblioteca do QR Code): cache primeiro
  e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(r => {
    if (r && (r.ok || r.type === 'opaque')) caches.open(V).then(c => c.put(req, r.clone()));
    return r;
  })));
});
