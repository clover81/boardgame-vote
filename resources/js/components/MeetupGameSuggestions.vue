<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Dices, RefreshCw } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import CatalogFilters from '@/components/catalog/CatalogFilters.vue';
import SuggestionGameItem from '@/components/meetup-suggestions/SuggestionGameItem.vue';
import type {
    SuggestionGame as Game,
    SuggestionGameDetail,
    SuggestionGameDetailState,
    SuggestionPlayerFilter,
} from '@/components/meetup-suggestions/types';
import WishlistImportOffer from '@/components/wishlist/WishlistImportOffer.vue';
import WishlistViewSwitch from '@/components/wishlist/WishlistViewSwitch.vue';
import {
    useGameWishlist,
    useWishlistImportOffer,
} from '@/composables/useGameWishlist';
import type { WishlistContext } from '@/lib/game-wishlist';
import {
    fitsPlayerCount,
    prioritizeWishlist,
    proposalLabel,
    wishlistToPropose,
} from '@/lib/meetup-proposals';
import type { PlayerRange } from '@/lib/meetup-proposals';
import {
    catalogGameModeLabels,
    catalogGameModes,
    catalogSearchIndex,
    catalogSearchTerms,
    filterCatalogGames,
    searchCatalogGames,
    sortCatalogGames,
} from '@/lib/catalog-filters';
import type { CatalogDifficulty } from '@/types/catalog';

interface Slot {
    slot: number;
    game_ids: number[];
    save_url: string | null;
    // Cuántos invitados proponen cada juego en este turno (sin nombres).
    proposals?: Record<number, number>;
}

interface Turn {
    slot: number;
    confirmed: number;
    maybe: number;
}

const props = defineProps<{
    slots: Slot[];
    turns: Turn[];
    guestCount: number;
    /** Invitados que aún no han respondido: todavía pueden apuntarse. */
    pendingCount: number;
    attendanceBusy: boolean;
}>();
const saving = defineModel<boolean>('saving', { required: true });
const activeSlot = ref(props.slots[0].slot);
const slot = computed(
    () =>
        props.slots.find((item) => item.slot === activeSlot.value) ??
        props.slots[0],
);
const games = ref<Game[] | null>(null);
const expanded = ref(false);
const loading = defineModel<boolean>('loading', { required: true });
const loadError = ref('');
const catalogMessage = ref('');
const saveMessage = ref('');
const drafts = ref<Record<number, number[]>>({});
const originals = ref<Record<number, number[]>>({});
const form = useForm({
    game_ids: [] as number[],
    original_ids: [] as number[],
});
const query = ref('');
const playerFilters = ref<Record<number, SuggestionPlayerFilter>>({});
const playerFilter = computed({
    get: () => playerFilters.value[slot.value.slot] ?? 'auto',
    set: (value) => {
        playerFilters.value[slot.value.slot] = value;
    },
});
// La lista única (turno 0) vale para las dos partidas: sugiere para la más concurrida.
const bothGames = computed(() => slot.value.slot === 0);
const attendance = computed(() =>
    bothGames.value
        ? [...props.turns].sort(
              (a, b) => b.confirmed + b.maybe - (a.confirmed + a.maybe),
          )[0]
        : props.turns.find((turn) => turn.slot === slot.value.slot),
);
const expectedPlayers = computed(
    () => attendance.value?.confirmed || attendance.value?.maybe || 0,
);
// Mientras falten respuestas, el filtro automático va de los confirmados
// (al menos 2) a todos los que aún pueden venir: los primeros en proponer no
// deben quedarse solo con los juegos para 1 jugador.
const possiblePlayers = computed(
    () =>
        (attendance.value?.confirmed ?? 0) +
        (attendance.value?.maybe ?? 0) +
        props.pendingCount,
);
const autoRange = computed<PlayerRange>(() => {
    const expected = expectedPlayers.value;
    const max = Math.max(expected, possiblePlayers.value);
    if (!props.pendingCount || !max) return { min: expected, max: expected };
    return { min: Math.min(Math.max(expected, 2), max), max };
});
const playerRange = computed<PlayerRange>(() => {
    if (playerFilter.value === 'auto') return autoRange.value;
    const count = playerFilter.value === 'all' ? 0 : playerFilter.value;
    return { min: count, max: count };
});
const playerCount = computed(() => playerRange.value.max);
const rangeLabel = ({ min, max }: PlayerRange) =>
    min === max ? `${max}` : `${min} a ${max}`;
