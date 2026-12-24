<script setup lang="ts">
import { Copy, Share2 } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';

const props = defineProps<{
    /** Mensaje con la clasificación, listo para enviar. */
    text: string;
    /** Enlace público a los resultados, si existe. */
    link: string | null;
    /** La votación está cerrada: se prepara la imagen para compartir. */
    shareable: boolean;
    /** Con un empate sin resolver, compartir pasa a ser secundario. */
    secondary: boolean;
}>();

const message = ref('');
const manualText = ref<string | null>(null);
const textArea = ref<HTMLTextAreaElement | null>(null);
const sharing = ref(false);
const loadingCover = ref(false);
const cover = ref<File | null>(null);

watch(
    () => props.shareable,
    async (shareable, _, onCleanup) => {
        if (
            !shareable ||
            typeof navigator === 'undefined' ||
            !navigator.share ||
            !navigator.canShare
        )
            return;

        // Prepare the file ahead of the click so the native share keeps user activation.
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 5000);
        onCleanup(() => controller.abort());

        loadingCover.value = true;
        try {
            const response = await fetch('/images/catalog-shelf-comic.webp', {
                signal: controller.signal,
            });
            if (!response.ok) return;

            const image = await response.blob();
            if (image.type === 'image/webp' && image.size) {
                cover.value = new File([image], 'Clover.webp', {
                    type: image.type,
                });
            }
        } catch {
            // Text sharing is still available if the image cannot be loaded.
        } finally {
            clearTimeout(timeout);
            loadingCover.value = false;
        }
    },
    { immediate: true },
);

const copy = async (
    text: string,
    label: 'Resultado' | 'Enlace de resultados',
) => {
    manualText.value = null;
    message.value = '';

    try {
        await navigator.clipboard.writeText(text);
        message.value = `${label} copiado.`;
    } catch {
        manualText.value = text;
        message.value = `Puedes copiar el ${label.toLocaleLowerCase('es')} manualmente.`;
        await nextTick();
        textArea.value?.focus();
    }
};

const copyLink = () => {
    if (props.link && !sharing.value) {
        void copy(props.link, 'Enlace de resultados');
    }
};

const share = async () => {
    if (sharing.value || loadingCover.value) return;

    sharing.value = true;
    try {
        message.value = '';
        manualText.value = null;

        if (navigator.share) {
            try {
                const text = props.text;
                const files = cover.value ? [cover.value] : [];
                await navigator.share(
                    files.length && navigator.canShare?.({ files, text })
                        ? { files, text }
                        : { text },
                );
                return;
            } catch (error) {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                )
                    return;
            }
        }

        await copy(props.text, 'Resultado');
    } finally {
        sharing.value = false;
    }
};
</script>

<template>
    <div>
        <!-- Compartir a lo ancho y, al lado, copiar el enlace como icono. -->
        <div class="flex gap-2">
            <button
                type="button"
                class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-bold disabled:opacity-60 sm:flex-none"
                :class="secondary ? 'premium-outline' : 'premium-primary'"
                :disabled="sharing || loadingCover"
                @click="share"
            >
                <Share2
                    class="size-4 shrink-0"
                    :stroke-width="2.2"
                    aria-hidden="true"
                />
                <span>{{
                    loadingCover
                        ? 'Preparando imagen…'
                        : sharing
                          ? 'Compartiendo…'
                          : 'Compartir resultado'
                }}</span>
            </button>
            <button
                v-if="link"
                type="button"
                class="premium-outline inline-flex size-11 shrink-0 items-center justify-center rounded-xl disabled:opacity-60 sm:w-auto sm:gap-2 sm:px-4 sm:text-sm sm:font-bold"
                :disabled="sharing"
                aria-label="Copiar enlace de resultados"
                title="Copiar enlace de resultados"
                @click="copyLink"
            >
                <Copy class="size-4 shrink-0" aria-hidden="true" />
                <span class="max-sm:hidden">Copiar enlace de resultados</span>
            </button>
        </div>
        <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
            El mensaje incluye la clasificación y un enlace a los tutoriales.
        </p>
        <p role="status" class="text-sm text-zinc-600 dark:text-zinc-300">
            {{ message }}
        </p>
        <textarea
            v-if="manualText !== null"
            ref="textArea"
            :value="manualText"
            aria-label="Texto para copiar"
            class="mt-2 w-full rounded-xl border border-zinc-300 p-3 text-sm dark:border-zinc-700"
            rows="5"
            readonly
            @focus="($event.target as HTMLTextAreaElement).select()"
        />
    </div>
</template>
