<script setup lang="ts">
import { LibraryBig } from '@lucide/vue';
import type { GameDetails } from '@/types/games';

defineProps<{
    game: Pick<
        GameDetails,
        'full_description' | 'short_description' | 'additional_information'
    >;
}>();
</script>

<template>
    <!-- DESCRIPCIÓN DEL JUEGO -->

    <section
        v-if="game.full_description || game.short_description"
        class="premium-panel mt-6 rounded-3xl p-4 sm:mt-10 sm:p-8"
    >
        <div class="mb-3 flex items-center gap-3 sm:mb-5">
            <span class="text-2xl"
                ><LibraryBig
                    class="inline-block size-6 shrink-0 align-[-0.15em] text-violet-600 dark:text-violet-300"
                    :stroke-width="2"
                    aria-hidden="true"
            /></span>

            <h2 class="text-xl font-black text-zinc-900 dark:text-zinc-100">
                Sobre el juego
            </h2>
        </div>

        <p
            class="max-w-4xl text-base leading-7 whitespace-pre-line text-zinc-600 sm:leading-8 dark:text-zinc-300"
        >
            {{ game.full_description || game.short_description }}
        </p>
    </section>

    <!-- INFORMACIÓN ADICIONAL -->

    <section v-if="game.additional_information" class="mt-10">
        <h2 class="text-xl font-bold">Información adicional</h2>

        <div class="premium-panel mt-4 rounded-2xl p-4 sm:p-6">
            <p
                class="leading-7 whitespace-pre-line text-zinc-600 dark:text-zinc-300"
            >
                {{ game.additional_information }}
            </p>
        </div>
    </section>
</template>