const playerRangeLabel = computed(() => rangeLabel(playerRange.value));
const playerOptions = computed(() =>
    Math.max(props.guestCount, playerCount.value),
);
const openGame = ref<number | null>(null);
const gameDetails = ref<Record<number, SuggestionGameDetailState>>({});
const idealOnly = ref(false);
const difficulty = ref<CatalogDifficulty>('');
const duration = ref<number | ''>('');
const mode = ref('');
const collectionId = ref<number | ''>('');
const showAdvancedFilters = ref(false);
const resultHeading = ref<HTMLHeadingElement | null>(null);
const brokenCoverUrls = ref(new Map<number, string>());
const playerCountModel = computed<number | ''>({
    get: () => playerCount.value || '',
    set: (count) => {
        playerFilter.value = count || 'all';
    },
});
const collections = computed(() => {
    const byId = new Map(
        (games.value ?? []).flatMap((game) =>
            game.collections.map(
                (collection) => [collection.id, collection] as const,
            ),
        ),
    );
    return [...byId.values()].sort((a, b) =>
        a.name.localeCompare(b.name, 'es'),
    );
});
const gameModeOptions = computed(() => {
    const available = new Set((games.value ?? []).flatMap(catalogGameModes));
    return Object.entries(catalogGameModeLabels).filter(([mode]) =>
        available.has(mode),
    );
});
const playerChoices = computed(() =>
    Array.from({ length: playerOptions.value }, (_, index) => index + 1),
);
const advancedFilterCount = computed(
    () =>
        Number(playerFilter.value !== 'auto') +
        Number(idealOnly.value) +
        Number(duration.value !== '') +
        Number(difficulty.value !== '') +
        Number(mode.value !== '') +
        Number(collectionId.value !== ''),
);
const hasFilters = computed(
    () => !!query.value.trim() || advancedFilterCount.value > 0,
);
const clearFilters = () => {
    query.value = '';
    playerFilter.value = 'auto';
    idealOnly.value = false;
    duration.value = '';
    difficulty.value = '';
    mode.value = '';
    collectionId.value = '';
};
const showResults = () => {
    resultHeading.value?.focus({ preventScroll: true });
    resultHeading.value?.scrollIntoView({ block: 'start' });
};
const markCoverAsBroken = (game: Game) => {
    if (game.image_url) brokenCoverUrls.value.set(game.id, game.image_url);
};
const visibleLimit = ref(12);

// «Me apetece jugar» es la lista personal y sirve para elegir: guardar no
// propone y proponer no guarda. «Proponer mis Me apetece» solo marca en el
// borrador; nada se propone hasta pulsar «Guardar propuestas».
const wishlistContext = ref<WishlistContext | null>(null);
const savedGames = useGameWishlist(
    () => wishlistContext.value,
    () => (games.value ?? []).map((game) => game.id),
);
const wishlistViews = ref<Record<number, boolean>>({});
const wishlistOnly = computed({
    get: () => wishlistViews.value[slot.value.slot] ?? false,
    set: (value) => {
        wishlistViews.value[slot.value.slot] = value;
    },
});
const importOffer = useWishlistImportOffer(savedGames, () =>
    (games.value ?? []).map((game) => game.id),
);

