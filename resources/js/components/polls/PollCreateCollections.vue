<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

defineProps<{
    processing: boolean;
    collections: Array<{
        id: number;
        name: string;
        is_default: boolean;
        games_count: number;
    }>;
    availableCount: number;
    // Sin ningún juego no hay nada que elegir: se ofrece añadir el primero.
    hasGames: boolean;
    error?: string;
}>();

const collectionIds = defineModel<number[]>('collectionIds', {
    required: true,
});
</script>

<template>
    <section
        :inert="processing"
        id="poll-collections"
        class="premium-panel box-border w-full min-w-0 scroll-mt-24 rounded-2xl p-4 sm:p-6"
    >
        <div class="flex items-center gap-3">
            <div
                class="premium-primary flex size-9 shrink-0 items-center justify-center rounded-full font-black"
            >
                1
            </div>

            <div>
                <p class="font-bold text-zinc-900 dark:text-zinc-100">
                    Elige las colecciones
                </p>

                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    Usaremos los juegos de todas las colecciones seleccionadas.
                </p>
            </div>
        </div>

        <div class="mt-4 grid gap-2.5 sm:grid-cols-2 sm:gap-3">
            <label
                v-for="collection in collections"
                :key="collection.id"
                class="cursor-pointer"
            >
                <input
                    v-model="collectionIds"
                    type="checkbox"
                    :value="collection.id"
                    class="peer sr-only"
                />

                <div
                    class="rounded-xl border border-zinc-200 bg-white p-3 transition peer-checked:border-brand peer-checked:bg-violet-50 peer-focus-visible:ring-2 peer-focus-visible:ring-violet-500 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900 dark:peer-checked:bg-violet-950/30"
                >
                    <div class="flex items-center justify-between gap-3">
                        <span
                            class="font-bold text-zinc-900 dark:text-zinc-100"
                        >
                            {{ collection.name }}
                        </span>

                        <span
                            v-if="collection.is_default"
                            class="rounded-full bg-highlight px-2 py-1 text-xs font-bold text-black"
                        >
                            Principal
                        </span>
                    </div>

                    <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        <PlayingCardsFanIcon
                            class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                            aria-hidden="true"
                        />
                        {{ collection.games_count }}
                        {{ collection.games_count === 1 ? 'juego' : 'juegos' }}
                        <span
                            v-if="collectionIds.includes(collection.id)"
                            class="ml-1 inline-flex items-center rounded-full bg-highlight px-2 py-0.5 text-xs font-bold text-black"
                        >
                            ✓ Seleccionada
                        </span>
                    </p>
                </div>
            </label>
        </div>

        <InputError :message="error" />

        <!-- RESUMEN -->

        <div
            v-if="!hasGames"
            data-poll-no-games
            class="mt-5 rounded-xl bg-orange-100 p-4 text-sm text-orange-800 dark:bg-orange-950/30 dark:text-orange-300"
        >
            <p class="font-semibold">Todavía no tienes juegos para votar.</p>
            <Link
                href="/games/create"
                class="mt-1 inline-flex min-h-11 items-center font-bold underline"
            >
                Añadir el primer juego
            </Link>
        </div>

        <div
            v-else-if="collectionIds.length"
            class="mt-5 rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900"
        >
            <p class="text-sm font-semibold text-zinc-700 dark:text-zinc-300">
                <PlayingCardsFanIcon
                    class="mr-1 inline-block size-4 shrink-0 align-[-0.14em] text-violet-600 dark:text-violet-300"
                    aria-hidden="true"
                />
                {{ availableCount }}

                {{
                    availableCount === 1
                        ? 'juego disponible'
                        : 'juegos disponibles'
                }}

                entre las colecciones seleccionadas.
            </p>
        </div>

        <div
            v-else
            class="mt-5 rounded-xl bg-orange-100 p-4 text-sm font-semibold text-orange-800 dark:bg-orange-950/30 dark:text-orange-300"
        >
            Selecciona al menos una colección.
        </div>
    </section>
</template>
