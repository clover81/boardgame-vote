<script setup lang="ts">
import { ref, watch } from 'vue';
import { Heart } from '@lucide/vue';

// Corazón de «Me apetece jugar». Es un botón propio, nunca dentro de un
// enlace: en las tarjetas queda por encima del enlace que abre la ficha.
const props = withDefaults(
    defineProps<{
        saved: boolean;
        gameName: string;
        pending?: boolean;
        variant?: 'cover' | 'plain';
    }>(),
    { pending: false, variant: 'cover' },
);

const emit = defineEmits<{ toggle: [] }>();

// Pequeño latido al cambiar; sin animación si se prefiere menos movimiento.
const beat = ref(false);
watch(
    () => props.saved,
    () => {
        beat.value = false;
        requestAnimationFrame(() => (beat.value = true));
    },
);
</script>

<template>
    <!-- La zona táctil mide siempre 44 px; en la portada, el círculo visible es
         algo menor y no crece con la letra grande, para no tapar la caja. -->
    <button
        type="button"
        class="wishlist-heart group/heart grid shrink-0 cursor-pointer place-items-center rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        :class="[
            variant === 'cover'
                ? 'size-[44px]'
                : saved
                  ? 'size-11 text-brand-ink transition-colors duration-200 hover:bg-brand/10 motion-reduce:transition-none'
                  : 'size-11 text-zinc-500 transition-colors duration-200 hover:bg-zinc-100 hover:text-brand-ink motion-reduce:transition-none',
        ]"
        :aria-pressed="saved"
        :aria-label="`Me apetece jugar a ${gameName}`"
        :title="saved ? 'En mi lista «Me apetece jugar»' : 'Me apetece jugar'"
        :data-pending="pending || undefined"
        @click.stop.prevent="emit('toggle')"
    >
        <span
            v-if="variant === 'cover'"
            class="grid size-[36px] place-items-center rounded-full shadow-[0_1px_2px_rgb(0_0_0/0.12),0_4px_12px_-2px_rgb(0_0_0/0.18)] ring-1 transition-[background-color,color,transform] duration-200 group-active/heart:scale-90 motion-reduce:transition-none motion-reduce:group-active/heart:scale-100"
            :class="
                saved
                    ? 'bg-brand text-white ring-black/5'
                    : 'bg-white/95 text-zinc-700 ring-black/5 backdrop-blur-sm group-hover/heart:bg-white group-hover/heart:text-brand-ink'
            "
        >
            <Heart
                class="size-[18px]"
                :class="[
                    saved ? 'fill-current' : '',
                    { 'wishlist-beat': beat },
                ]"
                :stroke-width="2.2"
                aria-hidden="true"
                @animationend="beat = false"
            />
        </span>
        <Heart
            v-else
            class="size-5"
            :class="[saved ? 'fill-current' : '', { 'wishlist-beat': beat }]"
            :stroke-width="2.4"
            aria-hidden="true"
            @animationend="beat = false"
        />
    </button>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .wishlist-beat {
        animation: wishlist-beat 250ms ease-out;
    }
}
@keyframes wishlist-beat {
    40% {
        transform: scale(1.3);
    }
    to {
        transform: scale(1);
    }
}
</style>
