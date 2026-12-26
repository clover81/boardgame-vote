import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import {
    accountPushState,
    disablePush,
    enablePush,
    PushRequestError,
    testPush,
} from '@/lib/push-subscription';
import type { PushState } from '@/lib/push-subscription';
import {
    destroy as destroyPush,
    status as pushStatus,
    store as storePush,
    test as testRoute,
} from '@/routes/account-push';

export const ACCOUNT_CHANGED =
    'Has cambiado de cuenta en otra pestaña. Recarga la página antes de volver a intentarlo.';

/**
 * Notificaciones de la cuenta en este móvil: respuestas y votos de tus
 * sesiones y, si eres invitado con cuenta, los avisos de las de tus amigos.
 */
export function useAccountPush() {
    const page = usePage();
    const publicKey = computed(() =>
        typeof page.props.push_public_key === 'string'
            ? page.props.push_public_key
            : null,
    );

    // Cuenta de la página, tomada al empezar cada operación (antes de
    // cualquier espera): si la sesión cambia en otra pestaña, el servidor
    // rechaza el envío en lugar de aplicarlo a la cuenta nueva.
    const pageAccount = () => {
        const id = page.props.auth?.user?.id;
        return typeof id === 'number' ? id : null;
    };

    // Hasta comprobar el navegador no se muestra nada, para no parpadear.
    const state = ref<PushState | null>(null);
    const busy = ref(false);
    const failed = ref(false);
    // La sesión ya es de otra cuenta: se avisa en lugar del error genérico.
    const accountChanged = ref(false);
    const noteFailure = (error: unknown) => {
        accountChanged.value =
            error instanceof PushRequestError && error.accountChanged;
    };

    onMounted(async () => {
        if (!publicKey.value) {
            return;
        }

        const account = pageAccount();

        try {
            state.value = await accountPushState(pushStatus.url(), account);
        } catch (error) {
            state.value = 'off';
            noteFailure(error);
            failed.value = accountChanged.value;
        }
    });

    async function run(action: () => Promise<PushState>) {
        busy.value = true;
        failed.value = false;

        accountChanged.value = false;

        try {
            state.value = await action();
        } catch (error) {
            failed.value = true;
            noteFailure(error);
        } finally {
            busy.value = false;
        }
    }

    // Resultado de la última prueba: 'sent' si llegó, o el motivo del fallo.
    const testResult = ref<string | null>(null);
    const testing = ref(false);

    async function test() {
        if (testing.value) return;
        testing.value = true;
        testResult.value = null;
        const account = pageAccount();

        try {
            testResult.value =
                (await testPush(testRoute.url(), account)) ?? 'sent';
        } catch (error) {
            testResult.value =
                error instanceof PushRequestError && error.accountChanged
                    ? ACCOUNT_CHANGED
                    : 'No se ha podido enviar. Vuelve a intentarlo en un momento.';
        } finally {
            testing.value = false;
        }
    }

    const enable = () => {
        const account = pageAccount();
        return run(() =>
            enablePush(storePush.url(), publicKey.value ?? '', account),
        );
    };
    const disable = () => {
        const account = pageAccount();
        return run(() => disablePush(destroyPush.url(), account));
    };

    return {
        publicKey,
        state,
        busy,
        failed,
        accountChanged,
        enable,
        disable,
        test,
        testing,
        testResult,
    };
}
