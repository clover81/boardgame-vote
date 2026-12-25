import { slotSuffixPattern } from '@/lib/session-slots';
import { useForm } from '@inertiajs/vue3';
import { computed, watch, type ComputedRef } from 'vue';
import { collectionIdsIncludingGames } from '@/lib/poll-create-rules';
import type { PollCreateGame, PollCreateProps } from '@/types/poll-create';

/**
 * Formulario de crear votación: valores de partida según de dónde se llega
 * (sesión, primer juego o ficha de un juego), reinicio cuando Inertia
 * reutiliza la página y limpieza de notas y expansiones de los candidatos
 * que se quitan.
 */
export function usePollCreateForm(
    props: PollCreateProps,
    options: {
        initialCandidate: ComputedRef<PollCreateGame | undefined>;
        proposedGames: ComputedRef<PollCreateGame[]>;
        reviewingSuggestions: ComputedRef<boolean>;
        onReset: () => void;
    },
) {
    const { initialCandidate, proposedGames, reviewingSuggestions, onReset } =
        options;

    const defaultCollectionIds = computed(() => {
        const ids = props.parentPoll
            ? props.parentPoll.collection_ids.filter((id) =>
                  props.collections.some((collection) => collection.id === id),
              )
            : props.initialCollectionId !== null
              ? [props.initialCollectionId]
              : props.collections
                    .filter((collection) => collection.is_default)
                    .map((collection) => collection.id);

        const gamesToInclude = reviewingSuggestions.value
            ? [...proposedGames.value]
            : [];
        if (!props.parentPoll && initialCandidate.value) {
            gamesToInclude.unshift(initialCandidate.value);
        }

        return collectionIdsIncludingGames(
            ids,
            gamesToInclude,
            props.collections,
        );
    });

    const defaultPlayerIds = computed(() => {
        const ids =
            props.meetupSource?.player_ids ??
            props.parentPoll?.player_ids ??
            [];

        return ids.filter((id) =>
            props.players.some((player) => player.id === id),
        );
    });

    const defaultPollName = computed(
        () =>
            props.meetupSource?.poll_name ??
            (props.parentPoll
                ? `${props.parentPoll.name.replace(slotSuffixPattern, '').slice(0, 230)} · Segunda partida`
                : 'Partida'),
    );

    const defaultCandidateIds = computed(() =>
        initialCandidate.value ? [initialCandidate.value.id] : [],
    );

    const form = useForm({
        name: defaultPollName.value,
        meetup_id: props.meetupSource?.id ?? null,
        meetup_slot: props.meetupSource?.slot ?? null,
        ranking_slots: null as number | null,
        submission_key: props.submissionKey,
        create_second_game: false,
        parent_poll_id: props.parentPoll?.id ?? null,

        collection_ids: [...defaultCollectionIds.value],

        player_ids: [...defaultPlayerIds.value],

        candidate_ids: [...defaultCandidateIds.value],

        candidate_notes: {} as Record<string, string>,

        /*
         * Juego -> expansión prevista.
         *
         * Ejemplo:
         *
         * {
         *     4: 7
         * }
         *
         * juego 4 -> expansión 7
         */
        candidate_expansion_ids: {} as Record<string, number | null>,
    });

    // Si Inertia reutiliza el componente al cambiar de juego,
    // reconstruir las selecciones propias de esa votación.
    watch(
        [
            () => props.parentPoll?.id,
            () => props.initialCandidateId,
            () => props.initialCollectionId,
            () => props.meetupSource?.id,
            () => props.meetupSource?.slot,
        ],
        () => {
            const parent = props.parentPoll;

            form.name = defaultPollName.value;
            form.meetup_id = props.meetupSource?.id ?? null;
            form.meetup_slot = props.meetupSource?.slot ?? null;

            form.parent_poll_id = parent?.id ?? null;
            form.create_second_game = false;
            form.ranking_slots = null;
            form.submission_key = props.submissionKey;

            onReset();
            form.collection_ids = [...defaultCollectionIds.value];
            form.player_ids = [...defaultPlayerIds.value];
            form.candidate_ids = [...defaultCandidateIds.value];
            form.candidate_notes = {};
            form.candidate_expansion_ids = {};
            form.clearErrors();
        },
    );

    // Mostrar "No especificar" cuando todavía no se ha elegido expansión.
    watch(
        () => [...form.candidate_ids],
        (candidateIds) => {
            for (const id of candidateIds) {
                const game = props.games.find((game) => game.id === id);

                if (
                    game?.expansions.length &&
                    form.candidate_expansion_ids[id] === undefined
                ) {
                    form.candidate_expansion_ids[id] = null;
                }
            }
        },
        { immediate: true },
    );

    const togglePlayer = (playerId: number) => {
        const ids = form.player_ids.map(Number);

        if (ids.includes(playerId)) {
            form.player_ids = ids.filter((id) => id !== playerId);
        } else {
            form.player_ids = [...ids, playerId];
        }
    };

    // La selección de jugadores se consulta siempre desde el formulario.
    const isPlayerSelected = (playerId: number): boolean =>
        form.player_ids.includes(playerId);

    /*
    |--------------------------------------------------------------------------
    | Si quitamos un candidato limpiamos su información
    |--------------------------------------------------------------------------
    */

    watch(
        () => [...form.candidate_ids],
        (candidateIds) => {
            const selected = new Set(candidateIds);

            for (const gameId of Object.keys(form.candidate_notes)) {
                const id = Number(gameId);

                if (!selected.has(id)) {
                    delete form.candidate_notes[id];
                }
            }

            for (const gameId of Object.keys(form.candidate_expansion_ids)) {
                const id = Number(gameId);

                if (!selected.has(id)) {
                    delete form.candidate_expansion_ids[id];
                }
            }
        },
    );

    return { form, togglePlayer, isPlayerSelected };
}
