<script setup lang="ts">
import { BuildingComplexPlus, Link as ChainIcon } from '@lucide/vue';
import PencilSparklesIcon from '@/components/icons/PencilSparklesIcon.vue';
import { nextTick, ref, watch } from 'vue';
import { focusWasLost } from '@/lib/focus';
import type { GameEditExpansion } from '@/types/game-edit';

const props = defineProps<{
    expansion: GameEditExpansion;
    editing: boolean;
    readOnly: boolean;
    sharedGame: boolean;
    processing: boolean;
    errors: Partial<Record<string, string>>;
    connectionError: string;
    coverBroken: boolean;
}>();

const name = defineModel<string>('name', { required: true });
const imageUrl = defineModel<string>('imageUrl', { required: true });
const bggUrl = defineModel<string>('bggUrl', { required: true });
const youtubeUrl = defineModel<string>('youtubeUrl', { required: true });
const notes = defineModel<string>('notes', { required: true });
const isActive = defineModel<boolean>('isActive', { required: true });

const emit = defineEmits<{
    edit: [];
    cancel: [];
    save: [];
    delete: [];
    coverError: [];
}>();

const editButton = ref<HTMLButtonElement | null>(null);
const nameInput = ref<HTMLInputElement | null>(null);
const saveButton = ref<HTMLButtonElement | null>(null);
const fieldId = (field: string) => `expansion-${props.expansion.id}-${field}`;

// El botón pulsado desaparece al abrir o cerrar la edición; al cerrarla,
// «Editar» sigue desactivado hasta que termina el guardado.
let restoreEditFocus = false;

watch(
    () => props.editing,
    async (editing, wasEditing) => {
        await nextTick();
        if (editing) {
            nameInput.value?.focus();
        } else if (wasEditing && focusWasLost()) {
            editButton.value?.focus();
            restoreEditFocus = document.activeElement !== editButton.value;
        }
    },
);

// El formulario queda inerte mientras se guarda y pierde el foco.
watch(
    () => props.processing,
    async (processing) => {
        if (processing) return;
        await nextTick();
        if (!focusWasLost()) return;

        if (props.editing) saveButton.value?.focus();
        else if (restoreEditFocus) editButton.value?.focus();
        restoreEditFocus = false;
    },
);
</script>

