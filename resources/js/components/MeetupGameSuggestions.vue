<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Dices, ExternalLink, Heart, RefreshCw, UsersRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import WishlistHeartButton from '@/components/wishlist/WishlistHeartButton.vue';
import WishlistImportOffer from '@/components/wishlist/WishlistImportOffer.vue';
import {
    useGameWishlist,
    useWishlistImportOffer,
} from '@/composables/useGameWishlist';
import type { WishlistContext } from '@/lib/game-wishlist';
import { proposalLabel, wishlistToPropose } from '@/lib/meetup-proposals';
import { gameSearchTerms } from '@/lib/search-text';
import { matchesPollGameFilters } from '@/lib/poll-game-filters';

interface Game {
    id: number;
    name: string;
    image_url: string | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: string | number | null;
    game_modes: string[] | null;
    game_mode: string | null;
    ideal_player_counts: number[];
    detail_url: string;
}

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

interface GameDetail {
    description: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
}

const props = defineProps<{
    slots: Slot[];
    turns: Turn[];
    guestCount: number;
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
const playerFilters = ref<Record<number, number | 'auto' | 'all'>>({});
const playerFilter = computed({
    get: () => playerFilters.value[slot.value.slot] ?? 'auto',
    set: (value) => {
        playerFilters.value[slot.value.slot] = value;
    },
});
const attendance = computed(() =>
    props.turns.find((turn) => turn.slot === slot.value.slot),
);
const expectedPlayers = computed(
    () => attendance.value?.confirmed || attendance.value?.maybe || 0,
);
const playerCount = computed(() => {
    if (playerFilter.value === 'auto') return expectedPlayers.value;
    return playerFilter.value === 'all' ? 0 : playerFilter.value;
});
const playerOptions = computed(() =>
    Math.max(props.guestCount, playerCount.value),
);
const openGame = ref<number | null>(null);
const gameDetails = ref<Record<number, GameDetail | 'loading' | 'error'>>({});
const idealOnly = ref(false);
const difficulty = ref('all');
const duration = ref('all');
const mode = ref('all');
const visibleLimit = ref(12);

// «Me apetece jugar» es la lista personal y sirve para elegir: guardar no
// propone y proponer no guarda. «Proponer mis Me apetece» solo marca en el
// borrador; nada se propone hasta pulsar «Guardar propuestas».
const wishlistContext = ref<WishlistContext | null>(null);
const savedGames = useGameWishlist(
    () => wishlistContext.value,
    () => (games.value ?? []).map((game) => game.id),
);
const wishlistOnly = ref(false);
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
const terms = computed(() => gameSearchTerms(query.value));
const matchingGames = computed(() =>
    (games.value ?? []).filter(
        (game) =>
            (!playerCount.value ||
                (game.min_players !== null &&
                    game.max_players !== null &&
                    game.min_players <= playerCount.value &&
                    playerCount.value <= game.max_players &&
                    (!idealOnly.value ||
                        game.ideal_player_counts.includes(
                            playerCount.value,
                        )))) &&
            matchesPollGameFilters(game, {
                terms: terms.value,
                difficulty: difficulty.value,
                duration: duration.value,
                mode: mode.value,
            }),
    ),
);
const savedMatchingCount = computed(() =>
    savedGames.countSaved(matchingGames.value.map((game) => game.id)),
);
const savedTotal = computed(() =>
    savedGames.countSaved((games.value ?? []).map((game) => game.id)),
);
const filteredGames = computed(() =>
    wishlistOnly.value
        ? matchingGames.value.filter((game) => savedGames.isSaved(game.id))
        : matchingGames.value,
);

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
        playerCount,
        idealOnly,
        difficulty,
        duration,
        mode,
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
        onSuccess: (page) => {
            const previousCount = selected.value.length;
            games.value = page.props.suggestionGames as Game[];
            wishlistContext.value =
                (page.props.suggestionWishlist as
                    | WishlistContext
                    | undefined) ?? null;
            openGame.value = null;
            gameDetails.value = {};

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

const externalUrl = (value: string | null | undefined) => {
    if (!value) return undefined;
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol)
            ? url.href
            : undefined;
    } catch {
        return undefined;
    }
};

