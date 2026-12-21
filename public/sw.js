/*
 * Service worker de Clover: solo recibe notificaciones y abre su enlace.
 * No guarda nada en caché ni intercepta peticiones.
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
        data = { body: event.data ? event.data.text() : '' };
    }

    const title = data.title || 'Clover';

    event.waitUntil(
        self.registration.showNotification(title, {
            body: data.body || '',
            // Sin imagen grande: Android ya muestra el icono de la app y la
            // repetiría a la derecha. La insignia de la barra de estado es una
            // silueta blanca sobre transparente, como pide Android.
            ...(data.icon ? { icon: data.icon } : {}),
            badge: data.badge || '/icons/badge-96.png',
            // La nueva sustituye a la anterior con la misma etiqueta: una por sesión
            // y otra por cada juego (votación, resultado y partida).
            tag: data.tag || 'clover',
            renotify: true,
            data: { url: data.url || '/' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const target = new URL(
        event.notification.data?.url || '/',
        self.location.origin,
    );

    // Solo se abren enlaces de la propia app.
    if (target.origin !== self.location.origin) {
        return;
    }

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({
                type: 'window',
                includeUncontrolled: true,
            });

            // Reutiliza una ventana abierta de la app; si no se puede, abre otra.
            for (const client of windows) {
                try {
                    const focused = await client.focus();

                    return await focused.navigate(target.href);
                } catch {
                    // Ventana no controlada por este service worker.
                }
            }

            return self.clients.openWindow(target.href);
        })(),
    );
});
