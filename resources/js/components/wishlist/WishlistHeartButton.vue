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
    <button
        type="button"
        class="wishlist-heart grid size-11 shrink-0 cursor-pointer place-items-center rounded-full transition-colors duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand motion-reduce:transition-none"
        :class="[
            variant === 'cover'
                ? saved
                    ? 'bg-brand text-white shadow-md ring-2 ring-white/90'
                    : 'bg-black/60 text-white shadow-md ring-1 ring-white/40 backdrop-blur-sm hover:bg-black/75'
                : saved
                  ? 'text-brand-ink hover:bg-brand/10'
                  : 'text-zinc-500 hover:bg-zinc-100 hover:text-brand-ink',
        ]"
        :aria-pressed="saved"
        :aria-label="`Me apetece jugar a ${gameName}`"
        :title="saved ? 'En mi lista «Me apetece jugar»' : 'Me apetece jugar'"
        :data-pending="pending || undefined"
        @click.stop.prevent="emit('toggle')"
    >
        <Heart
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
