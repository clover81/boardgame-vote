<script setup lang="ts">
import { Heart } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

const props = withDefaults(
    defineProps<{
        hasGames: boolean;
        hasFilters: boolean;
        // Vista «Me apetece»: sin juegos guardados o sin coincidencias.
        wishlist?: 'empty' | 'no-match' | null;
    }>(),
    { wishlist: null },
);

const emit = defineEmits<{ clear: []; showAll: [] }>();

const action =
    'mt-5 min-h-11 rounded-xl px-4 font-bold text-brand-ink hover:bg-brand/5 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

const title = () => {
    if (props.wishlist === 'empty') return 'Aún no tienes juegos en tu lista';
    if (props.wishlist === 'no-match')
        return 'Ninguno de tus juegos coincide con estos filtros';
    return props.hasGames
        ? 'No hay juegos que coincidan'
        : 'Todavía no hay juegos en este catálogo';
};
</script>

<template>
    <div
        class="rounded-3xl border border-dashed border-zinc-300 bg-white px-6 py-16 text-center"
    >
        <p class="text-4xl">
            <Heart
                v-if="wishlist"
                class="mx-auto size-10 text-brand-ink"
                aria-hidden="true"
            />
            <PlayingCardsFanIcon
                v-else
                class="mr-1 inline-block size-10 shrink-0 align-[-0.14em] text-brand-ink"
                aria-hidden="true"
            />
        </p>
        <h3 class="mt-4 text-xl font-black">{{ title() }}</h3>
        <p v-if="wishlist === 'empty'" class="mt-2 text-sm text-zinc-500">
            Pulsa el corazón de un juego para guardarlo en «Me apetece jugar».
        </p>
        <p v-else-if="hasGames" class="mt-2 text-sm text-zinc-500">
            Prueba con otras palabras o elimina alguno de los filtros aplicados.
        </p>
        <!-- Quitar filtros no sale de «Me apetece»; ver todos sale de la
             lista (y conserva los filtros, si los hay). -->
        <div class="flex flex-wrap justify-center gap-x-2">
            <button
                v-if="hasGames && hasFilters && wishlist !== 'empty'"
                type="button"
                :class="action"
                @click="emit('clear')"
            >
                {{ wishlist ? 'Quitar filtros de tu lista' : 'Quitar filtros' }}
            </button>
            <button
                v-if="wishlist"
                type="button"
                :class="action"
                @click="emit('showAll')"
            >
                {{
                    hasFilters
                        ? 'Buscar en todo el catálogo'
                        : 'Ver todos los juegos'
                }}
            </button>
        </div>
    </div>
</template>
