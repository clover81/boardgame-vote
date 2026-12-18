<script setup lang="ts">
import InputError from '@/components/InputError.vue';

defineProps<{
    idPrefix: string;
    fromBgg: boolean;
    playerNumbers: number[];
    invalidIdealPlayers: number[];
    errors: Partial<
        Record<'min_players' | 'max_players' | 'ideal_player_counts', string>
    >;
}>();

defineEmits<{
    removeInvalidIdealPlayers: [];
}>();

const minPlayers = defineModel<number | null>('minPlayers', {
    required: true,
});
const maxPlayers = defineModel<number | null>('maxPlayers', {
    required: true,
});
const idealPlayerCounts = defineModel<number[]>('idealPlayerCounts', {
    required: true,
});
</script>

<template>
    <div>
        <h2 class="mb-3 font-semibold">Jugadores admitidos</h2>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label
                    :for="`${idPrefix}-min-players`"
                    class="mb-1 block text-sm"
                >
                    Mínimo
                </label>

                <input
                    :id="`${idPrefix}-min-players`"
                    v-model.number="minPlayers"
                    type="number"
                    min="1"
                    required
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                />
                <InputError :message="errors.min_players" />
            </div>

            <div>
                <label
                    :for="`${idPrefix}-max-players`"
                    class="mb-1 block text-sm"
                >
                    Máximo
                </label>

                <input
                    :id="`${idPrefix}-max-players`"
                    v-model.number="maxPlayers"
                    type="number"
                    min="1"
                    required
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                />
                <InputError :message="errors.max_players" />
            </div>
        </div>
    </div>

    <p
        v-if="fromBgg && (minPlayers === null || maxPlayers === null)"
        class="text-sm text-amber-700 dark:text-amber-300"
    >
        BGG no ha indicado un intervalo válido. Completa el número de jugadores
        antes de guardar.
    </p>

    <div>
        <h2 class="font-semibold">Número ideal de jugadores</h2>

        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
            Puedes seleccionar varios.
        </p>

        <p
            v-if="invalidIdealPlayers.length"
            role="alert"
            class="mt-2 text-sm font-semibold text-amber-700 dark:text-amber-300"
        >
            Revisa los números ideales
            {{ invalidIdealPlayers.join(', ') }}. Deben ser enteros entre 1 y 20
            y estar dentro del rango de jugadores del juego.
        </p>

        <button
            v-if="invalidIdealPlayers.length"
            type="button"
            class="mt-2 text-sm font-semibold underline"
            @click="$emit('removeInvalidIdealPlayers')"
        >
            Quitar números ideales no válidos
        </button>

        <div class="mt-3 flex flex-wrap gap-2">
            <label
                v-for="number in playerNumbers"
                :key="number"
                class="cursor-pointer"
            >
                <input
                    v-model="idealPlayerCounts"
                    type="checkbox"
                    :value="number"
                    class="peer sr-only"
                />

                <span
                    class="flex h-11 w-11 items-center justify-center rounded-full border font-semibold peer-checked:border-highlight peer-checked:bg-highlight peer-checked:text-black"
                >
                    {{ number }}
                </span>
            </label>
        </div>

        <p
            v-if="fromBgg && idealPlayerCounts.length"
            class="mt-2 text-xs text-zinc-500 dark:text-zinc-400"
        >
            Sugerido según las votaciones de jugadores de BoardGameGeek. Puedes
            modificarlo.
        </p>

        <InputError :message="errors.ideal_player_counts" />
    </div>
</template>
