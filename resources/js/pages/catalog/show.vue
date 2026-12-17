<script setup lang="ts">
import { enterCover, leaveCover } from '@/lib/catalog-cover-motion';
import GameModeIcons from '@/components/GameModeIcons.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import { Link as ChainIcon, BrainCog } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useResizeObserver } from '@vueuse/core';
import { Head, Link, usePage } from '@inertiajs/vue3';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import { formatCatalogPlaytime } from '@/lib/catalog-playtime';

interface Collection {
    id: number;
    name: string;
}

interface Expansion {
    id: number;
    name: string;
    image_url: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
}

interface Game {
    id: number;
    name: string;
    image_url: string | null;
    min_players: number | null;
    max_players: number | null;
    min_playtime: number | null;
    max_playtime: number | null;
    complexity: string | number | null;
    game_mode: string | null;
    game_modes: string[];
    short_description: string | null;
    full_description: string | null;
    additional_information: string | null;
    bgg_url: string | null;
    youtube_url: string | null;
    ideal_player_counts: number[];
    collections: Collection[];
    expansions: Expansion[];
}

const props = defineProps<{
    catalogToken: string;
    catalogBasePath?: string;
    game: Game;
}>();

const imageDialog = ref<HTMLDialogElement | null>(null);
const coverHasError = ref(false);
const coverButton = ref<HTMLButtonElement | null>(null);
const coverFallback = ref<HTMLElement | null>(null);

onMounted(() => {
    const frame = requestAnimationFrame(() => enterCover(true, props.game.id));
    onBeforeUnmount(() => {
        cancelAnimationFrame(frame);
        leaveCover(
            coverButton.value?.querySelector('img') ?? null,
            props.game.id,
            true,
        );
    });
});

const handleCoverError = async () => {
    const hadFocus = document.activeElement === coverButton.value;
    coverHasError.value = true;
    if (!hadFocus) return;

    await nextTick();
    coverFallback.value?.focus({ preventScroll: true });
};
const hasOpenedImage = ref(false);
const enlargedCoverHasError = ref(false);

const brokenExpansionIds = ref<number[]>([]);

const markExpansionAsBroken = (expansionId: number) => {
    if (!brokenExpansionIds.value.includes(expansionId)) {
        brokenExpansionIds.value.push(expansionId);
    }
};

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

const openImage = () => {
    const dialog = imageDialog.value;
    if (!dialog || dialog.open) return;

    dialog.showModal();
    hasOpenedImage.value = true;
    enlargedCoverHasError.value = false;
};

const closeImage = () => {
    imageDialog.value?.close();
};

const closeImageFromBackdrop = (event: MouseEvent) => {
    const dialog = imageDialog.value;
    if (!dialog || event.detail === 0) return;

    const { left, top, right, bottom } = dialog.getBoundingClientRect();
    const outside =
        event.clientX < left ||
        event.clientX >= right ||
        event.clientY < top ||
        event.clientY >= bottom;

    if (outside) closeImage();
};

const page = usePage();
const catalogUrl = computed(() => {
    const path = props.catalogBasePath ?? `/catalog/${props.catalogToken}`;
    const query = new URLSearchParams(page.url.split('?')[1]);
    return query.get('view') === 'filtered' ? `${path}?${query}` : path;
});

// Respuesta inmediata al volver: el botón cambia nada más pulsarlo,
// aunque la red tarde un poco en traer el catálogo.
const returningToCatalog = ref(false);
const returnHandlers = {
    onStart: () => (returningToCatalog.value = true),
    onFinish: () => (returningToCatalog.value = false),
};

const sharePending = ref(false);
const shareMessage = ref('');
const manualShareUrl = ref('');
const manualShareInput = ref<HTMLInputElement | null>(null);

const shareGame = async () => {
    if (sharePending.value) return;

    sharePending.value = true;
    try {
        shareMessage.value = '';
        manualShareUrl.value = '';

        const url = window.location.origin + window.location.pathname;

        // Compartir con las aplicaciones del dispositivo.
        if (navigator.share) {
            try {
                await navigator.share({
                    title: props.game.name,
                    url,
                });
                return;
            } catch (error) {
                // Si el usuario cancela, no hacemos nada.
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }
            }
        }

        // Alternativa: copiar el enlace.
        try {
            await navigator.clipboard.writeText(url);
            shareMessage.value = '¡Enlace copiado!';
        } catch {
            manualShareUrl.value = url;
            shareMessage.value = 'Puedes copiar el enlace manualmente.';
            await nextTick();
            manualShareInput.value?.focus();
            manualShareInput.value?.select();
        }
    } finally {
        sharePending.value = false;
    }
};

