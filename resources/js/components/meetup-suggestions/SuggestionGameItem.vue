<script setup lang="ts">
import { computed } from 'vue';
import { ExternalLink, UsersRound } from '@lucide/vue';
import WishlistHeartButton from '@/components/wishlist/WishlistHeartButton.vue';
import { externalUrl, tutorialUrl } from '@/lib/external-links';
import type { SuggestionGame, SuggestionGameDetailState } from './types';

const props = defineProps<{
    game: SuggestionGame;
    selected: boolean;
    open: boolean;
    detail: SuggestionGameDetailState | undefined;
    proposalText: string | null;
    disabled: boolean;
    // null cuando la lista «Me apetece» no está disponible.
    wishlist: { saved: boolean; pending: boolean } | null;
}>();

const emit = defineEmits<{
    toggleDetail: [];
    retryDetail: [];
    toggle: [];
    toggleWishlist: [];
}>();

const loadedDetail = computed(() =>
    props.detail && typeof props.detail === 'object' ? props.detail : null,
);
const youtubeUrl = computed(() =>
    externalUrl(loadedDetail.value?.youtube_url ?? null),
);
const bggUrl = computed(() => externalUrl(loadedDetail.value?.bgg_url ?? null));
const tutorialLink = computed(() =>
    tutorialUrl({
        name: props.game.name,
        youtube_url: loadedDetail.value?.youtube_url ?? null,
    }),
);
const countId = computed(() => `suggestion-count-${props.game.id}`);
const detailId = computed(() => `suggestion-game-${props.game.id}`);
</script>

<template>
    <li
        class="overflow-hidden rounded-xl border border-zinc-200"
        :class="{ 'bg-violet-50': selected }"
    >
        <div class="flex items-center gap-2 px-2.5 py-1.5">
            <button
                type="button"
                class="flex min-h-11 min-w-0 flex-1 items-center gap-2 text-left"
                :aria-label="`${open ? 'Ocultar' : 'Ver'} ficha de ${game.name}`"
                :aria-expanded="open"
                :aria-controls="open ? detailId : undefined"
                @click="emit('toggleDetail')"
            >
                <img
                    v-if="game.image_url"
                    :src="game.image_url"
                    alt=""
                    loading="lazy"
                    referrerpolicy="no-referrer"
                    class="size-10 shrink-0 rounded object-contain"
                />
                <span class="min-w-0 text-sm font-bold wrap-anywhere">
                    {{ game.name }}
                    <span
                        v-if="game.min_players"
                        class="mt-0.5 block text-xs font-normal text-zinc-600"
                    >
                        {{
                            game.min_players === game.max_players
                                ? game.min_players
                                : `${game.min_players}–${game.max_players}`
                        }}
                        jugadores
                    </span>
                    <span
                        v-if="proposalText"
                        :id="countId"
                        class="mt-1 flex items-center gap-1 text-xs font-semibold text-violet-800"
                    >
                        <UsersRound
                            class="size-3.5 shrink-0"
                            aria-hidden="true"
                        />
                        {{ proposalText }}
                    </span>
                    <span
                        class="mt-1 block text-xs font-semibold text-brand-ink"
                        >{{ open ? 'Ocultar ficha' : 'Ver ficha' }}</span
                    >
                </span>
            </button>
            <WishlistHeartButton
                v-if="wishlist"
                variant="plain"
                :saved="wishlist.saved"
                :pending="wishlist.pending"
                :game-name="game.name"
                @toggle="emit('toggleWishlist')"
            />
            <label
                class="flex size-11 shrink-0 cursor-pointer items-center justify-center"
            >
                <input
                    type="checkbox"
                    :aria-label="`Proponer ${game.name}`"
                    :aria-describedby="proposalText ? countId : undefined"
                    :checked="selected"
                    :disabled="disabled"
                    class="size-5 accent-brand"
                    @change="emit('toggle')"
                />
            </label>
        </div>
        <div
            v-if="open"
            :id="detailId"
            class="border-t border-zinc-200 px-3 py-2.5 text-sm"
        >
            <p v-if="detail === 'loading'" role="status">Cargando ficha…</p>
            <template v-else-if="detail === 'error'">
                <p role="alert">No se ha podido cargar la ficha.</p>
                <button
                    type="button"
                    class="min-h-11 font-bold text-brand-ink"
                    @click="emit('retryDetail')"
                >
                    Reintentar
                </button>
            </template>
            <template v-else-if="loadedDetail">
                <p class="wrap-anywhere whitespace-pre-line text-zinc-700">
                    {{
                        loadedDetail.description ||
                        'Todavía no hay una descripción.'
                    }}
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <a
                        :href="tutorialLink"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="vote-premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 font-bold text-brand-ink"
                    >
                        {{ youtubeUrl ? 'Ver tutorial' : 'Buscar tutorial' }}
                        <ExternalLink class="size-3.5" aria-hidden="true" />
                    </a>
                    <a
                        v-if="bggUrl"
                        :href="bggUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="vote-premium-outline inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-violet-200 px-2.5 font-bold text-brand-ink"
                    >
                        BGG
                        <ExternalLink class="size-3.5" aria-hidden="true" />
                    </a>
                </div>
            </template>
        </div>
    </li>
</template>
