<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BrainCog,
    Check,
    Link as ChainIcon,
    HourglassCog,
    UsersRound,
} from '@lucide/vue';
import GameModeIcons from '@/components/GameModeIcons.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import WishlistHeartButton from '@/components/wishlist/WishlistHeartButton.vue';
import { resetTilt, tiltCover } from '@/lib/catalog-cover-motion';
import {
    catalogExternalUrl,
    catalogGameModeLabels,
    catalogGameModes,
    catalogTutorialUrl,
} from '@/lib/catalog-filters';
import { formatCatalogPlaytime } from '@/lib/catalog-playtime';
import { vImageFade } from '@/lib/reveal-on-scroll';
import type { PublicCatalogGame } from '@/types/catalog';

defineProps<{
    game: PublicCatalogGame;
    index: number;
    opening: boolean;
    coverBroken: boolean;
    detailsUrl?: string;
    beforeOpen?: () => boolean;
    proposal?: {
        selected: boolean;
        disabled: boolean;
        open: boolean;
        text: string | null;
        detailId: string;
    };
    saved?: boolean;
    savePending?: boolean;
}>();

const emit = defineEmits<{
    linkClick: [event: MouseEvent];
    coverError: [];
    toggleSaved: [];
    toggleProposal: [];
    toggleDetail: [];
}>();

const complexityFormatter = new Intl.NumberFormat('es-ES', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});
</script>

