<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import type { PlayPollGame } from '@/types/play-form';

// Se edita el objeto del formulario: una expansión por juego elegido.
const expansionIds = defineModel<Record<number, number | null>>(
    'expansionIds',
    { required: true },
);

defineProps<{
    selectedGames: PlayPollGame[];
    error?: string;
}>();
</script>

<template>
    <section class="premium-panel rounded-2xl p-4 sm:p-6">
        <h2 class="text-xl font-bold">Expansiones jugadas</h2>

        <div
            v-for="game in selectedGames.filter(
                (game) => game.expansions.length,
            )"
            :key="game.id"
            class="mt-5"
        >
            <label
                :for="`played-expansion-${game.id}`"
                class="block text-sm font-bold"
            >
                {{ game.name }}

                <span class="font-normal text-zinc-500 dark:text-zinc-400">
                    (opcional)
                </span>
            </label>

            <select
                :id="`played-expansion-${game.id}`"
                v-model="expansionIds[game.id]"
                :disabled="!game.expansions.length"
                class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3 disabled:cursor-not-allowed disabled:opacity-50"
            >
                <option :value="null">Sin expansión</option>

                <option
                    v-for="expansion in game.expansions"
                    :key="expansion.id"
                    :value="expansion.id"
                >
                    {{ expansion.name }}
                </option>
            </select>

            <p
                v-if="!game.expansions.length"
                class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
            >
                Este juego no tiene expansiones activas.
            </p>
        </div>

        <InputError :message="error" />
    </section>
</template>
