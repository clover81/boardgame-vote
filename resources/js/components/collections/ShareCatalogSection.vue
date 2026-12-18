<script setup lang="ts">
import { Link as ChainIcon } from '@lucide/vue';
import { ref } from 'vue';

import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = defineProps<{
    path: string;
}>();

const copiedCatalogLink = ref(false);

const copyLinkDialogOpen = ref(false);
const fallbackCatalogUrl = ref('');

const selectCatalogLink = (event: FocusEvent) => {
    const input = event.target;

    if (input instanceof HTMLInputElement) {
        input.select();
    }
};

const copyCatalogLink = async () => {
    if (!props.path) return;

    const url = new URL(props.path, window.location.origin).href;

    try {
        await navigator.clipboard.writeText(url);
        copiedCatalogLink.value = true;
    } catch {
        fallbackCatalogUrl.value = url;
        copyLinkDialogOpen.value = true;
    }
};
</script>

<template>
    <section
        class="premium-panel collection-premium-share mt-6 rounded-2xl p-4 sm:mt-8 sm:p-6"
    >
        <h2 class="text-xl font-bold text-zinc-900 dark:text-white">
            Compartir mi catálogo
        </h2>

        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
            Este enlace permite consultar tus colecciones públicas sin iniciar
            sesión. Las privadas no se muestran.
        </p>

        <div class="mt-5 flex flex-wrap gap-3">
            <a
                :href="path"
                target="_blank"
                rel="noopener noreferrer"
                class="premium-primary inline-flex min-h-11 items-center rounded-xl px-4 py-2.5 text-sm font-bold"
            >
                Ver mi catálogo
                <ChainIcon
                    class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                    aria-hidden="true"
                />
            </a>

            <button
                type="button"
                class="premium-outline inline-flex min-h-11 items-center rounded-xl px-4 py-2.5 text-sm font-bold"
                @click="copyCatalogLink"
            >
                {{ copiedCatalogLink ? '✓ Enlace copiado' : 'Copiar enlace' }}
            </button>
        </div>
    </section>
    <Dialog v-model:open="copyLinkDialogOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <div
                    class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-purple-100 text-2xl dark:bg-purple-950"
                    aria-hidden="true"
                >
                    <ChainIcon
                        class="inline-block h-7 w-7 shrink-0 align-[-0.15em]"
                        aria-hidden="true"
                    />
                </div>

                <DialogTitle class="text-xl font-black">
                    Comparte tu colección
                </DialogTitle>

                <DialogDescription class="pt-2 leading-6">
                    No hemos podido copiar el enlace automáticamente, pero
                    puedes copiarlo manualmente.
                </DialogDescription>
            </DialogHeader>

            <div class="mt-3 space-y-3">
                <label for="catalog-share-url" class="text-sm font-semibold">
                    Enlace de tu catálogo
                </label>

                <input
                    id="catalog-share-url"
                    type="text"
                    readonly
                    :value="fallbackCatalogUrl"
                    class="w-full rounded-xl border border-zinc-300 bg-zinc-50 px-4 py-3 text-sm text-zinc-800 outline-none focus:border-brand dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100"
                    @focus="selectCatalogLink"
                />

                <p class="text-xs text-muted-foreground">
                    Pulsa sobre el enlace para seleccionarlo y utiliza Ctrl+C
                    para copiarlo.
                </p>
            </div>

            <DialogFooter class="mt-4">
                <button
                    type="button"
                    class="rounded-xl bg-brand px-6 py-3 font-bold text-white transition hover:bg-brand-hover"
                    @click="copyLinkDialogOpen = false"
                >
                    Entendido
                </button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
