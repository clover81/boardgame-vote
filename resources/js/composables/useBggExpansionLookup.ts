import { ref } from 'vue';
import type { BggExpansion } from '@/types/games';

// Expansiones de un juego de BoardGameGeek. Se consultan aparte porque la
// búsqueda por nombre no las incluye; una respuesta que llega después de
// cambiar de juego se descarta.
export function useBggExpansionLookup(options: {
    isBusy: () => boolean;
    selectedBggId: () => number | null;
}) {
    const expansions = ref<BggExpansion[] | null>(null);
    const loading = ref(false);
    const error = ref('');
    let request = 0;

    const load = async () => {
        const bggId = options.selectedBggId();
        if (bggId === null || options.isBusy() || loading.value) return;

        const requestId = ++request;
        loading.value = true;
        error.value = '';

        try {
            const response = await fetch(`/games/import/bgg?url=${bggId}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();

            if (requestId !== request || options.selectedBggId() !== bggId)
                return;

            if (!response.ok) {
                error.value =
                    data?.errors?.url?.[0] ??
                    'No se han podido consultar las expansiones.';
                return;
            }

            expansions.value = Array.isArray(data.game?.expansions)
                ? data.game.expansions
                : [];
        } catch {
            if (requestId === request) {
                error.value = 'No se ha podido conectar con BoardGameGeek.';
            }
        } finally {
            if (requestId === request) {
                loading.value = false;
            }
        }
    };

    const reset = () => {
        request++;
        loading.value = false;
        error.value = '';
        expansions.value = null;
    };

    return { expansions, loading, error, load, reset };
}
