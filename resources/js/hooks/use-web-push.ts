import { readCsrfHeaders } from '@/lib/csrf';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const buffer = new ArrayBuffer(rawData.length);
    const outputArray = new Uint8Array(buffer);
    for (let i = 0; i < rawData.length; i += 1) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

export function useWebPush() {
    const { push } = usePage<SharedData>().props;
    const [supported, setSupported] = useState(false);
    const [permission, setPermission] = useState<NotificationPermission>('default');
    const [currentEndpoint, setCurrentEndpoint] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const enabled = Boolean(push?.enabled && push?.vapid_public_key);

    const syncExisting = useCallback(async () => {
        if (typeof window === 'undefined' || !('serviceWorker' in navigator) || !('PushManager' in window)) {
            return;
        }
        setSupported(true);
        if ('Notification' in window) {
            setPermission(Notification.permission);
        }
        try {
            const registration = await navigator.serviceWorker.getRegistration('/sw.js');
            if (!registration) {
                setCurrentEndpoint(null);
                return;
            }
            const sub = await registration.pushManager.getSubscription();
            setCurrentEndpoint(sub?.endpoint ?? null);
        } catch {
            setCurrentEndpoint(null);
        }
    }, []);

    useEffect(() => {
        void syncExisting();
    }, [syncExisting]);

    const subscribe = useCallback(
        async (deviceLabel?: string): Promise<{ ok: boolean; error?: string }> => {
            if (!supported || !enabled || !push?.vapid_public_key) {
                return { ok: false, error: 'Web Push is disabled or unsupported in this browser.' };
            }

            setBusy(true);
            try {
                const perm = await Notification.requestPermission();
                setPermission(perm);
                if (perm !== 'granted') {
                    return { ok: false, error: 'Browser notification permission was denied.' };
                }

                const registration = await navigator.serviceWorker.register('/sw.js');
                await navigator.serviceWorker.ready;

                let subscription = await registration.pushManager.getSubscription();
                if (!subscription) {
                    subscription = await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(push.vapid_public_key),
                    });
                }

                const json = subscription.toJSON();
                if (!json.endpoint || !json.keys?.p256dh || !json.keys?.auth) {
                    return { ok: false, error: 'Browser returned an incomplete push subscription payload.' };
                }

                const res = await fetch(route('push-subscriptions.store'), {
                    method: 'POST',
                    headers: {
                        ...readCsrfHeaders(),
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify({
                        endpoint: json.endpoint,
                        public_key: json.keys.p256dh,
                        auth_token: json.keys.auth,
                        content_encoding: 'aes128gcm',
                        device_label: deviceLabel ?? null,
                    }),
                });

                if (!res.ok) {
                    return { ok: false, error: 'Could not register push subscription on server.' };
                }

                setCurrentEndpoint(json.endpoint);
                return { ok: true };
            } catch (err) {
                return { ok: false, error: err instanceof Error ? err.message : 'Unable to activate push alerts.' };
            } finally {
                setBusy(false);
            }
        },
        [enabled, push?.vapid_public_key, supported],
    );

    const unsubscribe = useCallback(async (subscriptionId?: number): Promise<boolean> => {
        setBusy(true);
        try {
            if ('serviceWorker' in navigator) {
                const registration = await navigator.serviceWorker.getRegistration('/sw.js');
                const sub = await registration?.pushManager.getSubscription();
                if (sub) {
                    await sub.unsubscribe();
                }
            }
            if (subscriptionId) {
                await fetch(route('push-subscriptions.destroy', subscriptionId), {
                    method: 'DELETE',
                    headers: {
                        ...readCsrfHeaders(),
                        Accept: 'application/json',
                    },
                });
            }
            setCurrentEndpoint(null);
            return true;
        } finally {
            setBusy(false);
        }
    }, []);

    return {
        supported,
        enabled,
        permission,
        currentEndpoint,
        isSubscribed: Boolean(currentEndpoint),
        busy,
        subscribe,
        unsubscribe,
        refresh: syncExisting,
    };
}
