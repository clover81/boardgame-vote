<script setup lang="ts">
import { Handshake, Swords } from '@lucide/vue';

import InputError from '@/components/InputError.vue';

defineProps<{
    idPrefix: string;
    errors: Partial<
        Record<
            'min_playtime' | 'max_playtime' | 'complexity' | 'game_modes',
            string
        >
    >;
}>();

const minPlaytime = defineModel<number | null>('minPlaytime', {
    required: true,
});
const maxPlaytime = defineModel<number | null>('maxPlaytime', {
    required: true,
});
const complexity = defineModel<number | null>('complexity', { required: true });
const gameModes = defineModel<string[]>('gameModes', { required: true });
const shortDescription = defineModel<string>('shortDescription', {
    required: true,
});
const additionalInformation = defineModel<string>('additionalInformation', {
    required: true,
});
</script>

<template>
    <div>
        <h2 class="mb-3 font-semibold">Duración aproximada</h2>

        <div class="grid grid-cols-2 gap-4">
            <div class="min-w-0">
                <label
                    :for="`${idPrefix}-min-playtime`"
                    class="mb-1 block text-sm"
                >
                    Mínimo (min)
                </label>
                <input
                    :id="`${idPrefix}-min-playtime`"
                    v-model.number="minPlaytime"
                    type="number"
                    min="1"
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                />
                <InputError :message="errors.min_playtime" />
            </div>

            <div class="min-w-0">
                <label
                    :for="`${idPrefix}-max-playtime`"
                    class="mb-1 block text-sm"
                >
                    Máximo (min)
                </label>
                <input
                    :id="`${idPrefix}-max-playtime`"
                    v-model.number="maxPlaytime"
                    type="number"
                    min="1"
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                />
                <InputError :message="errors.max_playtime" />
            </div>
        </div>
    </div>

    <div>
        <label :for="`${idPrefix}-complexity`" class="mb-2 block font-semibold">
            Dificultad
        </label>

        <input
            :id="`${idPrefix}-complexity`"
            :aria-describedby="`${idPrefix}-complexity-hint`"
            v-model.number="complexity"
            type="number"
            min="1"
            max="5"
            step="0.01"
            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
            placeholder="Ej: 2.82"
        />
        <p
            :id="`${idPrefix}-complexity-hint`"
            class="mt-1.5 text-sm text-zinc-500 dark:text-zinc-400"
        >
            De 1 (ligero) a 5 (muy exigente), como en BoardGameGeek.
        </p>
        <InputError :message="errors.complexity" />
    </div>

    <div>
        <fieldset>
            <legend class="mb-3 font-semibold">Modalidades de juego</legend>

            <div class="space-y-3">
                <label class="flex cursor-pointer items-center gap-3">
                    <input
                        v-model="gameModes"
                        type="checkbox"
                        value="competitive"
                        class="h-5 w-5 accent-brand"
                    />
                    <span
                        ><Swords
                            class="mr-1 inline h-3.5 w-3.5 shrink-0 text-orange-400"
                        />
                        Competitivo</span
                    >
                </label>

                <label class="flex cursor-pointer items-center gap-3">
                    <input
                        v-model="gameModes"
                        type="checkbox"
                        value="cooperative"
                        class="h-5 w-5 accent-brand"
                    />
                    <span
                        ><Handshake
                            class="mr-1 inline h-3.5 w-3.5 shrink-0 text-blue-500"
                        />
                        Cooperativo</span
                    >
                </label>

                <label class="flex cursor-pointer items-center gap-3">
                    <input
                        v-model="gameModes"
                        type="checkbox"
                        value="semi_cooperative"
                        class="h-5 w-5 accent-brand"
                    />
                    <span
                        ><span
                            class="mr-1 inline-block w-3.5"
                            aria-hidden="true"
                        />
                        Semicooperativo</span
                    >
                </label>
            </div>

            <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                Puedes seleccionar varias modalidades. Si no las conoces, puedes
                dejarlas sin marcar.
            </p>

            <InputError :message="errors.game_modes" />
        </fieldset>
    </div>

    <div>
        <label
            :for="`${idPrefix}-description`"
            class="mb-2 block font-semibold"
        >
            Descripción corta
        </label>

        <textarea
            :id="`${idPrefix}-description`"
            v-model="shortDescription"
            rows="4"
            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
            placeholder="¿De qué va el juego?"
        />
    </div>

    <div>
        <label :for="`${idPrefix}-additional`" class="mb-2 block font-semibold">
            Información adicional
        </label>

        <textarea
            :id="`${idPrefix}-additional`"
            v-model="additionalInformation"
            rows="3"
            class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
            placeholder="Expansiones, variantes, notas..."
        />
    </div>
</template>
