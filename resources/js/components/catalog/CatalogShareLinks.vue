<script setup lang="ts">
import { Link as ChainIcon } from '@lucide/vue';
import { nextTick, onBeforeUnmount, ref } from 'vue';
import YoutubeLogoIcon from '@/components/icons/YoutubeLogoIcon.vue';
import { externalUrl, tutorialUrl } from '@/lib/external-links';
import type { CatalogGameDetail } from '@/types/catalog-game';

const props = defineProps<{
    game: Pick<CatalogGameDetail, 'name' | 'bgg_url' | 'youtube_url'>;
    canShare: boolean;
}>();

const sharePending = ref(false);
const shareMessage = ref('');
const manualShareUrl = ref('');
const manualShareInput = ref<HTMLInputElement | null>(null);

// «¡Enlace copiado!» se retira solo; el aviso del enlace manual se queda
// mientras el campo siga a la vista.
let clearMessageTimer: ReturnType<typeof setTimeout> | undefined;
onBeforeUnmount(() => clearTimeout(clearMessageTimer));

const shareGame = async () => {
    if (sharePending.value) return;

    sharePending.value = true;
    try {
        clearTimeout(clearMessageTimer);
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
            clearMessageTimer = setTimeout(
                () => (shareMessage.value = ''),
                4000,
            );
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
</script>

<template>
    <!-- ENLACES EXTERNOS -->
    <div class="mt-4 flex flex-wrap gap-2 sm:mt-7 sm:gap-3">
        <button
            v-if="canShare"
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
            <YoutubeLogoIcon class="size-4 shrink-0" aria-hidden="true" />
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

    <p
        role="status"
        :class="
            shareMessage
                ? 'mt-3 text-sm font-semibold text-brand-ink'
                : 'sr-only'
        "
    >
        {{ shareMessage }}
    </p>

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
</template>
