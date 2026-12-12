import { usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import {
    accountPushState,
    disablePush,
    enablePush,
    testPush,
} from '@/lib/push-subscription';
import type { PushState } from '@/lib/push-subscription';
import {
    destroy as destroyPush,
    status as pushStatus,
    store as storePush,
    test as testRoute,
} from '@/routes/account-push';

/**
 * Notificaciones de la cuenta en este móvil: respuestas y votos de tus
 * quedadas y, si eres invitado con cuenta, los avisos de las de tus amigos.
 */
export function useAccountPush() {
    const page = usePage();
    const publicKey = computed(() =>
        typeof page.props.push_public_key === 'string'
            ? page.props.push_public_key
            : null,
    );

    // Hasta comprobar el navegador no se muestra nada, para no parpadear.
    const state = ref<PushState | null>(null);
    const busy = ref(false);
    const failed = ref(false);

    onMounted(async () => {
        if (!publicKey.value) {
            return;
        }

        try {
            state.value = await accountPushState(pushStatus.url());
        } catch {
            state.value = 'off';
        }
    });

    async function run(action: () => Promise<PushState>) {
        busy.value = true;
        failed.value = false;

        try {
            state.value = await action();
        } catch {
            failed.value = true;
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

        try {
            testResult.value = (await testPush(testRoute.url())) ?? 'sent';
        } catch {
            testResult.value =
                'No se ha podido enviar. Vuelve a intentarlo en un momento.';
        } finally {
            testing.value = false;
        }
    }

    const enable = () =>
        run(() => enablePush(storePush.url(), publicKey.value ?? ''));
    const disable = () => run(() => disablePush(destroyPush.url()));

    return {
        publicKey,
        state,
        busy,
        failed,
        enable,
        disable,
        test,
        testing,
        testResult,
    };
}