<template>
    <article
        @pointermove="tiltCover"
        @pointerleave="resetTilt"
        class="catalog-premium-card group relative flex h-full flex-col overflow-hidden rounded-3xl border border-zinc-200 bg-white shadow-sm transition duration-300 hover:border-brand hover:shadow-xl motion-reduce:transition-none"
        :class="{
            'border-brand': opening,
            'catalog-proposal-selected': proposal?.selected,
            'catalog-proposal-card': !!proposal,
        }"
        :aria-busy="opening"
    >
        <!-- Enlace que permite abrir la ficha pulsando
         sobre cualquier zona libre de la tarjeta -->
        <button
            v-if="proposal"
            type="button"
            :aria-label="`${proposal.open ? 'Ocultar' : 'Ver'} ficha de ${game.name}`"
            :aria-expanded="proposal.open"
            :aria-controls="proposal.open ? proposal.detailId : undefined"
            class="absolute inset-0 z-10 rounded-3xl focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-brand"
            @click="emit('toggleDetail')"
        />
        <Link
            v-else-if="detailsUrl"
            :id="`catalog-card-link-${game.id}`"
            :href="detailsUrl"
            :aria-label="`Ver ficha de ${game.name}`"
            :on-before="beforeOpen"
            @click="emit('linkClick', $event)"
            class="absolute inset-0 z-10 rounded-3xl focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-brand"
        />

        <!-- Sobre la esquina de la portada y por encima del enlace de la
         tarjeta. Va fuera de la portada porque, mientras carga, su animación
         crea un contexto de apilamiento que dejaría el corazón bajo el enlace. -->
        <WishlistHeartButton
            v-if="saved !== undefined"
            class="absolute top-1 right-1 z-20 sm:top-2 sm:right-2"
            :saved="saved"
            :pending="savePending"
            :game-name="game.name"
            @toggle="emit('toggleSaved')"
        />

        <!-- PORTADA DEL JUEGO -->
        <div
            class="catalog-premium-cover relative flex aspect-[4/3] items-center justify-center overflow-hidden p-4 min-[480px]:aspect-square sm:p-6"
        >
            <span
                v-if="opening"
                class="cover-waiting absolute inset-0 z-[5] grid place-items-center bg-white/45 backdrop-blur-[2px] dark:bg-black/30"
                aria-hidden="true"
            >
                <span
                    class="size-9 animate-spin rounded-full border-[3px] border-brand/25 border-t-brand motion-reduce:animate-none"
                />
            </span>
            <img
                v-if="game.image_url && !coverBroken"
                :src="game.image_url"
                @error="emit('coverError')"
                :alt="`Portada de ${game.name}`"
                :loading="index < 2 ? 'eager' : 'lazy'"
                :fetchpriority="index === 0 ? 'high' : 'auto'"
                decoding="async"
                :referrerpolicy="proposal ? 'no-referrer' : undefined"
                v-image-fade
                :id="`catalog-cover-${game.id}`"
                class="catalog-box h-full w-full object-contain drop-shadow-xl"
            />

            <div v-else class="flex flex-col items-center gap-2 text-zinc-600">
                <span class="text-5xl"
                    ><PlayingCardsFanIcon
                        class="mr-1 inline-block size-12 shrink-0 align-[-0.14em] text-brand-ink"
                        aria-hidden="true"
                /></span>
                <span class="text-sm font-medium">
                    Sin portada disponible
                </span>
            </div>
        </div>

        <div class="flex min-w-0 flex-1 flex-col p-4 sm:p-5">
            <div class="sm:min-h-14">
                <h3
                    class="line-clamp-2 text-base leading-snug font-black tracking-tight break-words min-[480px]:line-clamp-3 min-[480px]:text-lg sm:line-clamp-2 sm:text-xl"
                    :title="game.name"
                >
                    {{ game.name }}
                </h3>
            </div>

            <p
                v-if="proposal?.text"
                :id="`catalog-proposal-count-${game.id}`"
                class="mt-1 flex items-center gap-1.5 text-xs font-semibold text-brand-ink"
            >
                <UsersRound class="size-4 shrink-0" aria-hidden="true" />
                {{ proposal.text }}
            </p>

            <!-- Los jugadores ideales no ocultan la portada. -->
            <div v-if="game.ideal_player_counts.length" class="mt-2">
                <span
                    class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-brand/10 px-2.5 py-1 text-xs font-bold text-brand-ink min-[480px]:px-3 min-[480px]:py-1.5"
                >
                    <UsersRound class="size-3.5 shrink-0" aria-hidden="true" />
                    Ideal:
                    {{ game.ideal_player_counts.join(', ') }}
                    {{
                        game.ideal_player_counts.length === 1 &&
                        game.ideal_player_counts[0] === 1
                            ? 'jugador'
                            : 'jugadores'
                    }}
                </span>
            </div>

            <div
                class="mt-2 flex flex-wrap items-center gap-1.5 min-[480px]:mt-3 min-[480px]:gap-2"
            >
                <span
                    v-for="mode in catalogGameModes(game)"
                    :key="mode"
                    class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold sm:px-3 sm:py-1.5"
                    :class="{
                        'bg-blue-100 text-blue-800': mode === 'cooperative',
                        'bg-orange-100 text-orange-800': mode === 'competitive',
                        'bg-purple-100 text-purple-800':
                            mode === 'semi_cooperative',
                        'bg-zinc-100 text-zinc-600':
                            mode === 'solo' || mode === 'unclassified',
                    }"
                >
                    <GameModeIcons
                        :modes="[mode]"
                        tone="deep"
                        class="mr-1 inline-block size-4 shrink-0 align-[-0.14em]"
                    />
                    {{ catalogGameModeLabels[mode] ?? mode }}
                </span>

                <template v-if="game.collections.length">
                    <span
                        v-for="(collection, index) in game.collections"
                        :key="collection.id"
                        class="inline-block max-w-full min-w-0 rounded-xl bg-brand/10 px-2.5 py-1 text-xs font-bold wrap-anywhere text-brand-ink"
                        :class="index >= 2 ? 'hidden sm:inline-block' : ''"
                    >
                        {{ collection.name }}
                    </span>

                    <!-- Resumen de colecciones adicionales en móvil -->
                    <span
                        v-if="game.collections.length > 2"
                        class="rounded-full bg-zinc-100 px-2.5 py-1 text-xs font-bold text-zinc-600 sm:hidden"
                    >
                        +{{ game.collections.length - 2 }}
                        más
                    </span>
                </template>
            </div>

            <div
                class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-zinc-100 pt-2 text-sm font-semibold text-zinc-800 min-[480px]:mt-3 min-[480px]:gap-x-4 min-[480px]:gap-y-2 min-[480px]:pt-3 sm:pt-4"
            >
                <span
                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                >
                    <UsersRound
                        class="size-4 shrink-0 text-brand-ink-strong"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    <span class="sr-only">Jugadores:</span>
                    {{
                        game.min_players === null || game.max_players === null
                            ? 'Sin datos'
                            : game.min_players === game.max_players
                              ? game.min_players
                              : `${game.min_players}–${game.max_players}`
                    }}
                </span>
                <span
                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                >
                    <HourglassCog
                        class="size-4 shrink-0 text-[#1D4ED8]"
                        :stroke-width="2.2"
                        aria-hidden="true"
                    />
                    <span class="sr-only">Duración:</span>
                    {{ formatCatalogPlaytime(game) }}
                </span>
                <span
                    v-if="game.complexity !== null"
                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                    title="Dificultad sobre 5"
                >
                    <BrainCog
                        class="size-4 shrink-0 text-pink-600"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                    <span class="sr-only">Dificultad:</span>
                    {{ complexityFormatter.format(Number(game.complexity)) }}/5
                </span>
            </div>

            <p
                v-if="game.short_description"
                class="mt-3 line-clamp-2 text-sm leading-relaxed text-zinc-600 max-[479px]:hidden sm:mt-4 sm:line-clamp-3"
            >
                {{ game.short_description }}
            </p>

            <!-- El Link superpuesto ya abre la ficha al pulsar cualquier zona libre. -->
            <div class="mt-auto pt-1 min-[480px]:pt-4 sm:pt-5">
                <!-- Enlaces externos independientes de la ficha de nuestra aplicación. -->
                <div
                    class="pointer-events-none relative z-20 flex flex-wrap items-center justify-start gap-x-5 gap-y-1 min-[480px]:mb-2 min-[480px]:justify-center"
                >
                    <a
                        v-if="catalogExternalUrl(game.bgg_url)"
                        :href="catalogExternalUrl(game.bgg_url)"
                        target="_blank"
                        rel="noopener noreferrer"
                        :aria-label="`Consultar ${game.name} en BoardGameGeek (nueva pestaña)`"
                        class="pointer-events-auto inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand-ink underline-offset-4 transition-colors hover:text-brand-hover hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        BGG
                        <ChainIcon class="size-4 shrink-0" aria-hidden="true" />
                    </a>

                    <a
                        :href="catalogTutorialUrl(game)"
                        target="_blank"
                        rel="noopener noreferrer"
                        :aria-label="`${catalogExternalUrl(game.youtube_url) ? 'Ver tutorial' : 'Buscar tutorial'} de ${game.name} (nueva pestaña)`"
                        class="pointer-events-auto inline-flex min-h-11 items-center gap-1.5 text-sm font-semibold text-brand-ink underline-offset-4 transition-colors hover:text-brand-hover hover:underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    >
                        <YoutubeLogoIcon
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        {{
                            catalogExternalUrl(game.youtube_url)
                                ? 'Ver tutorial'
                                : 'Buscar tutorial'
                        }}
                        <ChainIcon
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                    </a>
                </div>

                <span
                    v-if="proposal"
                    aria-hidden="true"
                    class="pointer-events-none mb-1 flex min-h-9 items-center justify-center text-sm font-bold text-brand-ink"
                >
                    {{
                        proposal.open ? 'Ocultar ficha' : 'Ver ficha del juego'
                    }}
                </span>
                <label
                    v-if="proposal"
                    class="catalog-proposal-action relative z-20 flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border px-3 py-2.5 text-center text-sm font-bold"
                    :class="{ 'cursor-not-allowed': proposal.disabled }"
                >
                    <span
                        class="relative grid size-5 shrink-0 place-items-center"
                    >
                        <input
                            type="checkbox"
                            :aria-label="`Proponer para esta sesión: ${game.name}`"
                            :aria-describedby="
                                proposal.text
                                    ? `catalog-proposal-count-${game.id}`
                                    : undefined
                            "
                            :checked="proposal.selected"
                            :disabled="proposal.disabled"
                            class="catalog-proposal-check cursor-inherit size-5 appearance-none rounded-md border"
                            @change="emit('toggleProposal')"
                        />
                        <Check
                            v-if="proposal.selected"
                            class="catalog-proposal-tick pointer-events-none absolute size-3.5"
                            :stroke-width="3"
                            aria-hidden="true"
                        />
                    </span>
                    <span class="min-w-0 wrap-anywhere"
                        >Proponer para esta sesión</span
                    >
                </label>
                <div
                    v-else
                    aria-hidden="true"
                    class="catalog-premium-action pointer-events-none hidden min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-center text-sm font-extrabold text-white shadow-sm transition-all duration-200 group-focus-within:ring-2 group-focus-within:ring-brand group-focus-within:ring-offset-2 group-hover:bg-brand-hover group-hover:shadow-lg motion-reduce:transition-none min-[480px]:flex"
                >
                    Ver ficha del juego
                    <span aria-hidden="true">→</span>
                </div>
            </div>
        </div>
        <div
            v-if="proposal?.open"
            :id="proposal.detailId"
            class="relative z-20 border-t border-zinc-200 p-4 text-sm sm:p-5"
        >
            <slot />
        </div>
    </article>
