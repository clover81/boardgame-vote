<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { enterCover, leaveCover } from '@/lib/catalog-cover-motion';
import type { CatalogGameDetail } from '@/types/catalog-game';

const props = defineProps<{
    game: Pick<CatalogGameDetail, 'id' | 'name' | 'image_url'>;
}>();

const imageDialog = ref<HTMLDialogElement | null>(null);
const coverHasError = ref(false);
const coverButton = ref<HTMLButtonElement | null>(null);
const coverFallback = ref<HTMLElement | null>(null);
const hasOpenedImage = ref(false);
const enlargedCoverHasError = ref(false);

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
</script>

<template>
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

        <span v-else ref="coverFallback" tabindex="-1" class="text-zinc-600">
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
            <div class="flex shrink-0 items-center justify-between gap-4">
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
                    hasOpenedImage && game.image_url && !enlargedCoverHasError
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
</template>
