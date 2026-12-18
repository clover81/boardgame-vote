<script setup lang="ts">
import { ref, watch } from 'vue';

import InputError from '@/components/InputError.vue';

defineProps<{
    idPrefix: string;
    name: string;
    errors: Partial<Record<'image_url' | 'bgg_url' | 'youtube_url', string>>;
}>();

const imageUrl = defineModel<string>('imageUrl', { required: true });
const bggUrl = defineModel<string>('bggUrl', { required: true });
const youtubeUrl = defineModel<string>('youtubeUrl', { required: true });

const imagePreviewFailed = ref(false);
watch(imageUrl, () => {
    imagePreviewFailed.value = false;
});
</script>

<template>
    <div class="space-y-4">
        <div class="game-form-premium-cover-section rounded-2xl p-4">
            <label
                :for="`${idPrefix}-image-url`"
                class="block text-sm font-bold text-zinc-900 dark:text-zinc-100"
            >
                Portada del juego
            </label>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">
                Pega la dirección web de la imagen.
            </p>

            <input
                :id="`${idPrefix}-image-url`"
                v-model.trim="imageUrl"
                type="url"
                inputmode="url"
                autocomplete="off"
                placeholder="https://..."
                class="premium-control game-form-premium-cover-input mt-3 block min-h-12 w-full min-w-0 rounded-xl px-3 py-3 text-base"
            />
            <InputError :message="errors.image_url" />

            <div
                class="premium-cover game-form-premium-preview mt-3 rounded-xl p-3"
            >
                <p
                    class="mb-2 text-xs font-bold text-zinc-600 dark:text-zinc-300"
                >
                    Vista previa de la portada
                </p>
                <img
                    v-if="imageUrl && !imagePreviewFailed"
                    :src="imageUrl"
                    :alt="`Portada de ${name}`"
                    loading="lazy"
                    class="mx-auto h-36 max-w-full object-contain"
                    @error="imagePreviewFailed = true"
                />
                <p
                    v-else
                    class="py-3 text-center text-sm text-zinc-500 dark:text-zinc-400"
                >
                    {{
                        imageUrl
                            ? 'No se puede mostrar esta imagen.'
                            : 'Introduce una URL para ver la imagen.'
                    }}
                </p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="min-w-0">
                <label
                    :for="`${idPrefix}-bgg-url`"
                    class="mb-1 block text-sm font-semibold"
                >
                    Enlace de BoardGameGeek
                </label>
                <input
                    :id="`${idPrefix}-bgg-url`"
                    v-model="bggUrl"
                    type="url"
                    inputmode="url"
                    autocomplete="off"
                    placeholder="https://boardgamegeek.com/…"
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                />
                <InputError :message="errors.bgg_url" />
            </div>

            <div class="min-w-0">
                <label
                    :for="`${idPrefix}-youtube-url`"
                    class="mb-1 block text-sm font-semibold"
                >
                    Tutorial de YouTube
                </label>
                <input
                    :id="`${idPrefix}-youtube-url`"
                    v-model="youtubeUrl"
                    type="url"
                    inputmode="url"
                    autocomplete="off"
                    placeholder="https://youtube.com/…"
                    class="premium-control min-h-11 w-full rounded-xl px-3 py-3 sm:px-4"
                />
                <InputError :message="errors.youtube_url" />
            </div>
        </div>
    </div>
</template>
