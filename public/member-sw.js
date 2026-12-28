self.addEventListener('push', event => {
    let data = {};
    try {
        data = event.data?.json() || {};
    } catch {}
    const title = data.title || 'Training SME';
    const body = data.body || 'Buka portal untuk melihat detail.';
    const url = typeof data.url === 'string' && data.url.startsWith('/') && !data.url.startsWith('//')
        ? data.url
        : '/member/kepatuhan';
    event.waitUntil(self.registration.showNotification(title, {
        body,
        icon: '/images/pwa/training-sme-192.png',
        data: { url },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const target = event.notification.data?.url;
    const url = typeof target === 'string' && target.startsWith('/') && !target.startsWith('//')
        ? target
        : '/member/kepatuhan';
    event.waitUntil(self.clients.openWindow(url));
});

self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET' || request.mode !== 'navigate') return;

    const { origin, pathname } = new URL(request.url);
    const isPortal = pathname === '/' || pathname === '/member' || pathname.startsWith('/member/');
    const isWorkspace = pathname === '/member/kelola' || pathname.startsWith('/member/kelola/');
    if (origin !== self.location.origin || !isPortal || isWorkspace) return;

    event.respondWith(fetch(request, { cache: 'no-store' }).catch(() => new Response(
        '<!doctype html><html lang="id"><meta charset="utf-8">' +
        '<meta name="viewport" content="width=device-width,initial-scale=1">' +
        '<title>Koneksi terputus | Training SME</title>' +
        '<style>body{max-width:32rem;margin:4rem auto;padding:0 1.5rem;font:1rem/1.6 system-ui;color:#10263e;background:#f3f6fb}h1{font-size:1.6rem;line-height:1.2}a{color:#00579b}</style>' +
        '<main><h1>Portal belum bisa dihubungi</h1><p>Periksa koneksi, lalu buka kembali Training SME.</p>' +
        '<p><a href="/">Kembali ke Training SME</a></p></main></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } },
    )));
});
