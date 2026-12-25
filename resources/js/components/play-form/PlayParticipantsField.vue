<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerNameColor } from '@/lib/player-colors';
import type { PlayFormPlayer } from '@/types/play-form';

const playerIds = defineModel<number[]>('playerIds', { required: true });

defineProps<{
    players: PlayFormPlayer[];
    heading: string;
    description?: string;
    error?: string;
}>();
</script>

<template>
    <section class="premium-panel rounded-2xl p-4 sm:p-6">
        <h2 class="text-xl font-bold">{{ heading }}</h2>

        <p
            v-if="description && players.length"
            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
        >
            {{ description }}
        </p>

        <div
            v-if="players.length"
            class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2 sm:grid-cols-2 sm:gap-3 lg:grid-cols-3"
        >
            <label
                v-for="player in players"
                :key="player.id"
                class="relative cursor-pointer"
            >
                <input
                    v-model="playerIds"
                    type="checkbox"
                    :value="player.id"
                    class="peer sr-only"
                />

                <div
                    class="flex h-full min-h-12 items-center gap-2 rounded-xl border-2 border-zinc-200 bg-white px-3 py-2.5 font-semibold text-zinc-900 shadow-sm transition-[transform,border-color,background-color,box-shadow] duration-200 peer-checked:border-brand peer-checked:bg-violet-50 peer-checked:ring-2 peer-checked:ring-brand/20 peer-focus-visible:ring-4 peer-focus-visible:ring-violet-400/40 hover:-translate-y-0.5 hover:border-violet-400 hover:shadow-[0_8px_20px_rgba(82,0,255,0.10)] motion-reduce:transform-none motion-reduce:transition-none sm:min-h-14 sm:gap-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100 dark:peer-checked:bg-violet-950/30"
                >
                    <span
                        :class="[
                            'inline-flex min-w-0 items-center gap-1.5',
                            playerNameColor(player.name),
                        ]"
                    >
                        <MeepleIcon
                            class="h-3.5 w-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="min-w-0 break-words hyphens-auto">{{
                            player.name
                        }}</span>
                    </span>
                </div>

                <!-- El check va en la esquina para no quitar ancho al nombre
                     (como al elegir jugadores de una votación). -->
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-highlight text-xs font-black text-black transition-opacity duration-150 sm:size-6"
                    :class="
                        playerIds.includes(player.id)
                            ? 'opacity-100'
                            : 'opacity-0'
                    "
                >
                    ✓
                </span>
            </label>
        </div>

        <div v-else class="mt-3">
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Añade o reactiva un jugador para poder seleccionarlo.
            </p>
            <Link
                href="/players"
                class="mt-1 inline-flex min-h-11 items-center rounded text-sm font-bold text-brand-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-highlight-ink"
            >
                Gestionar jugadores
            </Link>
        </div>

        <InputError :message="error" />
    </section>
</template>