<template>
    <article
        class="rounded-2xl border border-zinc-200 p-4 dark:border-zinc-800"
    >
        <!-- VISTA -->

        <div v-if="!editing" class="flex gap-4">
            <div
                class="h-28 w-20 shrink-0 overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-900"
            >
                <img
                    v-if="expansion.image_url && !coverBroken"
                    :key="expansion.image_url"
                    :src="expansion.image_url"
                    :alt="expansion.name"
                    class="h-full w-full object-contain p-1"
                    @error="emit('coverError')"
                />

                <div
                    v-else
                    class="flex h-full items-center justify-center text-2xl"
                >
                    <BuildingComplexPlus
                        class="inline-block size-6 shrink-0 align-[-0.15em] text-brand-ink-strong dark:text-highlight-ink"
                        :stroke-width="2"
                        aria-hidden="true"
                    />
                </div>
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-black">
                        {{ expansion.name }}
                    </p>

                    <span
                        v-if="expansion.bgg_id"
                        class="rounded-full bg-zinc-100 px-2 py-1 text-xs font-black text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                    >
                        BGG
                    </span>

                    <span
                        v-if="!expansion.is_active"
                        class="rounded-full bg-zinc-200 px-2 py-1 text-xs font-bold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                    >
                        Inactiva
                    </span>
                </div>

                <p
                    v-if="expansion.notes"
                    class="mt-2 text-sm text-zinc-500 dark:text-zinc-400"
                >
                    {{ expansion.notes }}
                </p>

                <div class="mt-4 flex flex-wrap gap-2">
                    <a
                        v-if="expansion.bgg_url"
                        :href="expansion.bgg_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-lg border border-zinc-300 px-3 py-2 text-sm font-bold dark:border-zinc-700"
                    >
                        Ver en BGG
                        <ChainIcon
                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                        />
                    </a>

                    <a
                        v-if="expansion.youtube_url"
                        :href="expansion.youtube_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-lg border border-zinc-300 px-3 py-2 text-sm font-bold dark:border-zinc-700"
                    >
                        Tutorial
                        <ChainIcon
                            class="ml-1 inline-block h-4 w-4 shrink-0 align-[-0.15em]"
                            aria-hidden="true"
                        />
                    </a>

                    <button
                        v-if="!readOnly"
                        ref="editButton"
                        :disabled="processing"
                        type="button"
                        class="rounded-lg bg-brand px-3 py-2 text-sm font-bold text-white"
                        @click="emit('edit')"
                    >
                        <span
                            class="inline-flex items-center justify-center gap-1.5"
                            ><PencilSparklesIcon
                                class="h-4 w-4 shrink-0 text-brand-ink dark:text-highlight-ink"
                            />Editar</span
                        >
                    </button>

                    <button
                        v-if="!sharedGame"
                        :disabled="processing"
                        type="button"
                        class="rounded-lg border border-red-500 px-3 py-2 text-sm font-bold text-red-700 dark:text-red-400"
                        @click="emit('delete')"
                    >
                        Eliminar
                    </button>
                </div>
            </div>
        </div>

        <!-- EDICIÓN -->

        <form
            :inert="processing"
            v-else
            class="space-y-4"
            @submit.prevent="emit('save')"
        >
            <div>
                <label :for="fieldId('name')" class="text-sm font-bold">
                    Nombre
                </label>

                <input
                    ref="nameInput"
                    :id="fieldId('name')"
                    v-model="name"
                    type="text"
                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                />
            </div>

            <div>
                <label :for="fieldId('image-url')" class="text-sm font-bold">
                    URL imagen
                </label>

                <input
                    :id="fieldId('image-url')"
                    v-model="imageUrl"
                    type="url"
                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                />
            </div>

            <div>
                <label :for="fieldId('bgg-url')" class="text-sm font-bold">
                    BoardGameGeek
                </label>

                <input
                    :id="fieldId('bgg-url')"
                    v-model="bggUrl"
                    type="url"
                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                />
            </div>

            <div>
                <label :for="fieldId('youtube-url')" class="text-sm font-bold">
                    Tutorial YouTube
                </label>

                <input
                    :id="fieldId('youtube-url')"
                    v-model="youtubeUrl"
                    type="url"
                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                />
            </div>

            <div>
                <label :for="fieldId('notes')" class="text-sm font-bold">
                    Notas
                </label>

                <textarea
                    :id="fieldId('notes')"
                    v-model="notes"
                    rows="3"
                    class="mt-1 w-full rounded-xl border border-zinc-300 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900"
                ></textarea>
            </div>

            <label class="flex items-center gap-3">
                <input v-model="isActive" type="checkbox" />

                <span class="text-sm font-bold"> Expansión activa </span>
            </label>

            <div
                v-if="Object.keys(errors).length"
                role="alert"
                class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/20 dark:text-red-300"
            >
                <p class="font-bold">No se ha podido guardar la expansión.</p>
                <p v-for="(error, field) in errors" :key="field" class="mt-1">
                    {{ error }}
                </p>
            </div>

            <div class="flex gap-2">
                <button
                    ref="saveButton"
                    type="submit"
                    :disabled="processing"
                    class="rounded-xl bg-brand px-5 py-3 font-bold text-white disabled:opacity-50"
                >
                    Guardar expansión
                </button>

                <button
                    :disabled="processing"
                    type="button"
                    class="rounded-xl border border-zinc-300 px-5 py-3 font-bold dark:border-zinc-700"
                    @click="emit('cancel')"
                >
                    Cancelar
                </button>
            </div>
        </form>
        <p
            v-if="editing && connectionError"
            role="alert"
            class="mt-3 text-sm text-red-700 dark:text-red-300"
        >
            {{ connectionError }}
        </p>
    </article>
</template>