const gamesById = computed(
    () => new Map(games.value?.map((game) => [game.id, game])),
);
const selectedFor = (current: Slot) => {
    const draft = current.save_url ? drafts.value[current.slot] : undefined;
    return (draft ?? current.game_ids).filter(
        (id) => games.value === null || gamesById.value.has(id),
    );
};
const selected = computed(() => selectedFor(slot.value));
const selectedGames = computed(() =>
    selected.value
        .map((id) => gamesById.value.get(id))
        .filter((game) => game !== undefined),
);
const pendingSlots = computed(() =>
    props.slots
        .filter((current) => {
            if (!current.save_url || !drafts.value[current.slot]) {
                return false;
            }

            const ids = selectedFor(current);
            return (
                ids.length !== current.game_ids.length ||
                ids.some((id) => !current.game_ids.includes(id))
            );
        })
        .map((current) => current.slot),
);
const hasChanges = computed(() => pendingSlots.value.includes(slot.value.slot));
const terms = computed(() => catalogSearchTerms(query.value));
const normalizedGameSearch = computed(() =>
    catalogSearchIndex(games.value ?? []),
);
const emptySearchIndex: ReturnType<typeof catalogSearchIndex> = new Map();
const searchIndex = () =>
    terms.value.length ? normalizedGameSearch.value : emptySearchIndex;
const matchingGames = computed(() =>
    searchCatalogGames(
        filterCatalogGames(
            (games.value ?? []).filter((game) =>
                fitsPlayerCount(game, playerRange.value, idealOnly.value),
            ),
            {
                playerCount: '',
                collectionId: collectionId.value,
                durationLimit: duration.value,
                difficulty: difficulty.value,
                selectedGameMode: mode.value,
            },
        ),
        terms.value,
        searchIndex(),
    ),
);
const savedMatchingCount = computed(() =>
    savedGames.countSaved(matchingGames.value.map((game) => game.id)),
);
const savedTotal = computed(() =>
    savedGames.countSaved((games.value ?? []).map((game) => game.id)),
);
const filteredGames = computed(() => {
    const sorted = sortCatalogGames(
        matchingGames.value,
        'name',
        terms.value,
        searchIndex(),
    );
    return prioritizeWishlist(sorted, savedGames.isSaved, wishlistOnly.value);
});
const chooseInitialView = () => {
    if (
        wishlistViews.value[slot.value.slot] === undefined &&
        games.value !== null
    ) {
        wishlistOnly.value = savedMatchingCount.value > 0;
    }
};
// Los juegos de «Me apetece» que encajan con los filtros y faltan por proponer.
const wishlistPending = computed(() =>
    wishlistToPropose(
        matchingGames.value.map((game) => game.id),
        savedGames.isSaved,
        selected.value,
    ),
);
const proposeWishlist = () => {
    const ids = wishlistPending.value;
    if (!ids.length || !slot.value.save_url) return;
    originals.value[slot.value.slot] ??= [...slot.value.game_ids];
    drafts.value[slot.value.slot] = [...selected.value, ...ids];
    saveMessage.value =
        ids.length === 1
            ? 'Añadido 1 juego a tus propuestas. Pulsa «Guardar propuestas».'
            : `Añadidos ${ids.length} juegos a tus propuestas. Pulsa «Guardar propuestas».`;
};
const proposalText = (id: number) =>
    proposalLabel({
        total: slot.value.proposals?.[id] ?? 0,
        savedByMe: slot.value.game_ids.includes(id),
        selectedByMe: selected.value.includes(id),
    });

watch(
    [
        activeSlot,
        query,
        playerRange,
        idealOnly,
        difficulty,
        duration,
        mode,
        collectionId,
        wishlistOnly,
    ],
    () => {
        visibleLimit.value = 12;
    },
);

