/**
 * Notificaciones en el móvil (Web Push) desde el enlace personal.
 * El permiso solo puede pedirse tras un toque del invitado.
 */

export type PushState = 'unsupported' | 'ios-install' | 'denied' | 'off' | 'on';

const SW_URL = '/sw.js';

export function isIos(): boolean {
    const ua = navigator.userAgent;

    return (
        /iPad|iPhone|iPod/.test(ua) ||
        (ua.includes('Macintosh') && navigator.maxTouchPoints > 1)
    );
}

export function isStandalone(): boolean {
    return (
        window.matchMedia?.('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

export function pushSupported(): boolean {
    return (
        typeof window !== 'undefined' &&
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

/** La clave VAPID llega en base64url; el navegador la quiere en bytes. */
export function keyToBytes(key: string): Uint8Array<ArrayBuffer> {
    const padded = (key + '='.repeat((4 - (key.length % 4)) % 4))
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

async function currentSubscription(): Promise<PushSubscription | null> {
    const registration = await navigator.serviceWorker.getRegistration('/');

    return (await registration?.pushManager.getSubscription()) ?? null;
}

export async function initialPushState(): Promise<PushState> {
    if (!pushSupported()) {
        return isIos() && !isStandalone() ? 'ios-install' : 'unsupported';
    }

    if (Notification.permission === 'denied') {
        return 'denied';
    }

    if (
        Notification.permission === 'granted' &&
        (await currentSubscription())
    ) {
        return 'on';
    }

    return 'off';
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function send(
    url: string,
    method: 'POST' | 'DELETE',
    body: unknown,
): Promise<void> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error(`push ${method} ${response.status}`);
    }
}

function contentEncoding(): string {
    const supported = (
        PushManager as unknown as { supportedContentEncodings?: string[] }
    ).supportedContentEncodings;

    return !supported || supported.includes('aes128gcm')
        ? 'aes128gcm'
        : 'aesgcm';
}

/** Registra el móvil en el servidor (también vale para re-sincronizarlo). */
export async function saveSubscription(
    url: string,
    subscription: PushSubscription,
): Promise<void> {
    await send(url, 'POST', {
        ...subscription.toJSON(),
        contentEncoding: contentEncoding(),
    });
}

export async function enablePush(
    url: string,
    publicKey: string,
): Promise<PushState> {
    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        return permission === 'denied' ? 'denied' : 'off';
    }

    const registration = await navigator.serviceWorker.register(SW_URL, {
        scope: '/',
    });
    await navigator.serviceWorker.ready;

    const subscription =
        (await registration.pushManager.getSubscription()) ??
        (await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: keyToBytes(publicKey),
        }));

    await saveSubscription(url, subscription);

    return 'on';
}

export async function disablePush(url: string): Promise<PushState> {
    const subscription = await currentSubscription();

    if (subscription) {
        await send(url, 'DELETE', { endpoint: subscription.endpoint });
        await subscription.unsubscribe();
    }

    return 'off';
}

/** Si ya estaba activado, se vuelve a enviar por si el servidor lo perdió. */
export async function resyncPush(url: string): Promise<void> {
    const subscription = await currentSubscription();

    if (subscription) {
        await saveSubscription(url, subscription);
    }
}

export type ResumeResult = {
    subscribed: boolean;
    url: string | null;
    name?: string;
};

/**
 * La app instalada desde un enlace de avisos no guarda ninguna quedada: con
 * el permiso de notificaciones de este móvil se busca la más reciente.
 */
export async function resumeFromPush(): Promise<ResumeResult | null> {
    if (!pushSupported() || Notification.permission !== 'granted') {
        return null;
    }

    const subscription = await currentSubscription();

    if (!subscription) {
        return null;
    }

    const response = await fetch('/app/resume', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify({ endpoint: subscription.endpoint }),
    });

    return response.ok ? ((await response.json()) as ResumeResult) : null;
}
