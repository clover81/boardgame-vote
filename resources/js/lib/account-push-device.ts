/**
 * Los avisos de una cuenta van ligados al móvil. Si la sesión anterior
 * caducó sin cerrarla, el móvil sigue avisando a esa cuenta; en cuanto otra
 * cuenta abre cualquier pantalla de la app en ese navegador (no solo Inicio
 * o Ajustes), se le pregunta al servidor por este móvil y deja de avisar a
 * la anterior (AccountPushController::status).
 *
 * Una vez por cuenta y carga de la app. Sin permiso concedido ni avisos
 * configurados no se envía nada (lo decide check).
 */
interface PageLike {
    props?: {
        auth?: { user?: { id?: unknown } | null };
        push_public_key?: unknown;
    };
}

export function createAccountPushCheck(
    check: (account: number) => Promise<unknown>,
): (page: PageLike | null | undefined) => void {
    let checked: number | null = null;

    return (page) => {
        const id = page?.props?.auth?.user?.id;

        if (typeof id !== 'number' || !Number.isInteger(id)) return;
        if (!page?.props?.push_public_key || id === checked) return;

        checked = id;
        check(id).catch(() => {
            // Sin conexión: se vuelve a intentar en la próxima pantalla.
            if (checked === id) checked = null;
        });
    };
}
