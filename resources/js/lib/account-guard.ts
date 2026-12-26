/**
 * Cada visita de Inertia lleva la cuenta para la que se pintó la página de
 * origen. Si en otra pestaña se cambia de cuenta, el servidor no ejecuta el
 * envío y recarga la página con la cuenta actual (EnsureSameAccount).
 *
 * La cuenta se toma de la página mostrada, también al volver con atrás o
 * adelante, y nunca de una consulta hecha justo antes de enviar.
 */
export const ACCOUNT_HEADER = 'X-Clover-Account';

let pageAccount: string | null = null;

interface PageLike {
    props?: { auth?: { user?: { id?: unknown } | null } };
}

export function notePageAccount(page: PageLike | null | undefined): void {
    const id = page?.props?.auth?.user?.id;

    pageAccount =
        typeof id === 'number' && Number.isInteger(id) ? String(id) : null;
}

export function currentPageAccount(): string | null {
    return pageAccount;
}

/** Cabeceras de la visita con la cuenta de la página, sin perder las suyas. */
export function accountVisitHeaders(options: {
    headers?: Record<string, string>;
}): { headers: Record<string, string> } | Record<string, never> {
    if (pageAccount === null) return {};

    return { headers: { ...options.headers, [ACCOUNT_HEADER]: pageAccount } };
}
