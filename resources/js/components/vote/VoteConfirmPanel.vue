<script setup lang="ts">
import { ref } from 'vue';
import AlertError from '@/components/AlertError.vue';

defineProps<{
    needsSecondChoice: boolean;
    needsThirdChoice: boolean;
    firstLabel: string | null;
    secondLabel: string | null;
    thirdLabel: string | null;
    pointsLabel: (position: 1 | 2 | 3) => string;
    hasErrors: boolean;
    errors: Record<string, string>;
    connectionError: string;
    processing: boolean;
    canSubmit: boolean;
    buttonLabel: string;
    selectedCount: number;
    requiredCount: number;
    hasPreviousVote: boolean;
}>();

const emit = defineEmits<{
    submit: [];
    reload: [];
    cancel: [];
}>();

const root = ref<HTMLElement | null>(null);
const errorBox = ref<HTMLElement | null>(null);

defineExpose({ root, errorBox });
</script>

<template>
    <div
        id="vote-confirmation"
        ref="root"
        tabindex="-1"
        role="region"
        aria-label="Resumen y confirmación del voto"
        class="mx-auto mt-6 max-w-3xl rounded-2xl border border-zinc-200 bg-white p-3 shadow-sm sm:p-4"
    >
        <div
            class="mb-3 grid min-w-0 gap-2 text-xs sm:text-sm"
            :class="
                needsThirdChoice
                    ? 'sm:grid-cols-3'
                    : needsSecondChoice
                      ? 'sm:grid-cols-2'
                      : 'grid-cols-1'
            "
        >
            <p
                class="min-w-0 rounded-xl bg-lime-100 px-3 py-2.5 font-medium wrap-anywhere"
                :title="firstLabel ?? ''"
            >
                <template v-if="firstLabel">
                    {{ needsSecondChoice ? 'Primera opción' : 'Mi voto' }}
                    ({{ pointsLabel(1) }}):
                    {{ firstLabel }}
                </template>
                <template v-else>
                    {{
                        needsSecondChoice
                            ? 'Elige primera opción'
                            : 'Elige un juego'
                    }}
                </template>
            </p>
            <p
                v-if="needsSecondChoice"
                class="min-w-0 rounded-xl bg-orange-100 px-3 py-2.5 font-medium wrap-anywhere"
                :title="secondLabel ?? ''"
            >
                <template v-if="secondLabel">
                    Segunda opción ({{ pointsLabel(2) }}):
                    {{ secondLabel }}
                </template>
                <template v-else> Elige segunda opción </template>
            </p>
            <p
                v-if="needsThirdChoice"
                class="min-w-0 rounded-xl bg-sky-100 px-3 py-2.5 font-medium wrap-anywhere"
                :title="thirdLabel ?? ''"
            >
                <template v-if="thirdLabel">
                    Tercera opción ({{ pointsLabel(3) }}):
                    {{ thirdLabel }}
                </template>
                <template v-else> Elige tercera opción </template>
            </p>
        </div>

        <div
            v-if="hasErrors || connectionError"
            ref="errorBox"
            tabindex="-1"
            class="mb-3"
        >
            <AlertError
                title="No hemos podido guardar tu voto"
                :errors="
                    connectionError ? [connectionError] : Object.values(errors)
                "
            />
            <button
                v-if="errors.original_vote"
                type="button"
                class="mt-2 min-h-11 font-bold text-brand-ink"
                @click="emit('reload')"
            >
                Descartar mi edición y ver el voto actual
            </button>
        </div>

        <p role="status" class="sr-only">
            {{ processing ? 'Guardando el voto…' : '' }}
        </p>

        <button
            type="button"
            :disabled="!canSubmit || processing"
            class="vote-premium-primary w-full rounded-xl bg-brand px-4 py-3 text-base font-black text-white transition-[background-color,box-shadow,transform] duration-200 hover:bg-brand-hover hover:shadow-lg hover:shadow-violet-500/20 focus-visible:ring-4 focus-visible:ring-brand/40 focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-zinc-100 disabled:text-zinc-700 disabled:shadow-none disabled:hover:bg-zinc-100 motion-safe:active:scale-[0.99] sm:py-3.5"
            @click="emit('submit')"
        >
            <span class="sm:hidden">
                {{ buttonLabel }}
                <span v-if="!processing" class="ml-1 opacity-75">
                    ({{ selectedCount }}/{{ requiredCount }})
                </span>
            </span>
            <span class="hidden sm:inline">
                {{
                    processing
                        ? 'Guardando...'
                        : buttonLabel === 'Confirmar votos'
                          ? 'Confirmar mis votos'
                          : buttonLabel === 'Confirmar voto'
                            ? 'Confirmar mi voto'
                            : buttonLabel
                }}
            </span>
        </button>
        <button
            v-if="hasPreviousVote"
            type="button"
            :disabled="processing"
            class="mt-2 w-full rounded-xl px-4 py-2 text-sm font-semibold text-brand-ink hover:underline disabled:opacity-50"
            @click="emit('cancel')"
        >
            Cancelar cambios
        </button>
    </div>
</template>
