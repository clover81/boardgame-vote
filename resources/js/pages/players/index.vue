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
                class="grid gap-2 sm:gap-3 lg:grid-cols-2"
            >
                <!-- Fila compacta: toda la parte izquierda abre las estadísticas. -->
                <article
                    v-for="player in players"
                    :key="player.id"
                    class="premium-card player-premium-card group flex min-w-0 items-center gap-1 rounded-2xl p-2 pr-2.5 transition-[border-color,box-shadow,transform] duration-200 motion-safe:hover:-translate-y-0.5 sm:gap-2 sm:p-3"
                >
                    <Link
                        :href="`/players/${player.id}`"
                        :aria-label="`Estadísticas de ${player.name}`"
                        class="flex min-h-14 min-w-0 flex-1 items-center gap-3 rounded-xl p-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <span
                            class="player-premium-avatar flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl shadow-sm transition-colors duration-200 sm:h-12 sm:w-12"
                            :class="
                                playerMeepleColor(player.name, player.color)
                            "
                            aria-hidden="true"
                        >
                            <MeepleIcon class="h-7 w-7 shrink-0" />
                        </span>

                        <span class="min-w-0 flex-1">
                            <span
                                class="block text-base leading-tight font-bold break-words sm:text-lg"
                                :class="
                                    playerNameColor(player.name, player.color)
                                "
                            >
                                {{ player.name }}
                            </span>

                            <span
                                class="premium-metadata mt-0.5 flex items-center gap-1.5 text-xs font-semibold"
                            >
                                <span
                                    aria-hidden="true"
                                    class="h-2 w-2 shrink-0 rounded-full"
                                    :class="
                                        player.is_active
                                            ? 'bg-emerald-500'
                                            : 'bg-zinc-400'
                                    "
                                ></span>
                                {{ player.is_active ? 'Activo' : 'Inactivo' }}
                                <span aria-hidden="true">·</span>
                                <span
                                    class="player-premium-link group-hover:underline"
                                    >Estadísticas</span
                                >
                            </span>
                        </span>
                    </Link>

                    <Link
                        :href="`/players/${player.id}/edit`"
                        :aria-label="`Editar a ${player.name}`"
                        title="Editar"
                        class="player-premium-link inline-flex size-11 shrink-0 items-center justify-center rounded-xl hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:bg-zinc-800"
                    >
                        <PencilSparklesIcon class="h-5 w-5" />
                    </Link>

                    <button
                        type="button"
                        :disabled="togglingPlayerId !== null"
                        :aria-busy="togglingPlayerId === player.id"
                        class="min-h-11 shrink-0 rounded-xl px-2.5 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait disabled:opacity-60"
                        :class="
                            player.is_active
                                ? 'text-zinc-500 hover:bg-amber-50 hover:text-amber-800 dark:text-zinc-400 dark:hover:bg-amber-950/40 dark:hover:text-amber-200'
                                : 'border border-violet-200 bg-violet-50 text-brand-ink hover:border-violet-400 hover:bg-violet-100 dark:border-violet-800 dark:bg-violet-950/30 dark:text-violet-200 dark:hover:bg-violet-900/40'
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
