<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Heart } from '@lucide/vue';
import { useGameWishlist } from '@/composables/useGameWishlist';
import {
    parseKeptIds,
    PLAYED_KEPT_KEY,
    playedGamesToOffer,
    rememberKept,
} from '@/lib/played-wishlist';
import type { JourneyPlay, PlayedWishlist } from '@/types/meetup-journey';

// «¿Ya lo jugasteis?»: quien ha jugado un juego que tenía en «Me apetece
// jugar» puede quitarlo o mantenerlo. Nunca se quita sin preguntar.
const props = defineProps<{
    plays: JourneyPlay[];
    wishlist: PlayedWishlist;
}>();

const savedGames = useGameWishlist(
    () => props.wishlist,
    () => props.wishlist.game_ids,
);

// La lista del dispositivo y lo ya respondido solo se leen en el navegador.
const ready = ref(false);
const kept = ref<number[]>([]);

const storage = () => {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
};

onMounted(() => {
    kept.value = parseKeptIds(storage()?.getItem(PLAYED_KEPT_KEY) ?? null);
    ready.value = true;
});

const games = computed(() =>
    ready.value
        ? playedGamesToOffer(
              props.plays,
              props.wishlist.game_ids,
              savedGames.isSaved,
              kept.value,
          )
        : [],
);

const keep = (id: number) => {
    kept.value = rememberKept(kept.value, id);
    try {
        storage()?.setItem(PLAYED_KEPT_KEY, JSON.stringify(kept.value));
    } catch {
        // Sin almacenamiento: se respeta mientras la página siga abierta.
    }
};
</script>

<template>
    <section
        v-if="games.length"
        class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
        aria-labelledby="played-wishlist-heading"
    >
        <h2
            id="played-wishlist-heading"
            class="flex items-center gap-2 text-lg font-black"
        >
            <Heart
                class="size-5 shrink-0 fill-current text-brand-ink"
                aria-hidden="true"
            />
            ¿Ya lo jugasteis?
        </h2>
        <p class="mt-1 text-sm text-zinc-600">
            {{
                games.length === 1
                    ? 'Sigue en tu lista «Me apetece jugar». ¿Lo quitas ahora que ya lo habéis jugado?'
                    : 'Siguen en tu lista «Me apetece jugar». ¿Los quitas ahora que ya los habéis jugado?'
            }}
        </p>
        <ul class="mt-3 space-y-2">
            <li
                v-for="game in games"
                :key="game.id"
                class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-zinc-200 p-2.5"
            >
                <div class="flex min-w-0 flex-1 basis-40 items-center gap-2.5">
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
                    </span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="min-h-11 rounded-xl bg-brand px-4 text-sm font-bold text-white disabled:opacity-60"
                        :disabled="savedGames.isPending(game.id)"
                        :aria-label="`Quitar ${game.name} de «Me apetece jugar»`"
                        @click="savedGames.setSaved(game, false)"
                    >
                        Quitar
                    </button>
                    <button
                        type="button"
                        class="min-h-11 rounded-xl px-3 text-sm font-bold text-brand-ink hover:underline"
                        :aria-label="`Mantener ${game.name} en «Me apetece jugar»`"
                        @click="keep(game.id)"
                    >
                        Mantener
                    </button>
                </div>
            </li>
        </ul>
    </section>
</template>
