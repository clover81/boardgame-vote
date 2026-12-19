import { ref } from 'vue';
import type { BggSearchResult } from '@/types/games';

// Búsqueda por nombre en BoardGameGeek al añadir un juego.
export function useBggSearch(options: { isBusy: () => boolean }) {
    const query = ref('');
    const results = ref<BggSearchResult[]>([]);
    const searching = ref(false);
    const hasSearched = ref(false);
    const error = ref('');

    const search = async () => {
        if (options.isBusy()) return;

        const term = query.value.trim();

        if (term.length < 2) {
            error.value = 'Escribe al menos 2 caracteres.';
            return;
        }

        searching.value = true;
        hasSearched.value = false;
        error.value = '';
        results.value = [];

        try {
            const response = await fetch(
                `/games/bgg/search?q=${encodeURIComponent(term)}`,
                {
                    headers: {
                        Accept: 'application/json',
                    },
                },
            );

            const data = await response.json();

            if (!response.ok) {
                error.value = data?.message ?? 'No se ha podido buscar en BGG.';
                return;
            }

            results.value = data.results ?? [];
            hasSearched.value = true;
        } catch {
            error.value = 'No se ha podido conectar con BoardGameGeek.';
        } finally {
            searching.value = false;
        }
    };

    return { query, results, searching, hasSearched, error, search };
}
