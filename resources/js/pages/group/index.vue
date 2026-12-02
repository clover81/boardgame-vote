<script setup lang="ts">
import { ref, watch, computed } from 'vue';
import type { GroupView } from '@/types/group-statistics';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    UsersRound, Dices, Trophy, Search,
    ChevronLeft, ChevronRight, CalendarDays,
} from '@lucide/vue';

import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import GroupNavigation from '@/components/GroupNavigation.vue';

import {
    playerNameColor,
    playerMeepleColor,
} from '@/lib/player-colors';

type Scope = 'all' | 'mine';

interface SharedPlay {
    id: number;
    played_at: string;
    team_result: 'won' | 'lost' | null;
    game: {
        id: number;
        name: string;
        image_url: string | null;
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
    };
}>();

const ownerOverview = computed(() => props.groupView.is_owner && props.groupView.preview_player_id === null);
const search = ref(props.filters.q);
const busy = ref(false);
const brokenImages = ref<number[]>([]);

watch(() => props.filters.q, value => {
    search.value = value;
});

const formatDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(date + 'T12:00:00Z'));

const applyFilters = (
    scope: Scope = props.filters.scope,
    q: string = search.value
) => {
    if (busy.value) return;

    busy.value = true;

    router.get('/group', {
        scope,
        q: q.trim(),
        ...(props.groupView.preview_player_id !== null ? { preview_player_id: props.groupView.preview_player_id } : {}),
    }, {
        preserveState: true,
        replace: true,
        onFinish: () => {
            busy.value = false;
        },
    });
};

const resetFilters = () => {
    search.value = '';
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

    <div class="clover-premium history-premium mx-auto box-border w-full min-w-0 max-w-7xl px-4 pt-4 pb-24 sm:px-6 sm:pt-6">

        <header
            class="relative isolate overflow-hidden rounded-2xl p-5 text-white sm:p-7"
            style="background:var(--premium-start)"
        >
            <img
                src="/images/catalog-shelf-comic.webp"
                alt=""
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-0 right-0 -z-10 h-full w-[55%] object-cover"
            />

            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 -z-10"
                style="background:linear-gradient(90deg,var(--premium-start) 30%,transparent 100%)"
            />

            <div class="relative max-w-[85%]">
                <p
                    class="flex items-center gap-2 text-xs font-bold"
                    style="color:var(--premium-ideal-start)"
                >
                    <UsersRound class="size-4" aria-hidden="true" />
                    Clover · Nuestro grupo
                </p>

                <h1 class="mt-2 text-3xl font-black tracking-tight sm:text-4xl">
                    Nuestro grupo
                </h1>

                <p class="mt-2 text-sm leading-6">
                    Revive las partidas que hemos compartido.
                </p>
            </div>
        </header>

        <div class="mt-4">
            <GroupNavigation active="history" :group-view="groupView" />
        </div>

        <p v-if="!groupView.is_owner" class="premium-metadata mt-3 text-sm">
            Tu jugador: <strong>{{ playerName }}</strong>
        </p>

        <section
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
                    :class="filters.scope === 'all'
                        ? 'premium-primary' : 'premium-outline'"
                    class="min-h-11 rounded-xl px-3 text-sm font-bold"
                    @click="applyFilters('all')"
                >
                    Todas las partidas
                </button>

                <button
                    type="button"
                    :disabled="busy"
                    :aria-pressed="filters.scope === 'mine'"
                    :class="filters.scope === 'mine'
                        ? 'premium-primary' : 'premium-outline'"
                    class="min-h-11 rounded-xl px-3 text-sm font-bold"
                    @click="applyFilters('mine')"
                >
                    {{ groupView.is_owner ? `Partidas de ${playerName}` : 'Mis partidas' }}
                </button>
            </div>

            <form
                class="flex min-w-0 gap-2"
                role="search"
                @submit.prevent="applyFilters()"
            >
                <input
                    v-model="search"
                    type="search"
                    maxlength="150"
                    aria-label="Buscar juego o expansión"
                    placeholder="Buscar juego o expansión..."
                    class="premium-control min-h-11 min-w-0 flex-1 rounded-xl border px-3 text-sm"
                />

                <button
                    type="submit"
                    :disabled="busy"
                    class="premium-outline flex min-h-11 shrink-0 items-center gap-2 rounded-xl px-3 text-sm font-bold"
                >
                    <Search class="size-4" aria-hidden="true" />
                    Buscar
                </button>
            </form>

            <button
                v-if="filters.q || filters.scope === 'mine'"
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

            <p class="premium-metadata text-sm" aria-live="polite">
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
                    <div class="flex h-24 w-20 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-800">
                        <img
                            v-if="play.game.image_url && !brokenImages.includes(play.game.id)"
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
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="premium-metadata flex items-center gap-1.5 text-xs">
                            <CalendarDays class="size-4 shrink-0" />
                            {{ formatDate(play.played_at) }}
                        </p>

                        <h3 class="premium-heading mt-1 wrap-anywhere text-lg font-black">
                            {{ play.game.name }}
                        </h3>

                        <p
                            v-if="play.expansion"
                            class="premium-metadata mt-1 wrap-anywhere text-xs"
                        >
                            + {{ play.expansion.name }}
                        </p>

                        <span
                            v-if="play.team_result"
                            class="mt-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-bold"
                            :class="play.team_result === 'won'
                                ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                : 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300'"
                        >
                            {{ play.team_result === 'won'
                                ? 'Victoria del equipo'
                                : 'Derrota del equipo' }}
                        </span>
                    </div>
                </div>

                <div
                    v-if="play.players.length"
                    class="premium-divider mt-3 flex flex-wrap gap-2 border-t pt-3"
                >
                    <span
                        v-for="participant in play.players"
                        :key="participant.id"
                        class="premium-pill inline-flex max-w-full items-center gap-1.5 rounded-lg px-2.5 py-2 text-xs font-bold"
                    >
                        <span
                            class="shrink-0"
                            :class="playerMeepleColor(
                                participant.name,
                                participant.color
                            )"
                        >
                            <MeepleIcon class="size-4" aria-hidden="true" />
                        </span>

                        <span :class="['wrap-anywhere', playerNameColor(participant.name, participant.color)]">
                            {{ participant.name }}
                            {{ participant.is_me ? (groupView.is_owner ? '(Vista previa)' : '(Tú)') : '' }}
                        </span>

                        <Trophy
                            v-if="participant.is_winner"
                            class="size-4 shrink-0 text-amber-600 dark:text-amber-400"
                            aria-label="Victoria registrada"
                        />
                    </span>
                </div>
            </article>
        </div>

        <div
            v-else
            class="premium-panel mt-4 rounded-2xl p-8 text-center"
        >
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
            Historial compartido por el organizador.
            Las partidas solo pueden ser modificadas por su propietario.
        </p>
    </div>

    <ScrollToTopProgress
        :remember-position="false"
        compact-on-mobile
    />
</template>
