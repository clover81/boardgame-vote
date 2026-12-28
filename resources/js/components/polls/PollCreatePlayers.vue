<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { UsersRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor } from '@/lib/player-colors';

defineProps<{
    processing: boolean;
    players: Array<{ id: number; name: string }>;
    selectedIds: number[];
    error?: string;
}>();

const emit = defineEmits<{
    toggle: [playerId: number];
}>();
</script>

<template>
    <section
        :inert="processing"
        id="poll-players"
        class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
    >
        <div class="flex items-center gap-3">
            <div
                class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
            >
                2
            </div>

            <div>
                <p class="font-bold text-zinc-900 dark:text-zinc-100">
                    ¿Quién juega?
                </p>

                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    El número de participantes determinará qué juegos son
                    ideales.
                </p>
            </div>
        </div>

        <!-- Tarjetas de tamaño fijo: seleccionar solo cambia colores y marca -->
        <div
            class="mt-4 grid w-full grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4"
        >
            <button
                v-for="player in players"
                :key="player.id"
                type="button"
                @click="emit('toggle', player.id)"
                :aria-pressed="selectedIds.includes(player.id)"
                class="relative box-border flex h-full min-h-14 w-full min-w-0 items-center gap-1.5 rounded-xl border-2 px-2 py-2 text-left transition-colors duration-150 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-highlight sm:h-16"
                :class="
                    selectedIds.includes(player.id)
                        ? 'border-brand bg-brand/15 dark:bg-brand/20'
                        : 'border-zinc-200 bg-zinc-50 hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-600'
                "
            >
                <span
                    class="min-w-0 flex-1 text-sm leading-snug font-bold text-zinc-900 sm:text-base dark:text-white"
                >
                    <span
                        :class="[
                            'flex min-w-0 items-center gap-1.5',
                            playerNameColor(player.name),
                        ]"
                        ><MeepleIcon class="h-3.5 w-3.5 shrink-0" /><span
                            class="min-w-0 break-words hyphens-auto"
                            >{{ player.name }}</span
                        ></span
                    >
                </span>

                <!-- El check va en la esquina para no quitar ancho al nombre -->
                <span
                    aria-hidden="true"
                    class="absolute -top-1.5 -right-1.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-highlight text-xs font-black text-black transition-opacity duration-150 sm:size-6"
                    :class="
                        selectedIds.includes(player.id)
                            ? 'opacity-100'
                            : 'opacity-0'
                    "
                >
                    ✓
                </span>
            </button>
        </div>

        <div
            v-if="players.length < 2"
            data-poll-few-players
            class="mt-4 rounded-xl bg-orange-100 p-4 text-sm text-orange-800 dark:bg-orange-950/30 dark:text-orange-300"
        >
            <p class="font-semibold">
                {{
                    players.length
                        ? 'Para votar hacen falta al menos dos jugadores.'
                        : 'Todavía no tienes jugadores habituales.'
                }}
            </p>
            <Link
                href="/players/create"
                class="mt-1 inline-flex min-h-11 items-center font-bold underline"
            >
                Añadir jugador
            </Link>
        </div>

        <div
            v-if="selectedIds.length"
            class="mt-5 inline-flex rounded-full bg-highlight px-4 py-2 font-bold text-black"
        >
            <UsersRound
                class="mr-1 inline-block size-4 shrink-0 align-[-0.15em] text-black"
                :stroke-width="2.2"
                role="img"
                aria-label="Jugadores"
            />
            {{ selectedIds.length }}

            {{ selectedIds.length === 1 ? 'jugador' : 'jugadores' }}
        </div>

        <InputError :message="error" />
    </section>
</template>