const loadGames = () => {
    if (loading.value || form.processing || props.attendanceBusy) return;

    const updating = games.value !== null;
    loading.value = true;
    loadError.value = '';
    catalogMessage.value = '';
    router.reload({
        only: ['suggestionGames', 'suggestionSlots', 'suggestionWishlist'],
        onSuccess: async (page) => {
            const previousCount = selected.value.length;
            games.value = page.props.suggestionGames as Game[];
            wishlistContext.value =
                (page.props.suggestionWishlist as
                    | WishlistContext
                    | undefined) ?? null;
            openGame.value = null;
            gameDetails.value = {};
            // Dejar que el almacén reconcilie la lista de la cuenta antes
            // de elegir la vista inicial. No se cambia si el invitado ya eligió.
            await nextTick();
            chooseInitialView();

            if (updating) {
                catalogMessage.value =
                    selected.value.length < previousCount
                        ? 'Algunos juegos de tu selección ya no están disponibles.'
                        : 'Catálogo actualizado.';
            }
        },
        onNetworkError: () => {
            loadError.value = updating
                ? 'No se ha podido actualizar el catálogo. Vuelve a intentarlo.'
                : 'No se ha podido cargar el catálogo. Vuelve a intentarlo.';
            return false;
        },
        onFinish: () => {
            loading.value = false;
        },
    });
};

const loadGameDetail = async (game: Game) => {
    gameDetails.value[game.id] = 'loading';
    try {
        const response = await fetch(game.detail_url, {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error('Game detail unavailable');
        gameDetails.value[game.id] =
            (await response.json()) as SuggestionGameDetail;
    } catch {
        gameDetails.value[game.id] = 'error';
    }
};

const toggleGameDetail = (game: Game) => {
    openGame.value = openGame.value === game.id ? null : game.id;
    if (openGame.value !== null && !gameDetails.value[game.id])
        void loadGameDetail(game);
};

const toggleCatalog = () => {
    if (!expanded.value && games.value === null && props.attendanceBusy) return;

    expanded.value = !expanded.value;
    if (expanded.value && games.value === null) loadGames();
};

const selectSlot = (number: number) => {
    activeSlot.value = number;
    chooseInitialView();
    openGame.value = null;
    form.clearErrors();
    saveMessage.value = '';
};

const discardDraft = () => {
    delete drafts.value[slot.value.slot];
    delete originals.value[slot.value.slot];
    form.clearErrors();
    saveMessage.value = '';
    loadGames();
};

const toggleGame = (id: number) => {
    originals.value[slot.value.slot] ??= [...slot.value.game_ids];
    drafts.value[slot.value.slot] = selected.value.includes(id)
        ? selected.value.filter((selectedId) => selectedId !== id)
        : [...selected.value, id];
    saveMessage.value = '';
};

const save = () => {
    const current = slot.value;
    if (
        !current.save_url ||
        form.processing ||
        loading.value ||
        props.attendanceBusy ||
        !hasChanges.value
    )
        return;

    form.original_ids = originals.value[current.slot] ?? current.game_ids;
    form.game_ids = selected.value;
    saveMessage.value = '';
    form.post(current.save_url, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            saving.value = true;
        },
        onFinish: () => {
            saving.value = false;
        },
        onSuccess: () => {
            delete drafts.value[current.slot];
            delete originals.value[current.slot];
            saveMessage.value = 'Propuestas guardadas.';
        },
        onNetworkError: () => {
            saveMessage.value =
                'No se ha podido confirmar el guardado. Vuelve a intentarlo.';
            return false;
        },
    });
};
</script>