</template>

<style scoped>
.catalog-proposal-card {
    --proposal-edge: var(--brand-ink);
    --proposal-tick: white;
}

:global(html.dark .catalog-proposal-card) {
    --proposal-edge: var(--highlight);
    --proposal-tick: var(--background);
}

/* Una señal persistente, sin competir con los colores de ranking del voto. */
.catalog-proposal-card.catalog-proposal-selected {
    outline: 2px solid var(--proposal-edge);
    outline-offset: -2px;
}

.catalog-proposal-action {
    color: var(--brand-ink);
    background: color-mix(in srgb, var(--brand) 6%, var(--card));
    border-color: var(--input);
}

.catalog-proposal-action:has(:focus-visible) {
    outline: 2px solid var(--proposal-edge);
    outline-offset: 2px;
}

.catalog-proposal-selected .catalog-proposal-action {
    color: var(--foreground);
    background: color-mix(in srgb, var(--proposal-edge) 10%, var(--card));
    border-color: var(--proposal-edge);
}

.catalog-proposal-check {
    border-color: var(--brand-ink);
    background-color: var(--card);
}

.catalog-proposal-check:checked {
    background-color: var(--proposal-edge);
    border-color: var(--proposal-edge);
}

.catalog-proposal-tick {
    color: var(--proposal-tick);
}

@media (prefers-reduced-motion: no-preference) {
    .cover-waiting {
        animation: show-wait 120ms ease-out 160ms backwards;
    }
    .catalog-box {
        transition:
            opacity 0.52s ease-out,
            transform 0.39s ease-out;
    }
    .catalog-premium-card:active .catalog-box {
        transform: scale(0.986);
    }
}
@media (hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference) {
    .catalog-premium-card:hover .catalog-box {
        transform: perspective(900px) rotateX(var(--cover-x, 0deg))
            rotateY(var(--cover-y, 0deg)) scale(1.026);
        transition:
            opacity 0.52s ease-out,
            transform 0.27s cubic-bezier(0.2, 0.65, 0.3, 1);
    }
}
@keyframes show-wait {
    from {
        opacity: 0;
    }
}
</style>
