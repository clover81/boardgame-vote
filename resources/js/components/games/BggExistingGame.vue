<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';
import type { ExistingBggGame } from '@/types/games';

defineProps<{
    game: ExistingBggGame;
    availableCollections: { id: number; name: string }[];
    gameHref: string;
    errors: string[];
    processing: boolean;
    busy: boolean;
    // Cuenta sin colecciones: el servidor creará «Mi colección».
    firstCollection?: boolean;
}>();

const collectionIds = defineModel<number[]>('collectionIds', {
    required: true,
});

const emit = defineEmits<{
    add: [];
    back: [];
}>();

const errorBox = ref<HTMLDivElement | null>(null);

defineExpose({
    focusError: (options?: FocusOptions) => errorBox.value?.focus(options),
});
</script>

<template>
    <div
        class="mt-6 rounded-2xl border-2 border-[#FF6B00] bg-orange-50 p-6 dark:bg-orange-950/20"
    >
        <div class="flex flex-col gap-5 sm:flex-row">
            <!-- PORTADA -->

            <div
                class="h-32 w-28 shrink-0 overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-900"
            >
                <img
                    v-if="game.image_url"
                    :src="game.image_url"
                    :alt="game.name"
                    class="h-full w-full object-cover"
                />

                <div
                    v-else
                    class="flex h-full items-center justify-center text-3xl"
                >
                    <PlayingCardsFanIcon
                        class="mr-1 inline-block size-8 shrink-0 align-[-0.14em] text-brand-ink dark:text-highlight-ink"
                        aria-hidden="true"
                    />
                </div>
            </div>

            <div class="flex-1">
                <p class="font-black text-orange-700 dark:text-orange-400">
                    ✓ YA ESTÁ EN EL CATÁLOGO
                </p>

                <h3
                    class="mt-1 text-2xl font-black text-zinc-900 dark:text-zinc-100"
                >
                    {{ game.name }}
                </h3>

                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    {{
                        game.collection_ids.length
                            ? 'Puedes añadir el juego a otras colecciones.'
                            : 'Añádelo a una de tus colecciones para abrir su ficha.'
                    }}
                </p>

                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                    Aquí solo se añade el juego. Si puedes editar su ficha,
                    gestiona allí sus expansiones.
                </p>

                <!-- YA ESTÁ -->

                <div v-if="game.collections.length" class="mt-4">
                    <p
                        class="text-sm font-bold text-zinc-500 dark:text-zinc-400"
                    >
                        Actualmente está en:
                    </p>

                    <div class="mt-2 flex flex-wrap gap-2">
                        <span
                            v-for="collection in game.collections"
                            :key="collection.id"
                            class="rounded-full bg-highlight px-3 py-1 text-sm font-bold text-black"
                        >
                            ✓
                            {{ collection.name }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- AÑADIR A OTRAS -->

        <div
            v-if="availableCollections.length || firstCollection"
            class="mt-6 border-t border-orange-200 pt-5 dark:border-orange-900"
        >
            <p class="font-bold text-zinc-900 dark:text-zinc-100">
                {{
                    firstCollection
                        ? 'Lo guardaremos en «Mi colección»'
                        : 'Añadir a otras colecciones'
                }}
            </p>

            <p
                v-if="firstCollection"
                data-first-collection
                class="mt-1 text-sm text-zinc-600 dark:text-zinc-300"
            >
                Es tu primera colección y la crearemos al añadir el juego.
                Después podrás crear otras desde Colecciones.
            </p>

            <div
                v-else
                :inert="processing"
                class="mt-4 grid gap-3 sm:grid-cols-2"
            >
                <label
                    v-for="collection in availableCollections"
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
                        class="rounded-xl border border-zinc-200 bg-white p-4 font-semibold transition peer-checked:border-brand peer-checked:bg-brand/5 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand dark:border-zinc-800 dark:bg-zinc-900 dark:peer-checked:bg-brand/15"
                    >
                        {{ collection.name }}
                    </div>
                </label>
            </div>

            <div v-if="errors.length" ref="errorBox" tabindex="-1" class="mt-3">
                <AlertError
                    title="Revisa la incorporación del juego"
                    :errors="errors"
                />
            </div>

            <button
                type="button"
                :disabled="
                    busy ||
                    processing ||
                    (collectionIds.length === 0 && !firstCollection)
                "
                class="mt-5 rounded-xl bg-brand px-5 py-3 font-bold text-white transition hover:opacity-90 disabled:opacity-40"
                @click="emit('add')"
            >
                {{
                    processing
                        ? 'Añadiendo...'
                        : firstCollection
                          ? 'Añadir a «Mi colección»'
                          : 'Añadir a colecciones'
                }}
            </button>
        </div>

        <!-- YA ESTÁ EN TODAS -->

        <div
            v-else
            class="mt-6 rounded-xl bg-green-100 p-4 text-sm font-semibold text-green-800 dark:bg-green-950/30 dark:text-green-300"
        >
            ✓ Este juego ya está incluido en todas tus colecciones.
        </div>

        <button
            type="button"
            class="mt-5 block font-bold text-brand-ink hover:underline dark:text-highlight-ink"
            :disabled="busy"
            @click="emit('back')"
        >
            Volver al formulario anterior
        </button>

        <Link
            v-if="game.collection_ids.length > 0"
            :href="gameHref"
            class="mt-5 inline-block font-bold text-brand-ink hover:underline dark:text-highlight-ink"
        >
            Ver ficha del juego →
        </Link>
    </div>
</template>
