<script setup lang="ts">
import PlayScoreValue from '@/components/PlayScoreValue.vue';
import PlayTeamScoreBadge from '@/components/PlayTeamScoreBadge.vue';
import { shortExpansionName } from '@/lib/expansion-name';
import { ref, watch, computed } from 'vue';
import type { GroupView } from '@/types/group-statistics';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    UsersRound,
    Dices,
    Trophy,
    Search,
    ChevronLeft,
    ChevronRight,
    CalendarDays,
    SlidersHorizontal,
    Plus,
} from '@lucide/vue';

import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import GroupNavigation from '@/components/GroupNavigation.vue';
import GroupHero from '@/components/GroupHero.vue';
import GroupCatalogCover from '@/components/GroupCatalogCover.vue';

import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';

type Scope = 'all' | 'mine';

interface SharedPlay {
    id: number;
    played_at: string;
    team_result: 'won' | 'lost' | null;
    team_score?: number | null;
    game: {
        id: number;
        name: string;
        image_url: string | null;
        catalog_url?: string | null;
    };
    expansion: {
        id: number;
        name: string;
    } | null;
    players: {
        id: number;
        name: string;
        color: string | null;
        is_me: boolean;
        is_winner: boolean;
        score?: number | null;
    }[];
}

const props = defineProps<{
    playerName: string;
    groupView: GroupView;
    plays: {
        data: SharedPlay[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: {
        scope: Scope;
        q: string;
        year: number | null;
        month: number | null;
        filter_player_id: number | null;
    };
    filterOptions: {
        years: number[];
        players: { id: number; name: string }[];
    };
}>();

const ownerOverview = computed(
    () =>
        props.groupView.is_owner && props.groupView.preview_player_id === null,
);
// Solo salen jugadores con alguna partida del grupo: sin ninguno, el
// historial está vacío de verdad y los filtros no tienen nada que filtrar.
const groupHasPlays = computed(() => props.filterOptions.players.length > 0);
const search = ref(props.filters.q);
const year = ref(props.filters.year);
const month = ref(props.filters.month);
const filterPlayer = ref(props.filters.filter_player_id);
const expandedFilters = ref(
    year.value !== null || month.value !== null || filterPlayer.value !== null,
);
const advancedCount = computed(
    () =>
        [year.value, month.value, filterPlayer.value].filter(
            (value) => value !== null,
        ).length,
);
const monthOptions = Array.from({ length: 12 }, (_, i) => ({
    value: i + 1,
    label: new Intl.DateTimeFormat('es-ES', {
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2026, i, 1))),
}));
const busy = ref(false);
const brokenImages = ref<number[]>([]);

watch(
    () => props.filters,
    (value) => {
        search.value = value.q;
        year.value = value.year;
        month.value = value.month;
        filterPlayer.value = value.filter_player_id;
        if (
            value.year !== null ||
            value.month !== null ||
            value.filter_player_id !== null
        ) {
            expandedFilters.value = true;
        }
    },
);

const formatDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(date + 'T12:00:00Z'));

