<script setup lang="ts">
import { computed } from 'vue';
import { ExternalLink } from '@lucide/vue';
import CatalogGameCard from '@/components/catalog/CatalogGameCard.vue';
import { externalUrl } from '@/lib/external-links';
import type { SuggestionGame, SuggestionGameDetailState } from './types';

const props = defineProps<{
    game: SuggestionGame;
    index: number;
    coverBroken: boolean;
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
    coverError: [];
}>();

const loadedDetail = computed(() =>
    props.detail && typeof props.detail === 'object' ? props.detail : null,
);
const bggUrl = computed(() => externalUrl(loadedDetail.value?.bgg_url ?? null));
const detailId = computed(() => `suggestion-game-${props.game.id}`);
</script>

<template>
    <li class="min-w-0">
        <CatalogGameCard
            :game="game"
            :index="index"
            :cover-broken="coverBroken"
            :opening="false"
            :saved="wishlist?.saved"
            :save-pending="wishlist?.pending"
            :proposal="{
                selected,
                open,
                disabled,
                text: proposalText,
                detailId,
            }"
            @toggle-detail="emit('toggleDetail')"
            @toggle-proposal="emit('toggle')"
            @toggle-saved="emit('toggleWishlist')"
            @cover-error="emit('coverError')"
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
                <a
                    v-if="bggUrl && !externalUrl(game.bgg_url)"
                    :href="bggUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-2 inline-flex min-h-11 items-center gap-1.5 font-bold text-brand-ink"
                >
                    BGG
                    <ExternalLink class="size-3.5" aria-hidden="true" />
                </a>
            </template>
            <button
                type="button"
                class="mt-2 min-h-11 font-bold text-brand-ink"
                @click="emit('toggleDetail')"
            >
                Cerrar ficha
            </button>
        </CatalogGameCard>
    </li>
</template>
