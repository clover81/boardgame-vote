<script setup lang="ts">
import { Link as ChainIcon } from '@lucide/vue';
import { ref } from 'vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import { expansionCountLabel } from '@/lib/catalog-game';
import { externalUrl } from '@/lib/external-links';
import type { CatalogExpansion } from '@/types/catalog-game';

defineProps<{
    expansions: CatalogExpansion[];
}>();

const brokenExpansionIds = ref<number[]>([]);

const markExpansionAsBroken = (expansionId: number) => {
    if (!brokenExpansionIds.value.includes(expansionId)) {
        brokenExpansionIds.value.push(expansionId);
    }
};
</script>

<template>
    <!-- EXPANSIONES -->
    <section v-if="expansions.length > 0" class="mt-7 sm:mt-12">
        <div
            class="mb-4 flex flex-wrap items-center justify-between gap-3 sm:mb-6"
        >
            <h2 class="text-xl font-black sm:text-2xl">Expansiones</h2>
            <span
                class="rounded-full bg-white px-4 py-2 text-sm font-bold text-zinc-600"
            >
                {{ expansionCountLabel(expansions.length) }}
            </span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article
                v-for="expansion in expansions"
                :key="expansion.id"
                class="catalog-premium-card group flex h-full flex-row overflow-hidden rounded-3xl border border-zinc-200 bg-white shadow-sm transition-all duration-300 focus-within:border-brand hover:border-brand hover:shadow-xl motion-safe:hover:-translate-y-1 motion-reduce:transform-none motion-reduce:transition-none sm:flex-col"
            >
                <!-- PORTADA -->
                <div
                    class="catalog-premium-cover relative flex w-28 shrink-0 items-center justify-center overflow-hidden p-2 sm:aspect-square sm:h-auto sm:w-auto sm:p-6"
                >
                    <img
                        v-if="
                            expansion.image_url &&
                            !brokenExpansionIds.includes(expansion.id)
                        "
                        :src="expansion.image_url"
                        @error="markExpansionAsBroken(expansion.id)"
                        :alt="`Portada de ${expansion.name}`"
                        loading="lazy"
                        decoding="async"
                        class="max-h-44 w-full object-contain drop-shadow-xl transition-transform duration-500 motion-safe:group-hover:scale-105 motion-reduce:transform-none motion-reduce:transition-none sm:h-full sm:max-h-none"
                    />

                    <div
                        v-else
                        class="flex min-h-24 flex-col items-center justify-center gap-1 text-center text-zinc-500"
                    >
                        <span class="text-5xl"
                            ><PlayingCardsFanIcon
                                class="mr-1 inline-block size-12 shrink-0 align-[-0.14em] text-brand-ink"
                                aria-hidden="true"
                        /></span>
                        <span class="text-xs">Sin portada</span>
                    </div>
                </div>

                <!-- INFORMACIÓN -->
                <div class="flex min-w-0 flex-1 flex-col p-3 sm:p-5">
                    <h3
                        class="text-base leading-snug font-black break-words sm:text-lg"
                    >
                        {{ expansion.name }}
                    </h3>

                    <!-- ENLACES -->
                    <div
                        v-if="
                            externalUrl(expansion.bgg_url) ||
                            externalUrl(expansion.youtube_url)
                        "
                        class="mt-auto flex flex-wrap gap-2 pt-3 sm:pt-6"
                    >
                        <a
                            v-if="externalUrl(expansion.bgg_url)"
                            :href="externalUrl(expansion.bgg_url)"
                            :aria-label="`Ver en BGG: ${expansion.name}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-11 min-w-0 flex-1 basis-28 items-center justify-center rounded-xl bg-brand px-2 py-2.5 text-center text-xs font-bold text-white transition-all duration-200 hover:bg-brand-hover hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-safe:hover:-translate-y-0.5 motion-reduce:transform-none sm:min-w-[125px] sm:px-3 sm:text-sm"
                        >
                            Ver en BGG
                            <ChainIcon
                                class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                aria-hidden="true"
                            />
                        </a>

                        <a
                            v-if="externalUrl(expansion.youtube_url)"
                            :href="externalUrl(expansion.youtube_url)"
                            :aria-label="`Ver tutorial: ${expansion.name}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-11 min-w-0 flex-1 basis-28 items-center justify-center gap-1 rounded-xl border-2 border-brand bg-white px-2 py-2 text-center text-xs font-bold text-brand-ink transition-all duration-200 hover:bg-brand/5 hover:shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-safe:hover:-translate-y-0.5 motion-reduce:transform-none sm:min-w-[125px] sm:gap-1.5 sm:px-3 sm:text-sm"
                        >
                            <YoutubeLogoIcon
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Ver tutorial
                            <ChainIcon
                                class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                aria-hidden="true"
                            />
                        </a>
                    </div>
                </div>
            </article>
        </div>
    </section>
</template>
