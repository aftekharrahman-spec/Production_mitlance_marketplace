/* eslint-disable no-restricted-globals */
self.addEventListener('push', (event) => {
    let data = {};
    if (event.data) {
        try {
            data = event.data.json();
        } catch {
            data = { title: 'Mitlance Notification', body: event.data.text() };
        }
    }

    const title = data.title || 'Mitlance Notification';
    const options = {
        body: data.body || '',
        icon: data.icon || '/logo.svg',
        badge: data.badge || '/logo.svg',
        tag: data.tag || 'mitlance-alert',
        renotify: true,
        data: {
            url: data.url || '/dashboard',
        },
    };

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || '/dashboard';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientsList) => {
            for (const client of clientsList) {
                if ('focus' in client) {
                    client.focus();
                    if ('navigate' in client) {
                        return client.navigate(targetUrl);
                    }
                    return client;
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
            return undefined;
        }),
    );
});
