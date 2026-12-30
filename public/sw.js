/*
 * Service worker Educore (PRD-016 NT-1): hanya menampilkan push dan membuka halamannya.
 * Sengaja TIDAK menyimpan halaman untuk dipakai offline, supaya data santri tidak tertinggal di perangkat (§4).
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) =>
    event.waitUntil(self.clients.claim()),
);

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch {
        // Isi tidak terbaca: tetap tampilkan pemberitahuan umum, browser mewajibkannya.
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Educore', {
            body: data.body || 'Ada pemberitahuan baru.',
            icon: '/icons/icon-192.png',
            badge: '/icons/badge-96.png',
            tag: data.tag,
            lang: 'id',
            data: { url: data.url },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Hanya alamat di aplikasi ini. Selalu jendela baru: isian yang belum disimpan di jendela lama tidak hilang.
    const target = new URL(
        event.notification.data?.url || '/notifikasi',
        self.location.origin,
    );

    event.waitUntil(
        self.clients.openWindow(
            target.origin === self.location.origin ? target.href : '/',
        ),
    );
});