const applyFilters = (
    scope: Scope = props.filters.scope,
    q: string = search.value,
) => {
    if (busy.value) return;

    busy.value = true;

    router.get(
        '/group',
        {
            scope,
            q: q.trim(),
            ...(year.value !== null ? { year: year.value } : {}),
            ...(month.value !== null ? { month: month.value } : {}),
            ...(filterPlayer.value !== null
                ? { filter_player_id: filterPlayer.value }
                : {}),
            ...(props.groupView.preview_player_id !== null
                ? { preview_player_id: props.groupView.preview_player_id }
                : {}),
        },
        {
            preserveState: true,
            replace: true,
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};

const resetFilters = () => {
    if (busy.value) return;
    search.value = '';
    year.value = null;
    month.value = null;
    filterPlayer.value = null;
    applyFilters('all', '');
};

const markBroken = (id: number) => {
    if (!brokenImages.value.includes(id)) {
        brokenImages.value.push(id);
    }
};
</script>

<template>
    <Head title="Nuestro grupo" />

    <div
        class="clover-premium history-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <GroupHero
            title="Nuestro grupo"
            kicker="Grupo"
            subtitle="Revive las partidas que hemos compartido."
            :icon="UsersRound"
        />

        <div class="mt-4">
            <GroupNavigation active="history" :group-view="groupView" />
        </div>

        <p v-if="!groupView.is_owner" class="premium-metadata mt-3 text-sm">
            Tu jugador: <strong>{{ playerName }}</strong>
        </p>

        <section
            v-if="groupHasPlays"
            class="premium-panel mt-4 space-y-3 rounded-2xl p-3 sm:p-5"
            aria-label="Filtros del historial"
        >
            <div
                v-if="!ownerOverview"
                role="group"
                aria-label="Partidas que quieres consultar"
                class="grid grid-cols-2 gap-2"
            >
                <button
                    type="button"
                    :disabled="busy"
                    :aria-pressed="filters.scope === 'all'"
                    :class="
                        filters.scope === 'all'
                            ? 'premium-primary'
                            : 'premium-outline'
                    "
                    class="min-h-11 rounded-xl px-3 text-sm font-bold"
                    @click="applyFilters('all')"
                >
                    Todas las partidas
                </button>

                <button
                    type="button"
                    :disabled="busy"
                    :aria-pressed="filters.scope === 'mine'"
                    :class="
                        filters.scope === 'mine'
                            ? 'premium-primary'
                            : 'premium-outline'
                    "
                    class="min-h-11 rounded-xl px-3 text-sm font-bold"
                    @click="applyFilters('mine')"
                >
                    {{
                        groupView.is_owner
                            ? `Partidas de ${playerName}`
                            : 'Mis partidas'
                    }}
                </button>
            </div>

            <!-- Buscador y filtros en una sola fila, como en Partidas. -->
            <div class="flex min-w-0 gap-2">
                <form
                    class="relative min-w-0 flex-1"
                    role="search"
                    @submit.prevent="applyFilters()"
                >
                    <input
                        v-model="search"
                        type="search"
                        enterkeyhint="search"
                        maxlength="150"
                        aria-label="Buscar juego o expansión"
                        placeholder="Juego o expansión…"
                        class="premium-control min-h-11 w-full min-w-0 rounded-xl border pr-11 pl-3 text-sm"
                    />
                    <button
                        type="submit"
                        :disabled="busy"
                        aria-label="Buscar"
                        title="Buscar"
                        class="premium-metadata absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl hover:text-brand-ink disabled:opacity-50 dark:hover:text-highlight-ink"
                    >
                        <Search class="size-4" aria-hidden="true" />
                    </button>
                </form>

                <button
                    type="button"
                    :aria-expanded="expandedFilters"
                    aria-controls="group-history-extra-filters"
                    :aria-label="
                        expandedFilters
                            ? 'Ocultar filtros de fecha y jugador'
                            : 'Filtros de fecha y jugador'
                    "
                    class="premium-outline flex min-h-11 shrink-0 items-center gap-1.5 rounded-xl px-3 text-sm font-bold"
                    :class="expandedFilters ? 'ring-2 ring-brand/30' : ''"
                    @click="expandedFilters = !expandedFilters"
                >
                    <SlidersHorizontal class="size-4" aria-hidden="true" />
                    Filtros
                    <span
                        v-if="advancedCount"
                        class="premium-pill rounded-full px-1.5 text-xs"
                        >{{ advancedCount }}</span
                    >
                </button>
            </div>
            <div
                v-show="expandedFilters"
                id="group-history-extra-filters"
                class="grid grid-cols-2 gap-2 sm:grid-cols-3"
            >
                <label
                    class="flex min-w-0 flex-col gap-1 text-xs font-semibold"
                >
                    Año
                    <select
                        v-model="year"
                        :disabled="busy"
                        class="premium-control min-h-11 w-full min-w-0 rounded-xl border px-2 text-sm"
                        @change="applyFilters()"
                    >
                        <option :value="null">Todos</option>
                        <option
                            v-for="item in filterOptions.years"
                            :key="item"
                            :value="item"
                        >
                            {{ item }}
                        </option>
                    </select>
                </label>
                <label
                    class="flex min-w-0 flex-col gap-1 text-xs font-semibold"
                >
                    Mes
                    <select
                        v-model="month"
                        :disabled="busy"
                        class="premium-control min-h-11 w-full min-w-0 rounded-xl border px-2 text-sm"
                        @change="applyFilters()"
                    >
                        <option :value="null">Todos</option>
                        <option
                            v-for="item in monthOptions"
                            :key="item.value"
                            :value="item.value"
                        >
                            {{ item.label }}
                        </option>
                    </select>
                </label>
                <label
                    class="col-span-2 flex min-w-0 flex-col gap-1 text-xs font-semibold sm:col-span-1"
                >
                    Jugador participante
                    <select
                        v-model="filterPlayer"
                        :disabled="busy"
                        class="premium-control min-h-11 w-full min-w-0 rounded-xl border px-2 text-sm"
                        @change="applyFilters()"
                    >
                        <option :value="null">Todos los jugadores</option>
                        <option
                            v-for="item in filterOptions.players"
                            :key="item.id"
                            :value="item.id"
                        >
                            {{ item.name }}
                        </option>
                    </select>
                </label>
            </div>
            <button
                v-if="filters.q || filters.scope === 'mine' || advancedCount"
                type="button"
                :disabled="busy"
                class="premium-metadata min-h-9 text-sm font-semibold hover:underline"
                @click="resetFilters"
            >
                Limpiar filtros
            </button>
        </section>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-2">
            <h2 class="premium-heading text-xl font-black">
                Historial de partidas
            </h2>

            <p
                v-if="groupHasPlays"
                class="premium-metadata text-sm"
                aria-live="polite"
            >
                {{ plays.total }}
                {{ plays.total === 1 ? 'partida' : 'partidas' }}
            </p>
        </div>

        <div
            v-if="plays.data.length"
            class="mt-3 grid min-w-0 gap-3 lg:grid-cols-2"
        >
            <article
                v-for="play in plays.data"
                :key="play.id"
                class="premium-card min-w-0 rounded-2xl p-3 sm:p-5"
            >
                <div class="flex min-w-0 gap-3 sm:gap-4">
                    <GroupCatalogCover
                        :href="play.game.catalog_url"
                        :name="play.game.name"
                        class="flex h-20 w-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 sm:h-24 sm:w-20 dark:bg-zinc-800"
                    >
                        <img
                            v-if="
                                play.game.image_url &&
                                !brokenImages.includes(play.game.id)
                            "
                            :src="play.game.image_url"
                            alt=""
                            loading="lazy"
                            class="h-full w-full object-contain"
                            @error="markBroken(play.game.id)"
                        />

                        <Dices
                            v-else
                            class="premium-heading size-9"
                            aria-hidden="true"
                        />
                    </GroupCatalogCover>

                    <div class="min-w-0 flex-1">
                        <p
                            class="premium-metadata flex items-center gap-1.5 text-xs"
                        >
                            <CalendarDays class="size-4 shrink-0" />
                            {{ formatDate(play.played_at) }}
                        </p>

                        <h3
                            class="premium-heading mt-1 text-lg leading-snug font-black wrap-anywhere"
                        >
                            {{ play.game.name }}
                        </h3>

                        <p
                            v-if="play.expansion"
                            class="premium-metadata mt-1 text-xs wrap-anywhere"
                        >
                            +
                            {{
                                shortExpansionName(
                                    play.game.name,
                                    play.expansion.name,
                                )
                            }}
                        </p>

                        <span
                            v-if="play.team_result"
                            class="mt-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-bold"
                            :class="
                                play.team_result === 'won'
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                    : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'
                            "
                        >
                            {{
                                play.team_result === 'won'
                                    ? 'Victoria del equipo'
                                    : 'Derrota del equipo'
                            }}
                        </span>
                        <PlayTeamScoreBadge
                            v-if="play.team_score != null"
                            class="mt-2 ml-1"
                            :value="play.team_score"
                        />
                    </div>
                </div>

                <div
                    v-if="play.players.length"
                    class="premium-divider mt-2 flex flex-wrap gap-1.5 border-t pt-2 sm:mt-3 sm:gap-2 sm:pt-3"
                >
                    <span
                        v-for="participant in play.players"
                        :key="participant.id"
                        class="premium-pill inline-flex max-w-full items-center gap-1 rounded-lg px-2 py-1.5 text-xs font-bold sm:gap-1.5 sm:px-2.5 sm:py-2"
                    >
                        <span
                            class="shrink-0"
                            :class="
                                playerMeepleColor(
                                    participant.name,
                                    participant.color,
                                )
                            "
                        >
                            <MeepleIcon class="size-4" aria-hidden="true" />
                        </span>

                        <span
                            :class="[
                                'wrap-anywhere',
                                playerNameColor(
                                    participant.name,
                                    participant.color,
                                ),
                            ]"
                        >
                            {{ participant.name }}
                            {{
                                participant.is_me
                                    ? groupView.is_owner
                                        ? '(vista previa)'
                                        : '(tú)'
                                    : ''
                            }}
                        </span>

                        <Trophy
                            v-if="participant.is_winner"
                            class="size-4 shrink-0 text-amber-600 dark:text-amber-400"
                            aria-label="Victoria registrada"
                        />
                        <PlayScoreValue
                            v-if="participant.score != null"
                            :value="participant.score"
                        />
                    </span>
                </div>
            </article>
        </div>

        <div
            v-else-if="!groupHasPlays"
            class="premium-panel mt-4 rounded-2xl p-8 text-center"
        >
            <Dices class="premium-heading mx-auto size-10" />

            <p class="premium-heading mt-3 font-bold">
                Todavía no hay partidas del grupo
            </p>

            <p class="premium-metadata mt-2 text-sm">
                {{
                    ownerOverview
                        ? 'Cuando registres vuestra primera partida, aparecerá aquí con quién jugó y quién ganó.'
                        : 'Cuando se registre la primera partida, aparecerá aquí con quién jugó y quién ganó.'
                }}
            </p>

            <Link
                v-if="ownerOverview"
                href="/plays/create?back=%2Fgroup"
                class="premium-primary mt-5 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-5 py-2.5 text-sm font-bold"
            >
                <Plus class="size-4" aria-hidden="true" />
                Registrar partida
            </Link>
        </div>

        <div v-else class="premium-panel mt-4 rounded-2xl p-8 text-center">
            <Dices class="premium-heading mx-auto size-10" />

            <p class="premium-heading mt-3 font-bold">
                No hay partidas que mostrar
            </p>

            <p class="premium-metadata mt-2 text-sm">
                Prueba a cambiar los filtros de búsqueda.
            </p>
        </div>

        <nav
            v-if="plays.last_page > 1"
            aria-label="Páginas del historial"
            class="mt-5 flex items-center justify-between gap-2"
        >
            <component
                :is="plays.prev_page_url ? Link : 'span'"
                :href="plays.prev_page_url ?? undefined"
                class="premium-outline flex min-h-11 items-center gap-1 rounded-xl px-3 text-sm font-bold"
                :class="{ 'opacity-40': !plays.prev_page_url }"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
                Anterior
            </component>

            <p class="premium-metadata text-center text-xs">
                {{ plays.current_page }} de {{ plays.last_page }}
            </p>

            <component
                :is="plays.next_page_url ? Link : 'span'"
                :href="plays.next_page_url ?? undefined"
                class="premium-outline flex min-h-11 items-center gap-1 rounded-xl px-3 text-sm font-bold"
                :class="{ 'opacity-40': !plays.next_page_url }"
            >
                Siguiente
                <ChevronRight class="size-4" aria-hidden="true" />
            </component>
        </nav>

        <p class="premium-metadata mt-6 text-center text-xs leading-5">
            Historial compartido por el organizador. Las partidas solo pueden
            ser modificadas por su propietario.
        </p>
    </div>

    <ScrollToTopProgress :remember-position="false" compact-on-mobile />
</template>