<template>
    <section
        class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
        aria-labelledby="meetup-game-suggestions"
    >
        <h2
            id="meetup-game-suggestions"
            class="flex items-center gap-2 text-lg font-black"
        >
            <Dices class="size-5 shrink-0 text-brand-ink" aria-hidden="true" />
            Proponer juegos
        </h2>
        <p class="mt-1 text-sm text-zinc-600">
            Puedes cambiar tus propuestas hasta que se cierren las
            confirmaciones o empiece la votación de ese turno.
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-x-2">
            <button
                type="button"
                :class="
                    expanded
                        ? 'min-h-11 rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline'
                        : 'vote-premium-primary mt-1 inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 font-bold text-white'
                "
                :disabled="!expanded && games === null && attendanceBusy"
                :aria-expanded="expanded"
                aria-controls="meetup-suggestions-picker"
                @click="toggleCatalog"
            >
                <Dices
                    v-if="!expanded"
                    class="size-5 shrink-0"
                    aria-hidden="true"
                />
                {{
                    expanded
                        ? 'Ocultar catálogo'
                        : 'Ver catálogo y mis propuestas'
                }}
            </button>
            <button
                v-if="expanded && games !== null && slot.save_url"
                type="button"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline disabled:opacity-60"
                :disabled="loading || form.processing || attendanceBusy"
                @click="loadGames"
            >
                <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
                {{ loading ? 'Actualizando catálogo…' : 'Actualizar catálogo' }}
            </button>
        </div>
        <p
            v-if="!expanded && pendingSlots.length"
            class="mt-1 text-sm font-semibold text-amber-900"
            role="status"
        >
            Tienes propuestas sin guardar.
        </p>

        <div
            v-if="expanded"
            id="meetup-suggestions-picker"
            class="catalog-premium catalog-embedded mt-2"
        >
            <WishlistImportOffer
                v-if="wishlistContext && importOffer.show.value"
                class="mb-3"
                :count="importOffer.count.value"
                :busy="importOffer.busy.value"
                :message="importOffer.message.value"
                :progress="importOffer.progress.value"
                @accept="importOffer.accept"
                @postpone="importOffer.postpone"
            />
            <p v-if="bothGames" class="text-sm font-semibold text-violet-950">
                Vas a las dos partidas: lo que propongas vale para ambas.
            </p>
            <div
                v-else
                class="flex flex-wrap gap-2"
                aria-label="Turnos"
                role="group"
            >
                <button
                    v-for="item in slots"
                    :key="item.slot"
                    type="button"
                    :disabled="form.processing"
                    :aria-pressed="slot.slot === item.slot"
                    class="inline-flex min-h-11 flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-full border border-violet-200 px-3 py-1 text-sm font-bold"
                    :class="
                        slot.slot === item.slot
                            ? 'bg-violet-100 text-violet-900'
                            : 'text-brand-ink'
                    "
                    @click="selectSlot(item.slot)"
                >
                    {{
                        item.slot === 1 ? 'Primera partida' : 'Segunda partida'
                    }}
                    <span
                        v-if="pendingSlots.includes(item.slot)"
                        class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900"
                    >
                        Sin guardar
                    </span>
                </button>
            </div>
            <div
                v-if="attendance"
                class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-violet-50 p-2.5"
            >
                <p
                    v-if="bothGames"
                    class="text-sm font-semibold text-violet-950 tabular-nums"
                >
                    <span v-for="(turn, index) in turns" :key="turn.slot">
                        {{ index ? ' · ' : ''
                        }}{{ turn.slot === 1 ? 'Primera' : 'Segunda' }}:
                        {{ turn.confirmed }}
                        {{
                            turn.confirmed === 1 ? 'confirmado' : 'confirmados'
                        }}
                    </span>
                </p>
                <p
                    v-else
                    class="text-sm font-semibold text-violet-950 tabular-nums"
                >
                    {{ attendance.confirmed }}
                    {{
                        attendance.confirmed === 1
                            ? 'confirmado'
                            : 'confirmados'
                    }}
                    <span v-if="attendance.maybe">
                        · {{ attendance.maybe }} quizás</span
                    >
                </p>
                <slot name="refresh" />
            </div>
            <p
                v-if="loading && games === null"
                class="mt-3 text-sm text-zinc-600"
                role="status"
            >
                Cargando juegos…
            </p>
            <div v-if="loadError" class="mt-3 text-sm">
                <p role="alert" class="text-red-700">{{ loadError }}</p>
                <button
                    v-if="games === null"
                    type="button"
                    :disabled="loading || attendanceBusy"
                    class="min-h-11 font-bold text-brand-ink"
                    @click="loadGames"
                >
                    Reintentar
                </button>
            </div>
            <p
                v-if="catalogMessage"
                class="mt-3 text-sm text-zinc-600"
                role="status"
            >
                {{ catalogMessage }}
            </p>
            <template v-if="games">
                <p v-if="!slot.save_url" class="mt-3 text-sm text-zinc-600">
                    Las propuestas de este turno están cerradas.
                </p>
                <ul
                    v-if="selectedGames.length"
                    class="mt-3 flex flex-wrap gap-1.5"
                    aria-label="Juegos que propones"
                >
                    <li
                        v-for="game in selectedGames"
                        :key="game.id"
                        class="max-w-full"
                    >
                        <button
                            v-if="slot.save_url"
                            type="button"
                            :disabled="form.processing"
                            :aria-label="`Quitar ${game.name}`"
                            class="min-h-11 max-w-full rounded-xl bg-violet-50 px-3 text-left text-sm font-semibold wrap-anywhere text-violet-900"
                            @click="toggleGame(game.id)"
                        >
                            {{ game.name }} <span aria-hidden="true">×</span>
                        </button>
                        <span
                            v-else
                            class="inline-block max-w-full rounded-xl bg-violet-50 px-3 py-2 text-sm wrap-anywhere text-violet-900"
                            >{{ game.name }}</span
                        >
                    </li>
                </ul>

                <template v-if="slot.save_url">
                    <p v-if="!games.length" class="mt-3 text-sm text-zinc-600">
                        El organizador aún no tiene juegos disponibles para
                        proponer.
                    </p>
                    <template v-else>
                        <div class="mt-3 space-y-3">
                            <WishlistViewSwitch
                                v-if="wishlistContext"
                                v-model="wishlistOnly"
                                :all-count="matchingGames.length"
                                :saved-count="savedMatchingCount"
                            />
                            <button
                                v-if="wishlistContext && wishlistPending.length"
                                type="button"
                                class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-violet-100 px-3.5 text-sm font-bold text-violet-900 tabular-nums hover:bg-violet-200 disabled:opacity-60"
                                :disabled="form.processing"
                                @click="proposeWishlist"
                            >
                                Proponer mis «Me apetece» ({{
                                    wishlistPending.length
                                }})
                            </button>
                            <CatalogFilters
                                v-model:search="query"
                                v-model:player-count="playerCountModel"
                                v-model:collection-id="collectionId"
                                v-model:duration-limit="duration"
                                v-model:difficulty="difficulty"
                                v-model:selected-game-mode="mode"
                                v-model:show-advanced-filters="
                                    showAdvancedFilters
                                "
                                :player-options="playerChoices"
                                :collections="collections"
                                :game-mode-options="gameModeOptions"
                                :advanced-filter-count="advancedFilterCount"
                                :has-filters="hasFilters"
                                sort-by="name"
                                :shareable="false"
                                :copy-pending="false"
                                link-message=""
                                manual-link=""
                                :results-count="filteredGames.length"
                                @clear="clearFilters"
                                @show-results="showResults"
                            >
                                <template #player-filter>
                                    <div>
                                        <label
                                            for="catalog-players"
                                            class="text-sm font-bold"
                                        >
                                            Jugadores
                                        </label>
                                        <select
                                            id="catalog-players"
                                            v-model="playerFilter"
                                            class="catalog-premium-control mt-2 min-h-11 w-full rounded-xl px-3 py-2.5"
                                        >
                                            <option value="auto">
                                                {{
                                                    autoRange.max
                                                        ? `Previstos (${rangeLabel(autoRange)})`
                                                        : 'Según asistencia'
                                                }}
                                            </option>
                                            <option value="all">
                                                Cualquier número
                                            </option>
                                            <option
                                                v-for="count in playerChoices"
                                                :key="count"
                                                :value="count"
                                            >
                                                {{ count }}
                                                {{
                                                    count === 1
                                                        ? 'jugador'
                                                        : 'jugadores'
                                                }}
                                            </option>
                                        </select>
                                        <label
                                            v-if="playerCount"
                                            class="mt-1 flex min-h-11 items-center gap-2 text-sm"
                                        >
                                            <input
                                                v-model="idealOnly"
                                                type="checkbox"
                                                class="size-4 shrink-0 accent-brand"
                                            />
                                            Solo ideales para
                                            {{ playerRangeLabel }}
                                        </label>
                                    </div>
                                </template>
                            </CatalogFilters>
                        </div>
                        <div
                            class="proposal-save-bar mt-3 rounded-xl border border-border bg-card p-1.5"
                            :class="{
                                'sticky top-2 z-30 shadow-sm': hasChanges,
                            }"
                        >
                            <button
                                type="button"
                                :disabled="
                                    form.processing ||
                                    loading ||
                                    attendanceBusy ||
                                    !hasChanges
                                "
                                class="vote-premium-primary min-h-11 w-full rounded-lg bg-brand px-3 py-2 text-sm font-bold text-white disabled:bg-muted disabled:text-muted-foreground"
                                @click="save"
                            >
                                {{
                                    form.processing
                                        ? 'Guardando…'
                                        : `Guardar propuestas (${selected.length})`
                                }}
                            </button>
                            <p
                                v-if="saveMessage"
                                role="status"
                                class="mt-2 text-sm font-semibold text-zinc-700"
                            >
                                {{ saveMessage }}
                            </p>
                            <button
                                v-if="form.errors.original_ids"
                                type="button"
                                class="mt-2 min-h-11 text-sm font-bold text-brand-ink"
                                :disabled="
                                    loading || form.processing || attendanceBusy
                                "
                                @click="discardDraft"
                            >
                                Descartar mi borrador y ver las propuestas
                                actuales
                            </button>
                            <InputError
                                :message="Object.values(form.errors)[0]"
                                class="mt-2"
                            />
                        </div>
                        <h3
                            ref="resultHeading"
                            tabindex="-1"
                            class="mt-4 scroll-mt-24 text-sm font-bold text-zinc-700"
                            aria-live="polite"
                        >
                            {{ filteredGames.length }}
                            {{
                                filteredGames.length === 1
                                    ? 'juego disponible'
                                    : 'juegos disponibles'
                            }}
                            <span v-if="playerCount">
                                · para {{ playerRangeLabel }}
                                {{
                                    playerCount === 1 ? 'jugador' : 'jugadores'
                                }}</span
                            >
                        </h3>
                        <p
                            v-if="!filteredGames.length"
                            class="mt-3 text-sm text-zinc-600"
                        >
                            {{
                                !wishlistOnly
                                    ? 'No hay juegos con estos filtros.'
                                    : savedTotal
                                      ? 'Ninguno de tus juegos de «Me apetece» coincide con estos filtros.'
                                      : 'Aún no tienes juegos en «Me apetece». Pulsa el corazón de un juego para guardarlo.'
                            }}
                        </p>
                        <ul
                            v-else
                            class="mt-3 grid gap-3 min-[480px]:grid-cols-2"
                        >
                            <SuggestionGameItem
                                v-for="(game, index) in filteredGames.slice(
                                    0,
                                    visibleLimit,
                                )"
                                :key="game.id"
                                :game="game"
                                :index="index"
                                :cover-broken="
                                    !!game.image_url &&
                                    brokenCoverUrls.get(game.id) ===
                                        game.image_url
                                "
                                :selected="selected.includes(game.id)"
                                :open="openGame === game.id"
                                :detail="gameDetails[game.id]"
                                :proposal-text="proposalText(game.id)"
                                :disabled="form.processing"
                                :wishlist="
                                    wishlistContext
                                        ? {
                                              saved: savedGames.isSaved(
                                                  game.id,
                                              ),
                                              pending: savedGames.isPending(
                                                  game.id,
                                              ),
                                          }
                                        : null
                                "
                                @toggle-detail="toggleGameDetail(game)"
                                @retry-detail="loadGameDetail(game)"
                                @toggle="toggleGame(game.id)"
                                @toggle-wishlist="savedGames.toggle(game)"
                                @cover-error="markCoverAsBroken(game)"
                            />
                        </ul>
                        <button
                            v-if="filteredGames.length > visibleLimit"
                            type="button"
                            class="mt-2 min-h-11 text-sm font-bold text-brand-ink"
                            @click="visibleLimit += 12"
                        >
                            Mostrar más juegos
                        </button>
                    </template>
                </template>
            </template>
        </div>
    </section>
</template>
