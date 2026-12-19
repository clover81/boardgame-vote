<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CatalogCoverViewer from '@/components/catalog/CatalogCoverViewer.vue';
import CatalogDetailHeader from '@/components/catalog/CatalogDetailHeader.vue';
import CatalogExpansionList from '@/components/catalog/CatalogExpansionList.vue';
import CatalogGameDescription from '@/components/catalog/CatalogGameDescription.vue';
import CatalogGameFacts from '@/components/catalog/CatalogGameFacts.vue';
import CatalogShareLinks from '@/components/catalog/CatalogShareLinks.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { Toaster } from '@/components/ui/sonner';
import WishlistDetailButton from '@/components/wishlist/WishlistDetailButton.vue';
import { useGameWishlist } from '@/composables/useGameWishlist';
import type { WishlistContext } from '@/lib/game-wishlist';
import { catalogReturnUrl } from '@/lib/catalog-game';
import type { CatalogGameDetail } from '@/types/catalog-game';

const props = defineProps<{
    catalogToken: string;
    catalogBasePath?: string;
    game: CatalogGameDetail;
    wishlist?: WishlistContext;
}>();

// El mismo estado que el catálogo: lo que cambie aquí se ve al volver.
const savedGames = useGameWishlist(
    () => props.wishlist,
    () => [props.game.id],
);

const page = usePage();
const catalogUrl = computed(() =>
    catalogReturnUrl(props.catalogBasePath, props.catalogToken, page.url),
);

// Respuesta inmediata al volver: el botón cambia nada más pulsarlo,
// aunque la red tarde un poco en traer el catálogo.
const returningToCatalog = ref(false);
const returnHandlers = {
    onStart: () => (returningToCatalog.value = true),
    onFinish: () => (returningToCatalog.value = false),
};
</script>

<template>
    <Head :title="game.name" />

    <div
        class="catalog-premium catalog-detail-premium catalog-public-light min-h-screen bg-[#f7f7f5] text-zinc-950"
    >
        <!-- CABECERA -->
        <CatalogDetailHeader
            :href="catalogUrl"
            :return-handlers="returnHandlers"
            :returning="returningToCatalog"
        />

        <main class="mx-auto max-w-7xl px-4 py-4 sm:px-8 sm:py-10">
            <!-- PRESENTACIÓN -->
            <section
                class="grid gap-4 sm:gap-9 lg:grid-cols-[minmax(0,380px)_1fr]"
            >
                <CatalogCoverViewer :game="game" />

                <!-- INFORMACIÓN -->
                <div class="flex min-w-0 flex-col justify-center">
                    <h1
                        class="text-2xl leading-tight font-black tracking-tight wrap-anywhere sm:text-3xl"
                    >
                        {{ game.name }}
                    </h1>

                    <div class="mt-3 flex flex-wrap gap-2 sm:mt-5">
                        <span
                            v-for="collection in game.collections"
                            :key="collection.id"
                            class="max-w-full min-w-0 rounded-xl bg-brand/10 px-3 py-1.5 text-xs font-bold wrap-anywhere text-brand-ink"
                        >
                            {{ collection.name }}
                        </span>
                    </div>

                    <WishlistDetailButton
                        v-if="props.wishlist"
                        class="mt-4 self-start"
                        :saved="savedGames.isSaved(game.id)"
                        @toggle="savedGames.toggle(game)"
                    />

                    <CatalogGameFacts :game="game" />

                    <CatalogShareLinks
                        :game="game"
                        :can-share="!catalogBasePath"
                    />
                </div>
            </section>

            <CatalogGameDescription :game="game" />

            <CatalogExpansionList :expansions="game.expansions" />

            <!-- REGRESAR -->
            <div class="mt-12 text-center">
                <Link
                    :href="catalogUrl"
                    v-bind="returnHandlers"
                    :aria-busy="returningToCatalog"
                    class="catalog-premium-action inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-hero-deep px-7 py-3 font-bold text-white transition hover:bg-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand active:scale-[0.97] motion-reduce:transition-none"
                    :class="{ 'bg-brand': returningToCatalog }"
                >
                    <span
                        v-if="returningToCatalog"
                        class="size-4 animate-spin rounded-full border-2 border-white/40 border-t-white motion-reduce:animate-none"
                        aria-hidden="true"
                    />
                    <template v-if="returningToCatalog"
                        >Cargando catálogo…</template
                    >
                    <template v-else>← Seguir explorando juegos</template>
                </Link>
            </div>
        </main>

        <footer
            class="relative mt-12 border-t border-zinc-200 bg-[#f7f7f5] py-8 text-center text-sm text-zinc-500"
        >
            <span class="block sm:inline"
                >Juegos de mesa · Biblioteca compartida</span
            >

            <!-- CRÉDITOS DE ICONOS - CLOVER -->
            <a
                href="/creditos-iconos.html"
                class="-my-3 ml-2 inline-block py-3 font-semibold text-brand-ink underline-offset-4 hover:underline focus-visible:underline"
                >Créditos de iconos</a
            >
        </footer>

        <Toaster position="bottom-center" :visible-toasts="2" />

        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </div>
</template>
