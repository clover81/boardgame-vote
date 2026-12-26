/**
 * Notificaciones en el móvil (Web Push), desde el enlace personal de un
 * invitado o desde una cuenta. El permiso solo puede pedirse tras un toque.
 * Un mismo móvil puede servir para los dos usos.
 */

import { ACCOUNT_HEADER } from './account-guard';

export type PushState =
    | 'unsupported'
    | 'ios-install'
    | 'denied'
    | 'off'
    | 'on'
    // No se ha podido preguntar al servidor si este móvil avisa a quien mira.
    | 'unknown';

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

/**
 * Dirección de avisos de este navegador, si tiene. Se envía al cerrar sesión
 * para que el servidor desligue de la cuenta solo este móvil.
 */
export async function currentPushEndpoint(): Promise<string | null> {
    if (!pushSupported()) return null;

    try {
        return (await currentSubscription())?.endpoint ?? null;
    } catch {
        return null;
    }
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

type PushResponse = {
    subscribed?: boolean;
    still_used?: boolean;
    delivered?: boolean;
    reason?: string | null;
};

/** Respuesta con error del servidor; status 0 si no hubo respuesta. */
export class PushRequestError extends Error {
    readonly status: number;
    readonly reason: string | null;

    constructor(status: number, reason: string | null = null) {
        super(`push ${status}${reason ? ` ${reason}` : ''}`);
        this.status = status;
        this.reason = reason;
    }

    /** La sesión ya es de otra cuenta (cambiada en otra pestaña). */
    get accountChanged(): boolean {
        return this.status === 409 && this.reason === 'account_changed';
    }
}

/**
 * Cuenta de la página que inicia la operación (lib/account-guard). Se toma
 * al pulsar, antes de cualquier espera: si mientras tanto cambia la sesión,
 * el servidor rechaza el envío en lugar de aplicarlo a la cuenta nueva. Los
 * avisos de invitado no la llevan: dependen del enlace, no de la cuenta.
 */
export type PushAccount = number | null | undefined;

/** Cabeceras de las peticiones de avisos; la cuenta solo si se indica. */
export function pushRequestHeaders(
    xsrf: string,
    account?: PushAccount,
): Record<string, string> {
    return {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': xsrf,
        ...(typeof account === 'number'
            ? { [ACCOUNT_HEADER]: String(account) }
            : {}),
    };
}

async function send(
    url: string,
    method: 'POST' | 'DELETE',
    body: unknown,
    account?: PushAccount,
): Promise<PushResponse> {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: pushRequestHeaders(xsrfToken(), account),
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        const data = (await response.json().catch(() => ({}))) as {
            reason?: unknown;
        };
        throw new PushRequestError(
            response.status,
            typeof data.reason === 'string' ? data.reason : null,
        );
    }

    return (await response.json().catch(() => ({}))) as PushResponse;
}

function contentEncoding(): string {
    const supported = (
        PushManager as unknown as { supportedContentEncodings?: string[] }
    ).supportedContentEncodings;

    return !supported || supported.includes('aes128gcm')
        ? 'aes128gcm'
        : 'aesgcm';
}

/**
 * Registra el móvil en el servidor. Con resync solo se refrescan las claves
 * si ya avisa a esta identidad: nunca se liga sin un toque. Devuelve si queda
 * ligado a esta identidad, o null si el servidor no lo ha dicho.
 */
export async function saveSubscription(
    url: string,
    subscription: PushSubscription,
    resync = false,
    account?: PushAccount,
): Promise<boolean | null> {
    const result = await send(
        url,
        'POST',
        {
            ...subscription.toJSON(),
            contentEncoding: contentEncoding(),
            ...(resync ? { resync: true } : {}),
        },
        account,
    );

    return typeof result.subscribed === 'boolean' ? result.subscribed : null;
}

export async function enablePush(
    url: string,
    publicKey: string,
    account?: PushAccount,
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

    await saveSubscription(url, subscription, false, account);

    return 'on';
}

export async function disablePush(
    url: string,
    account?: PushAccount,
): Promise<PushState> {
    const subscription = await currentSubscription();

    if (subscription) {
        const result = await send(
            url,
            'DELETE',
            { endpoint: subscription.endpoint },
            account,
        );

        // Si el móvil sigue recibiendo los avisos del otro uso (invitado o
        // cuenta), el permiso del navegador se conserva.
        if (!result.still_used) {
            await subscription.unsubscribe();
        }
    }

    return 'off';
}

/**
 * Estado para una cuenta: el navegador puede tener el permiso activado solo
 * por un enlace de invitado; se pregunta al servidor si es de esta cuenta.
 */
export async function accountPushState(
    statusUrl: string,
    account?: PushAccount,
): Promise<PushState> {
    const state = await initialPushState();

    if (state !== 'on') {
        return state;
    }

    const subscription = await currentSubscription();

    if (!subscription) {
        return 'off';
    }

    const result = await send(
        statusUrl,
        'POST',
        { endpoint: subscription.endpoint },
        account,
    );

    return result.subscribed ? 'on' : 'off';
}

/**
 * Estado para un invitado: que el navegador tenga el permiso no basta, puede
 * ser de otra persona que usó este móvil. Se re-sincroniza (por si el
 * servidor lo perdió) sin quitárselo a nadie, y el servidor dice si es suyo.
 */
export async function guestPushState(url: string): Promise<PushState> {
    const state = await initialPushState();

    if (state !== 'on') {
        return state;
    }

    const subscription = await currentSubscription();

    if (!subscription) {
        return 'off';
    }

    return pushStateFromServer(await saveSubscription(url, subscription, true));
}

/**
 * Lo que diga el servidor manda sobre el permiso del navegador. Sin
 * respuesta clara no se da por activado: puede no avisar a esta persona.
 */
export function pushStateFromServer(subscribed: boolean | null): PushState {
    if (subscribed === null) {
        return 'unknown';
    }

    return subscribed ? 'on' : 'off';
}

export type ResumeResult = {
    subscribed: boolean;
    url: string | null;
    name?: string;
};

/**
 * La app instalada desde un enlace de avisos no guarda ninguna sesión: con
 * el permiso de notificaciones de este móvil se busca la más reciente.
 */
export async function resumeFromPush(
    signal?: AbortSignal,
): Promise<ResumeResult | null> {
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
        signal,
    });

    return response.ok ? ((await response.json()) as ResumeResult) : null;
}

/** Notificación de prueba a este móvil. Devuelve el motivo si no llegó. */
export async function testPush(
    url: string,
    account?: PushAccount,
): Promise<string | null> {
    const subscription = await currentSubscription();

    if (!subscription) {
        return 'Este móvil no tiene activadas las notificaciones.';
    }

    const result = await send(
        url,
        'POST',
        { endpoint: subscription.endpoint },
        account,
    );

    return result.delivered
        ? null
        : (result.reason ?? 'No se ha podido enviar.');
}