const gameMode = (): string => {
    const labels: Record<string, string> = {
        competitive: 'Competitivo',
        cooperative: 'Cooperativo',
        semi_cooperative: 'Semicooperativo',
        solo: 'Solitario',
        unclassified: 'Sin clasificar',
    };

    const modes = props.game.game_modes.length
        ? props.game.game_modes
        : props.game.game_mode
          ? [props.game.game_mode]
          : [];

    if (!modes.length) {
        return props.game.max_players === 1 ? 'Solitario' : 'Sin clasificar';
    }

    return modes.map((mode) => labels[mode] ?? mode).join(' · ');
};

// Admitimos únicamente enlaces web externos.
const externalUrl = (url: string | null): string | undefined => {
    if (!url) return undefined;

    try {
        const parsed = new URL(url);
        return ['http:', 'https:'].includes(parsed.protocol)
            ? parsed.href
            : undefined;
    } catch {
        return undefined;
    }
};

// Tutorial guardado o búsqueda en YouTube en español.
const tutorialUrl = (game: Game): string =>
    externalUrl(game.youtube_url) ??
    `https://www.youtube.com/results?search_query=${encodeURIComponent(
        `tutorial juego de mesa ${game.name} español`,
    )}`;
</script>

<template>
    <Head :title="game.name" />

    <div
        class="catalog-premium catalog-detail-premium catalog-public-light min-h-screen bg-[#f7f7f5] text-zinc-950"
    >
        <!-- CABECERA -->
        <header class="catalog-premium-header bg-hero-deep text-white">
            <div
                class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3 sm:px-8 sm:py-4"
            >
                <Link
                    data-back-link
                    :href="catalogUrl"
                    v-bind="returnHandlers"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg text-sm font-semibold text-zinc-300 transition hover:text-highlight-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-highlight active:opacity-70"
                >
                    ← Volver al catálogo
                </Link>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    <span
                        class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-11 sm:rounded-2xl"
                        aria-hidden="true"
                    >
                        <PlayingCardsFanIcon
                            class="!m-0 !size-5 shrink-0 sm:!size-6"
                        />
                    </span>
                    <div class="min-w-0">
                        <p
                            class="text-xs leading-tight font-black tracking-tight sm:text-lg"
                        >
                            Juegos de mesa
                        </p>
                        <p
                            class="mt-0.5 text-[11px] font-medium text-zinc-300 sm:mt-1 sm:text-xs"
                        >
                            Clover
                        </p>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-4 sm:px-8 sm:py-10">
            <!-- PRESENTACIÓN -->
            <section
                class="grid gap-4 sm:gap-9 lg:grid-cols-[minmax(0,380px)_1fr]"
            >
                <!-- PORTADA AMPLIABLE -->
                <div
                    class="catalog-premium-panel catalog-premium-cover flex min-h-0 items-center justify-center overflow-hidden rounded-3xl p-3 sm:min-h-80 sm:p-7"
                >
                    <button
                        v-if="game.image_url && !coverHasError"
                        ref="coverButton"
                        type="button"
                        :aria-label="`Ampliar portada de ${game.name}`"
                        class="group flex w-full cursor-zoom-in items-center justify-center rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand"
                        @click="openImage"
                    >
                        <img
                            :src="game.image_url"
                            :alt="`Portada de ${game.name}`"
                            data-detail-cover
                            @error="handleCoverError"
                            class="max-h-[220px] w-full object-contain transition-transform duration-300 motion-safe:group-hover:scale-105 motion-reduce:transition-none sm:max-h-[440px]"
                        />
                    </button>

                    <span
                        v-else
                        ref="coverFallback"
                        tabindex="-1"
                        class="text-zinc-600"
                    >
                        Sin portada disponible
                    </span>
                </div>

                <!-- VISTA AMPLIADA -->
                <dialog
                    ref="imageDialog"
                    :aria-label="`Portada ampliada de ${game.name}`"
                    class="fixed inset-0 m-auto max-h-[95dvh] w-[94vw] max-w-[900px] overflow-y-auto rounded-3xl border-0 bg-white p-5 shadow-2xl backdrop:bg-black/85"
                    @click.self="closeImageFromBackdrop"
                >
                    <div class="flex max-h-[calc(95dvh-2.5rem)] flex-col gap-4">
                        <div
                            class="flex shrink-0 items-center justify-between gap-4"
                        >
                            <h2
                                class="min-w-0 text-lg font-black break-words text-zinc-900"
                            >
                                {{ game.name }}
                            </h2>

                            <button
                                type="button"
                                class="min-h-11 shrink-0 rounded-xl bg-zinc-100 px-4 py-2 text-sm font-bold whitespace-nowrap text-zinc-800 hover:bg-zinc-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                @click="closeImage"
                            >
                                ✕ Cerrar
                            </button>
                        </div>

                        <img
                            v-if="
                                hasOpenedImage &&
                                game.image_url &&
                                !enlargedCoverHasError
                            "
                            :src="game.image_url"
                            :alt="`Portada ampliada de ${game.name}`"
                            @error="enlargedCoverHasError = true"
                            class="min-h-0 w-full object-contain"
                        />
                        <p
                            v-else-if="hasOpenedImage"
                            role="status"
                            class="py-8 text-center text-sm text-zinc-600"
                        >
                            No se ha podido cargar la portada ampliada.
                        </p>
                    </div>
                </dialog>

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

                    <!-- DATOS PRINCIPALES -->
                    <div
                        class="catalog-stats mt-4 grid grid-cols-2 gap-2 min-[360px]:grid-cols-3 sm:mt-8 sm:gap-3"
                    >
                        <div
                            class="catalog-premium-panel min-w-0 rounded-2xl p-2.5 sm:p-4"
                        >
                            <p class="text-[11px] text-zinc-500 sm:text-xs">
                                Jugadores
                            </p>
                            <p
                                class="mt-1 text-base font-black sm:mt-2 sm:text-xl"
                            >
                                {{
                                    game.min_players === null ||
                                    game.max_players === null
                                        ? 'Sin datos'
                                        : game.min_players === game.max_players
                                          ? game.min_players
                                          : `${game.min_players}–${game.max_players}`
                                }}
                            </p>
                        </div>

                        <div
                            class="catalog-premium-panel min-w-0 rounded-2xl p-2.5 sm:p-4"
                        >
                            <p class="text-[11px] text-zinc-500 sm:text-xs">
                                Duración
                            </p>
                            <p
                                class="mt-1 text-sm leading-snug font-black break-words sm:mt-2 sm:text-lg"
                            >
                                {{ formatCatalogPlaytime(game) }}
                            </p>
                        </div>

                        <div
                            class="catalog-premium-panel min-w-0 rounded-2xl p-2.5 sm:p-4"
                        >
                            <p class="text-[11px] text-zinc-500 sm:text-xs">
                                Dificultad
                            </p>
                            <p
                                class="mt-1 inline-flex items-center gap-1 text-sm font-black sm:mt-2 sm:gap-2 sm:text-xl"
                            >
                                <BrainCog
                                    class="size-4 shrink-0 text-pink-600 sm:size-5"
                                    :stroke-width="2"
                                    aria-hidden="true"
                                />{{
                                    game.complexity !== null
                                        ? Number(
                                              game.complexity,
                                          ).toLocaleString('es-ES', {
                                              minimumFractionDigits: 2,
                                              maximumFractionDigits: 2,
                                          }) + ' / 5'
                                        : 'Sin datos'
                                }}
                            </p>
                        </div>
                    </div>

                    <!-- JUGADORES IDEALES -->
                    <div
                        v-if="game.ideal_player_counts.length"
                        class="mt-3 flex flex-wrap items-center gap-2 rounded-2xl border border-lime-200 bg-lime-50 p-3 sm:mt-5 sm:gap-3 sm:p-4"
                    >
                        <p class="text-sm font-bold text-zinc-700">
                            Mejor número de jugadores
                        </p>

                        <div class="flex flex-wrap gap-2">
                            <span
                                v-for="count in game.ideal_player_counts"
                                :key="count"
                                class="rounded-lg bg-highlight px-3 py-1.5 text-sm font-black sm:rounded-xl sm:px-4 sm:py-2 sm:text-base"
                            >
                                {{ count }}
                            </span>
                        </div>
                    </div>

                    <p class="mt-3 text-sm font-medium text-zinc-500 sm:mt-5">
                        Modalidad:
                        <GameModeIcons
                            :modes="
                                game.game_modes.length
                                    ? game.game_modes
                                    : [game.game_mode]
                            "
                            tone="deep"
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                        />
                        {{ gameMode() }}
                    </p>

                    <!-- ENLACES EXTERNOS -->
                    <div class="mt-4 flex flex-wrap gap-2 sm:mt-7 sm:gap-3">
                        <button
                            v-if="!catalogBasePath"
                            type="button"
                            class="catalog-premium-action inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-hero-deep px-5 py-3 text-sm font-bold text-white transition hover:bg-brand focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand aria-disabled:cursor-wait aria-disabled:opacity-60 sm:w-auto"
                            :aria-disabled="sharePending"
                            @click="shareGame"
                        >
                            <span aria-hidden="true"
                                ><ChainIcon
                                    class="inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                    aria-hidden="true"
                            /></span>
                            Compartir juego
                        </button>

                        <span
                            role="status"
                            :class="
                                shareMessage
                                    ? 'self-center text-sm font-semibold text-brand-ink'
                                    : 'sr-only'
                            "
                        >
                            {{ shareMessage }}
                        </span>

                        <a
                            v-if="externalUrl(game.bgg_url)"
                            :href="externalUrl(game.bgg_url)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-11 min-w-0 flex-1 items-center justify-center rounded-xl border border-brand/20 bg-brand/5 px-3 py-2.5 text-center text-sm font-bold text-brand-ink transition hover:bg-brand/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:flex-none sm:px-5"
                        >
                            Ver en BGG
                            <ChainIcon
                                class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                aria-hidden="true"
                            />
                        </a>

                        <a
                            :href="tutorialUrl(game)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-11 min-w-0 flex-1 items-center justify-center gap-1.5 rounded-xl border border-brand/20 bg-white px-3 py-2.5 text-center text-sm font-bold text-brand-ink transition-all duration-200 hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transform-none sm:flex-none sm:px-5"
                        >
                            <YoutubeLogoIcon
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            {{
                                externalUrl(game.youtube_url)
                                    ? 'Ver tutorial'
                                    : 'Buscar tutorial'
                            }}
                            <ChainIcon
                                class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                                aria-hidden="true"
                            />
                        </a>
                    </div>

                    <label
                        v-if="manualShareUrl"
                        class="mt-3 block text-sm font-semibold text-zinc-700"
                    >
                        Enlace del juego
                        <input
                            ref="manualShareInput"
                            :value="manualShareUrl"
                            readonly
                            class="mt-1 block w-full min-w-0 rounded-xl border border-zinc-300 bg-white px-3 py-2 text-sm"
                        />
                    </label>
                </div>
            </section>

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

            <!-- EXPANSIONES -->
            <section v-if="game.expansions.length > 0" class="mt-7 sm:mt-12">
                <div
                    class="mb-4 flex flex-wrap items-center justify-between gap-3 sm:mb-6"
                >
                    <h2 class="text-xl font-black sm:text-2xl">Expansiones</h2>
                    <span
                        class="rounded-full bg-white px-4 py-2 text-sm font-bold text-zinc-600"
                    >
                        {{ game.expansions.length }}
                        {{
                            game.expansions.length === 1
                                ? 'expansión'
                                : 'expansiones'
                        }}
                    </span>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="expansion in game.expansions"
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

        <ScrollToTopProgress :remember-position="false" compact-on-mobile />
    </div>
</template>

<style scoped>
/* En móviles muy estrechos mantenemos dos columnas para que los datos no se aprieten. */
@media (max-width: 359px) {
    .catalog-stats > :last-child:nth-child(odd) {
        grid-column: 1 / -1;
    }
}
</style>