const loadGameDetail = async (game: Game) => {
    gameDetails.value[game.id] = 'loading';
    try {
        const response = await fetch(game.detail_url, {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error('Game detail unavailable');
        gameDetails.value[game.id] = (await response.json()) as GameDetail;
    } catch {
        gameDetails.value[game.id] = 'error';
    }
};

const toggleGameDetail = (game: Game) => {
    openGame.value = openGame.value === game.id ? null : game.id;
    if (openGame.value !== null && !gameDetails.value[game.id])
        void loadGameDetail(game);
};

const currentGameDetail = computed(() => {
    const detail =
        openGame.value === null ? null : gameDetails.value[openGame.value];
    return detail && typeof detail === 'object' ? detail : null;
});

const toggleCatalog = () => {
    if (!expanded.value && games.value === null && props.attendanceBusy) return;

    expanded.value = !expanded.value;
    if (expanded.value && games.value === null) loadGames();
};

const selectSlot = (number: number) => {
    activeSlot.value = number;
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

const control =
    'mt-1 min-h-11 w-full min-w-0 rounded-lg border border-zinc-300 bg-white px-2.5 text-sm';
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
                class="min-h-11 rounded-lg px-2 text-sm font-bold text-brand-ink hover:underline"
                :disabled="!expanded && games === null && attendanceBusy"
                :aria-expanded="expanded"
                aria-controls="meetup-suggestions-picker"
                @click="toggleCatalog"
            >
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

        <div v-if="expanded" id="meetup-suggestions-picker" class="mt-2">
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
            <div class="flex flex-wrap gap-2" aria-label="Turnos" role="group">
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
                <p class="text-sm font-semibold text-violet-950 tabular-nums">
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
                        <label class="mt-3 block text-sm font-bold">
                            Buscar juego
                            <input
                                v-model="query"
                                type="search"
                                :class="control"
                                placeholder="Nombre del juego"
                            />
                        </label>
                        <div
                            v-if="wishlistContext"
                            class="mt-2 flex flex-wrap gap-2"
                        >
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3.5 text-sm font-bold tabular-nums"
                                :class="
                                    wishlistOnly
                                        ? 'border-brand bg-brand text-white'
                                        : 'border-zinc-300 text-brand-ink'
                                "
                                :aria-pressed="wishlistOnly"
                                @click="wishlistOnly = !wishlistOnly"
                            >
                                <Heart
                                    class="size-4 shrink-0"
                                    :class="{ 'fill-current': wishlistOnly }"
                                    aria-hidden="true"
                                />
                                Solo «Me apetece» ({{ savedMatchingCount }})
                            </button>
                            <button
                                v-if="wishlistPending.length"
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-violet-100 px-3.5 text-sm font-bold text-violet-900 tabular-nums hover:bg-violet-200 disabled:opacity-60"
                                :disabled="form.processing"
                                @click="proposeWishlist"
                            >
                                Proponer mis «Me apetece» ({{
                                    wishlistPending.length
                                }})
                            </button>
                        </div>
                        <details
                            class="mt-2 rounded-xl border border-zinc-200 p-2.5"
                        >
                            <summary
                                class="flex min-h-9 cursor-pointer items-center text-sm font-bold text-brand-ink"
                            >
                                Filtros
                            </summary>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="min-w-0 text-xs font-bold"
                                    >Jugadores
                                    <select
                                        v-model="playerFilter"
                                        :class="control"
                                    >
                                        <option value="auto">
                                            {{
                                                expectedPlayers
                                                    ? `Previstos (${expectedPlayers})`
                                                    : 'Según asistencia'
                                            }}
                                        </option>
                                        <option value="all">Cualquiera</option>
                                        <option
                                            v-for="count in playerOptions"
                                            :key="count"
                                            :value="count"
                                        >
                                            {{ count }}
                                        </option>
                                    </select>
                                </label>
                                <label class="min-w-0 text-xs font-bold"
                                    >Duración máxima
                                    <select v-model="duration" :class="control">
                                        <option value="all">Cualquiera</option>
                                        <option
                                            v-for="limit in [
                                                30, 60, 90, 120, 180,
                                            ]"
                                            :key="limit"
                                            :value="String(limit)"
                                        >
                                            {{ limit }} min
                                        </option>
                                    </select>
                                </label>
                                <label class="min-w-0 text-xs font-bold"
                                    >Dificultad
                                    <select
                                        v-model="difficulty"
                                        :class="control"
                                    >
                                        <option value="all">Cualquiera</option>
                                        <option value="easy">Ligero</option>
                                        <option value="medium">Medio</option>
                                        <option value="hard">Experto</option>
                                    </select>
                                </label>
                                <label class="min-w-0 text-xs font-bold"
                                    >Modalidad
                                    <select v-model="mode" :class="control">
                                        <option value="all">Cualquiera</option>
                                        <option value="competitive">
                                            Competitivo
                                        </option>
                                        <option value="cooperative">
                                            Cooperativo
                                        </option>
                                        <option value="semi_cooperative">
                                            Semicooperativo
                                        </option>
                                        <option value="unknown">
                                            Sin clasificar
                                        </option>
                                    </select>
                                </label>
                            </div>
                            <label
                                v-if="playerCount"
                                class="mt-2 flex min-h-11 items-center gap-2 text-sm"
                            >
                                <input
                                    v-model="idealOnly"
                                    type="checkbox"
                                    class="size-4 accent-brand"
                                />
                                Solo ideales a {{ playerCount }}
                            </label>
                        </details>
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
                        <ul v-else class="mt-3 grid gap-2 sm:grid-cols-2">
                            <li
                                v-for="game in filteredGames.slice(
                                    0,
                                    visibleLimit,
                                )"
                                :key="game.id"
                                class="overflow-hidden rounded-xl border border-zinc-200"
                                :class="{
                                    'bg-violet-50': selected.includes(game.id),
                                }"
                            >
                                <div
                                    class="flex items-center gap-2 px-2.5 py-1.5"
                                >
                                    <button
                                        type="button"
                                        class="flex min-h-11 min-w-0 flex-1 items-center gap-2 text-left"
                                        :aria-label="`${openGame === game.id ? 'Ocultar' : 'Ver'} ficha de ${game.name}`"
                                        :aria-expanded="openGame === game.id"
                                        :aria-controls="
                                            openGame === game.id
                                                ? `suggestion-game-${game.id}`
                                                : undefined
                                        "
                                        @click="toggleGameDetail(game)"
                                    >
                                        <img
                                            v-if="game.image_url"
                                            :src="game.image_url"
                                            alt=""
                                            loading="lazy"
                                            referrerpolicy="no-referrer"
                                            class="size-10 shrink-0 rounded object-contain"
                                        />
                                        <span
                                            class="min-w-0 text-sm font-bold wrap-anywhere"
                                        >
                                            {{ game.name }}
                                            <span
                                                v-if="game.min_players"
                                                class="mt-0.5 block text-xs font-normal text-zinc-600"
                                            >
                                                {{
                                                    game.min_players ===
                                                    game.max_players
                                                        ? game.min_players
                                                        : `${game.min_players}–${game.max_players}`
                                                }}
                                                jugadores
                                            </span>
                                            <span
                                                v-if="proposalText(game.id)"
                                                :id="`suggestion-count-${game.id}`"
                                                class="mt-1 flex items-center gap-1 text-xs font-semibold text-violet-800"
                                            >
                                                <UsersRound
                                                    class="size-3.5 shrink-0"
                                                    aria-hidden="true"
                                                />
                                                {{ proposalText(game.id) }}
                                            </span>
                                            <span
                                                class="mt-1 block text-xs font-semibold text-brand-ink"
                                                >{{
                                                    openGame === game.id
                                                        ? 'Ocultar ficha'
                                                        : 'Ver ficha'
                                                }}</span
                                            >
                                        </span>
                                    </button>
                                    <WishlistHeartButton
                                        v-if="wishlistContext"
                                        variant="plain"
                                        :saved="savedGames.isSaved(game.id)"
                                        :pending="savedGames.isPending(game.id)"
                                        :game-name="game.name"
                                        @toggle="savedGames.toggle(game)"
                                    />
                                    <label
                                        class="flex size-11 shrink-0 cursor-pointer items-center justify-center"
                                    >
                                        <input
                                            type="checkbox"
                                            :aria-label="`Proponer ${game.name}`"
                                            :aria-describedby="
                                                proposalText(game.id)
                                                    ? `suggestion-count-${game.id}`
                                                    : undefined
                                            "
                                            :checked="
                                                selected.includes(game.id)
                                            "
                                            :disabled="form.processing"
                                            class="size-5 accent-brand"
                                            @change="toggleGame(game.id)"
                                        />
                                    </label>
                                </div>
                                <div
                                    v-if="openGame === game.id"
                                    :id="`suggestion-game-${game.id}`"
                                    class="border-t border-zinc-200 px-3 py-2.5 text-sm"
                                >
                                    <p
                                        v-if="
                                            gameDetails[game.id] === 'loading'
                                        "
                                        role="status"
                                    >
                                        Cargando ficha…
                                    </p>
                                    <template
                                        v-else-if="
                                            gameDetails[game.id] === 'error'
                                        "
                                    >
                                        <p role="alert">
                                            No se ha podido cargar la ficha.
                                        </p>
                                        <button
                                            type="button"
                                            class="min-h-11 font-bold text-brand-ink"
                                            @click="loadGameDetail(game)"
                                        >
                                            Reintentar
                                        </button>
                                    </template>
                                    <template v-else-if="currentGameDetail">
                                        <p
                                            class="wrap-anywhere whitespace-pre-line text-zinc-700"
                                        >
                                            {{
                                                currentGameDetail.description ||
                                                'Todavía no hay una descripción.'
                                            }}
                                        </p>
                                        <div class="mt-2 flex flex-wrap gap-2">
                                            <a
                                                :href="
                                                    externalUrl(
                                                        currentGameDetail.youtube_url,
                                                    ) ??
                                                    `https://www.youtube.com/results?search_query=${encodeURIComponent(`tutorial juego de mesa ${game.name} español`)}`
                                                "
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="vote-premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 font-bold text-brand-ink"
                                            >
                                                {{
                                                    externalUrl(
                                                        currentGameDetail.youtube_url,
                                                    )
                                                        ? 'Ver tutorial'
                                                        : 'Buscar tutorial'
                                                }}
                                                <ExternalLink
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />
                                            </a>
                                            <a
                                                v-if="
                                                    externalUrl(
                                                        currentGameDetail.bgg_url,
                                                    )
                                                "
                                                :href="
                                                    externalUrl(
                                                        currentGameDetail.bgg_url,
                                                    )
                                                "
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="vote-premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 font-bold text-brand-ink"
                                            >
                                                BGG
                                                <ExternalLink
                                                    class="size-3.5"
                                                    aria-hidden="true"
                                                />
                                            </a>
                                        </div>
                                    </template>
                                </div>
                            </li>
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
                    <button
                        type="button"
                        :disabled="
                            form.processing ||
                            loading ||
                            attendanceBusy ||
                            !hasChanges
                        "
                        class="vote-premium-primary mt-3 min-h-11 w-full rounded-xl bg-brand px-4 py-2 text-sm font-bold text-white disabled:opacity-60"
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
                </template>
                <button
                    v-if="form.errors.original_ids"
                    type="button"
                    class="mt-2 min-h-11 text-sm font-bold text-brand-ink"
                    :disabled="loading || form.processing || attendanceBusy"
                    @click="discardDraft"
                >
                    Descartar mi borrador y ver las propuestas actuales
                </button>
                <InputError
                    :message="Object.values(form.errors)[0]"
                    class="mt-2"
                />
            </template>
        </div>
    </section>
</template>
