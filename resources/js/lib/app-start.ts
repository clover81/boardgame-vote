/** Tiempo máximo que esperamos a saber si este móvil tiene una sesión. */
export const APP_START_TIMEOUT_MS = 5_000;

export type AppStartCheck<T> =
    | { status: 'done'; value: T }
    | { status: 'unreachable' };

/**
 * Ejecuta la comprobación del arranque con un límite de tiempo. Si la red se
 * queda a medias (la petición ni termina ni falla), la cancela y devuelve
 * «unreachable» para que la app no se quede para siempre en «Abriendo Clover…».
 */
export async function checkWithTimeout<T>(
    run: (signal: AbortSignal) => Promise<T>,
    timeoutMs = APP_START_TIMEOUT_MS,
): Promise<AppStartCheck<T>> {
    const controller = new AbortController();
    let timer: ReturnType<typeof setTimeout> | undefined;

    const timeout = new Promise<AppStartCheck<T>>((resolve) => {
        timer = setTimeout(() => {
            controller.abort();
            resolve({ status: 'unreachable' });
        }, timeoutMs);
    });

    const check = run(controller.signal).then(
        (value): AppStartCheck<T> => ({ status: 'done', value }),
        (): AppStartCheck<T> => ({ status: 'unreachable' }),
    );

    try {
        return await Promise.race([check, timeout]);
    } finally {
        clearTimeout(timer);
    }
}
