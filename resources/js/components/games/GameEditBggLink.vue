<script setup lang="ts">
import { Link as ChainIcon } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import { focusWasLost } from '@/lib/focus';
import type { GameEditBggResult } from '@/types/game-edit';

const props = defineProps<{
    bggId: number | null;
    bggUrl: string | null;
    readOnly: boolean;
    results: GameEditBggResult[];
    searching: boolean;
    linkingId: number | null;
    error: string;
    searchCompleted: boolean;
    /** Otra acción de la página en curso. */
    busy: boolean;
}>();

const query = defineModel<string>('query', { required: true });

const emit = defineEmits<{
    search: [];
    link: [result: GameEditBggResult];
}>();

const heading = ref<HTMLHeadingElement | null>(null);
let linkedIndex = -1;

const link = (result: GameEditBggResult, index: number) => {
    linkedIndex = index;
    emit('link', result);
};

watch(
    () => props.linkingId,
    async (linkingId) => {
        if (linkingId !== null) return;
        await nextTick();
        const index = linkedIndex;
        linkedIndex = -1;
        if (!focusWasLost()) return;

        // Si no se ha vinculado, el resultado sigue ahí; si no, el título.
        const buttons =
            heading.value?.parentElement?.querySelectorAll<HTMLButtonElement>(
                'article button',
            );
        (buttons?.[index] ?? heading.value)?.focus();
    },
);
</script>

<template>
    <section
        aria-labelledby="bgg-link-title"
        class="premium-panel mt-5 mb-5 rounded-2xl p-4 sm:mt-6 sm:mb-6 sm:p-6"
    >
        <p
            class="text-xs font-black tracking-wider text-brand-ink uppercase dark:text-highlight-ink"
        >
            BOARDGAMEGEEK
        </p>
        <h2
            id="bgg-link-title"
            ref="heading"
            tabindex="-1"
            class="mt-1 text-xl font-black"
        >
            Datos de BoardGameGeek
        </h2>

        <div
            v-if="bggId"
            class="mt-5 rounded-xl bg-green-50 p-4 dark:bg-green-950/20"
        >
            <p class="font-bold text-green-700 dark:text-green-300">
                ✓ Juego vinculado con BGG
            </p>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                BGG #{{ bggId }}
            </p>
            <a
                v-if="bggUrl"
                :href="bggUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="mt-3 inline-block text-sm font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            >
                Ver en BoardGameGeek
                <ChainIcon
                    class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                    aria-hidden="true"
                />
            </a>
        </div>

        <template v-else-if="!readOnly">
            <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                Este juego fue creado manualmente. Puedes buscarlo por nombre,
                pegar una URL de BGG o escribir directamente su ID.
            </p>

            <form class="mt-5" @submit.prevent="emit('search')">
                <label for="bgg-link-query" class="sr-only"
                    >Nombre, URL o ID de BGG</label
                >
                <div class="flex gap-2 sm:gap-3">
                    <input
                        id="bgg-link-query"
                        v-model="query"
                        type="text"
                        maxlength="255"
                        placeholder="Sky Team, URL o ID de BGG"
                        class="premium-control min-h-11 min-w-0 flex-1 rounded-xl px-4 py-3"
                    />
                    <button
                        type="submit"
                        :disabled="
                            searching || linkingId !== null || !query.trim()
                        "
                        class="premium-primary min-h-11 shrink-0 rounded-xl px-4 py-3 font-bold disabled:cursor-not-allowed disabled:opacity-40 sm:px-5"
                    >
                        <template v-if="searching">Buscando...</template>
                        <template v-else
                            >Buscar<span class="max-[25rem]:hidden">
                                en BGG</span
                            ></template
                        >
                    </button>
                </div>
            </form>

            <p class="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                Al vincularlo se conserva tu juego actual. Solo se rellenarán
                los datos que estén vacíos.
            </p>
            <div
                v-if="error"
                role="alert"
                class="mt-4 rounded-xl bg-red-50 p-4 text-sm font-semibold text-red-600 dark:bg-red-950/20 dark:text-red-300"
            >
                {{ error }}
            </div>
            <p
                v-if="searchCompleted && !results.length && !error"
                role="status"
                class="mt-4 text-sm text-zinc-600 dark:text-zinc-400"
            >
                No se han encontrado juegos en BoardGameGeek.
            </p>

            <div v-if="results.length" class="mt-5 space-y-3">
                <article
                    v-for="(result, index) in results"
                    :key="result.id"
                    class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-4 transition-all duration-200 focus-within:border-brand focus-within:ring-4 focus-within:ring-brand/20 hover:-translate-y-0.5 hover:border-brand hover:shadow-md motion-reduce:transform-none sm:flex-row sm:items-center sm:justify-between dark:border-zinc-800"
                >
                    <div class="min-w-0">
                        <h3 class="font-black">{{ result.name }}</h3>
                        <p
                            class="mt-1 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            BGG #{{ result.id
                            }}<span v-if="result.year_published">
                                · {{ result.year_published }}</span
                            >
                        </p>
                    </div>
                    <button
                        type="button"
                        :disabled="linkingId !== null || busy"
                        class="shrink-0 rounded-xl bg-highlight px-4 py-2.5 font-black text-black disabled:cursor-not-allowed disabled:opacity-40"
                        @click="link(result, index)"
                    >
                        {{
                            linkingId === result.id
                                ? 'Vinculando...'
                                : 'Vincular y completar'
                        }}
                    </button>
                </article>
            </div>
        </template>
    </section>
</template>
