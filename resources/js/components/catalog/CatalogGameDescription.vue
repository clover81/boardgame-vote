<script setup lang="ts">
import { useResizeObserver } from '@vueuse/core';
import { nextTick, ref } from 'vue';
import type { CatalogGameDetail } from '@/types/catalog-game';

defineProps<{
    game: Pick<
        CatalogGameDetail,
        'full_description' | 'short_description' | 'additional_information'
    >;
}>();

const showFullDescription = ref(false);
const descriptionParagraph = ref<HTMLParagraphElement | null>(null);
const descriptionIsClipped = ref(false);

useResizeObserver(descriptionParagraph, () => {
    const paragraph = descriptionParagraph.value;
    if (paragraph && !showFullDescription.value) {
        descriptionIsClipped.value =
            paragraph.scrollHeight > paragraph.clientHeight;
    }
});

const toggleDescription = async (event: MouseEvent) => {
    showFullDescription.value = !showFullDescription.value;
    const keyboard = event.detail === 0;

    if (!keyboard && showFullDescription.value) return;

    await nextTick();
    const paragraph = descriptionParagraph.value;
    if (!paragraph) return;

    if (keyboard) paragraph.focus({ preventScroll: true });

    const { top, bottom } = paragraph.getBoundingClientRect();
    if (keyboard || bottom <= 0 || top >= window.innerHeight) {
        paragraph.scrollIntoView({ block: 'start', behavior: 'instant' });
    }
};
</script>

<template>
    <!-- DESCRIPCIÓN -->
    <section
        v-if="
            game.full_description ||
            game.short_description ||
            game.additional_information
        "
        class="catalog-premium-panel mt-6 rounded-3xl p-4 sm:mt-10 sm:p-8"
    >
        <h2 class="text-xl font-black sm:text-2xl">Sobre el juego</h2>

        <div
            v-if="game.full_description || game.short_description"
            class="mt-3 max-w-3xl sm:mt-5"
        >
            <p
                id="catalog-game-description"
                ref="descriptionParagraph"
                tabindex="-1"
                class="scroll-mt-4 text-base leading-7 wrap-anywhere whitespace-pre-line text-zinc-700 sm:leading-8"
                :class="{ 'line-clamp-6': !showFullDescription }"
            >
                {{ game.full_description || game.short_description }}
            </p>

            <button
                v-if="descriptionIsClipped || showFullDescription"
                type="button"
                class="mt-4 inline-flex min-h-11 items-center rounded-xl bg-brand/5 px-4 py-2 text-sm font-bold text-brand-ink transition hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :aria-expanded="showFullDescription"
                aria-controls="catalog-game-description"
                @click="toggleDescription"
            >
                {{
                    showFullDescription
                        ? 'Mostrar menos ↑'
                        : 'Leer descripción completa ↓'
                }}
            </button>
        </div>

        <div
            v-if="game.additional_information"
            class="mt-7 border-t border-zinc-100 pt-6"
        >
            <h3 class="font-bold">Información adicional</h3>

            <p
                class="mt-3 leading-7 wrap-anywhere whitespace-pre-line text-zinc-600"
            >
                {{ game.additional_information }}
            </p>
        </div>
    </section>
</template>
