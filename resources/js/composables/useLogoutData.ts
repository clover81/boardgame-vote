import { onMounted, ref } from 'vue';
import { currentPushEndpoint } from '@/lib/push-subscription';

/**
 * Datos que acompañan a «Cerrar sesión»: la dirección de avisos de este
 * navegador, para que el servidor desligue de la cuenta solo este móvil.
 * Sin avisos (o sin soporte) se envía vacío y basta con lo que recuerde la
 * sesión.
 */
export function useLogoutData() {
    const data = ref<Record<string, string>>({});

    onMounted(async () => {
        const endpoint = await currentPushEndpoint();

        if (endpoint) {
            data.value = { push_endpoint: endpoint };
        }
    });

    return data;
}
