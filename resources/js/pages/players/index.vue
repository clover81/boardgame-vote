<script setup lang="ts">
import PhotoHero from '@/components/PhotoHero.vue';
import { Users } from '@lucide/vue';
import { playerMeepleColor, playerNameColor } from '@/lib/player-colors';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { MoreHorizontal, UserCheck, UserMinus } from '@lucide/vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
            <PhotoHero
                title="Jugadores habituales"
                subtitle="Las personas con las que soléis jugar."
                kicker="Grupo · Clover"
                :icon="Users"
            />

            <div
                class="mt-3 mb-4 flex flex-col gap-3 sm:mb-8 sm:flex-row sm:items-center sm:justify-between"
            >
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
                    class="premium-card player-premium-card group flex min-w-0 items-center gap-1 rounded-2xl p-2 pr-1.5 transition-[border-color,box-shadow,transform] duration-200 motion-safe:hover:-translate-y-0.5 sm:gap-2 sm:p-3"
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

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                :disabled="togglingPlayerId !== null"
                                :aria-busy="togglingPlayerId === player.id"
                                :aria-label="
                                    togglingPlayerId === player.id
                                        ? `Actualizando a ${player.name}`
                                        : `Opciones de ${player.name}`
                                "
                                class="player-premium-link inline-flex size-11 shrink-0 items-center justify-center rounded-xl hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-wait disabled:opacity-60 dark:hover:bg-zinc-800"
                            >
                                <MoreHorizontal
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <DropdownMenuItem as-child>
                                <Link :href="`/players/${player.id}/edit`">
                                    <PencilSparklesIcon
                                        class="size-4"
                                        aria-hidden="true"
                                    />
                                    Editar nombre y color
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem @select="togglePlayer(player)">
                                <component
                                    :is="
                                        player.is_active ? UserMinus : UserCheck
                                    "
                                    class="size-4"
                                    aria-hidden="true"
                                />
                                {{
                                    player.is_active
                                        ? 'Desactivar jugador'
                                        : 'Volver a activar'
                                }}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </article>
            </div>

            <!-- Sin jugadores -->
            <div
                v-else
                class="rounded-2xl border border-dashed border-zinc-300 px-5 py-8 text-center dark:border-zinc-700"
            >
                <p class="text-lg font-black text-zinc-900 dark:text-zinc-100">
                    Aún no hay jugadores
                </p>
                <p
                    class="mx-auto mt-2 max-w-sm text-sm leading-6 text-zinc-600 dark:text-zinc-400"
                >
                    Añade a las personas con las que soléis jugar. Así podrás
                    invitarlas a las quedadas y apuntar quién juega cada
                    partida.
                </p>
                <Link
                    href="/players/create"
                    class="premium-primary mt-5 inline-flex min-h-11 items-center justify-center rounded-xl px-5 text-sm font-bold"
                >
                    + Añadir el primer jugador
                </Link>
            </div>
        </div>
        <ScrollToTopProgress
            :position-context="`players:${page.props.auth.user?.id}`"
            compact-on-mobile
        />
    </AppLayout>
</template>
