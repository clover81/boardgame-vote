<script setup lang="ts">
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';

interface Player {
    id: number;
    name: string;
    is_active: boolean;
    color: string | null;
}

defineProps<{
    players: Player[];
}>();

const page = usePage();

const togglingPlayerId = ref<number | null>(null);

const togglePlayer = (player: Player) => {
    // Impedir nuevas pulsaciones mientras se procesa el cambio.
    if (togglingPlayerId.value !== null) return;

    togglingPlayerId.value = player.id;

    router.patch(
        `/players/${player.id}/toggle`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                togglingPlayerId.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Jugadores" />

    <AppLayout>
        <div
            class="clover-premium players-premium mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 sm:py-6"
        >
            <!-- Cabecera -->
            <div
                class="mb-4 flex flex-col gap-3 sm:mb-8 sm:flex-row sm:items-center sm:justify-between"
            >
                <h1
                    class="premium-heading text-2xl font-black tracking-tight sm:text-3xl"
                >
                    Jugadores habituales
                </h1>

                <Link
                    href="/players/create"
                    class="premium-primary inline-flex min-h-11 w-full items-center justify-center rounded-xl px-5 py-2.5 font-bold sm:w-auto sm:py-3"
                >
                    + Añadir jugador
                </Link>
            </div>

            <!-- Listado de jugadores -->
            <div
                v-if="players.length > 0"
                class="grid gap-3 sm:gap-4 lg:grid-cols-2"
            >
                <article
                    v-for="player in players"
                    :key="player.id"
                    class="premium-card player-premium-card group flex min-w-0 flex-col rounded-2xl p-3 transition-[border-color,box-shadow,transform] duration-200 motion-safe:hover:-translate-y-0.5 sm:p-5"
                >
                    <div class="flex min-w-0 items-center gap-3.5">
                        <span
                            class="player-premium-avatar flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl shadow-sm transition-colors duration-200 sm:h-14 sm:w-14"
                            :class="
                                playerMeepleColor(player.name, player.color)
                            "
                            aria-hidden="true"
                        >
                            <MeepleIcon class="h-8 w-8 shrink-0" />
                        </span>

                        <div class="min-w-0 flex-1">
                            <h2
                                class="text-lg font-bold break-words"
                                :class="
                                    playerNameColor(player.name, player.color)
                                "
                            >
                                {{ player.name }}
                            </h2>

                            <span
                                class="mt-1 inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 ring-inset"
                                :class="
                                    player.is_active
                                        ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:ring-emerald-900'
                                        : 'bg-zinc-100 text-zinc-600 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700'
                                "
                            >
                                <span
                                    aria-hidden="true"
                                    class="h-2 w-2 rounded-full"
                                    :class="
                                        player.is_active
                                            ? 'bg-emerald-500'
                                            : 'bg-zinc-400'
                                    "
                                ></span>
                                {{ player.is_active ? 'Activo' : 'Inactivo' }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="premium-divider mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-t pt-2 sm:mt-4 sm:gap-3 sm:pt-3"
                    >
                        <Link
                            :href="`/players/${player.id}`"
                            class="player-premium-link inline-flex min-h-11 items-center gap-1 rounded-lg text-sm font-bold hover:underline sm:text-base"
                        >
                            Estadísticas <span aria-hidden="true">→</span>
                        </Link>

                        <Link
                            :href="`/players/${player.id}/edit`"
                            class="player-premium-link inline-flex min-h-11 items-center gap-1.5 rounded-lg px-1 text-sm font-semibold hover:underline sm:text-base"
                        >
                            <PencilSparklesIcon class="h-4 w-4" /> Editar
                        </Link>

                        <button
                            type="button"
                            :disabled="togglingPlayerId !== null"
                            :aria-busy="togglingPlayerId === player.id"
                            class="min-h-11 rounded-xl border px-3 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#5200FF] disabled:cursor-wait disabled:opacity-60"
                            :class="
                                player.is_active
                                    ? 'border-zinc-300 text-zinc-700 hover:border-amber-300 hover:bg-amber-50 hover:text-amber-800 dark:border-zinc-700 dark:text-zinc-200 dark:hover:border-amber-700 dark:hover:bg-amber-950/40 dark:hover:text-amber-200'
                                    : 'border-violet-200 bg-violet-50 text-[#5200FF] hover:border-violet-400 hover:bg-violet-100 dark:border-violet-800 dark:bg-violet-950/30 dark:text-violet-200 dark:hover:bg-violet-900/40'
                            "
                            :aria-label="
                                togglingPlayerId === player.id
                                    ? `Actualizando a ${player.name}`
                                    : `${player.is_active ? 'Desactivar' : 'Activar'} a ${player.name}`
                            "
                            @click="togglePlayer(player)"
                        >
                            {{
                                togglingPlayerId === player.id
                                    ? 'Actualizando...'
                                    : player.is_active
                                      ? 'Desactivar'
                                      : 'Activar'
                            }}
                        </button>
                    </div>
                </article>
            </div>

            <!-- Sin jugadores -->
            <div
                v-else
                class="rounded-2xl border border-dashed p-10 text-center text-zinc-500"
            >
                Todavía no hay jugadores registrados.
            </div>
        </div>
        <ScrollToTopProgress
            :position-context="`players:${page.props.auth.user?.id}`"
            compact-on-mobile
        />
    </AppLayout>
</template>
