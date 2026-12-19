<script setup lang="ts">
import { CheckCircle2, MessageSquare } from '@lucide/vue';
import { computed, ref } from 'vue';

import AlertError from '@/components/AlertError.vue';
import { meetupAnswerChoices, meetupTimeLabel } from '@/lib/meetup-public';
import type {
    MeetupActivity,
    MeetupActivityKey,
    MeetupAnswer,
} from '@/types/meetup-public';

defineProps<{
    activities: MeetupActivity[];
    hasResponded: boolean;
    responseDeadline: string | null;
    answeredCount: number;
    ready: boolean;
    processing: boolean;
    /** Otra petición en curso (asistencia o propuestas). */
    busy: boolean;
    hasErrors: boolean;
    errors: Record<string, string>;
    networkError: string;
}>();

const firstGame = defineModel<MeetupAnswer>('firstGame', { required: true });
const secondGame = defineModel<MeetupAnswer>('secondGame', { required: true });
const dinner = defineModel<MeetupAnswer>('dinner', { required: true });
const comment = defineModel<string>('comment', { required: true });

const answers = computed(
    () =>
        ({
            first_game: firstGame,
            second_game: secondGame,
            dinner,
        }) satisfies Record<MeetupActivityKey, unknown>,
);

const emit = defineEmits<{
    submit: [];
    reload: [];
    cancel: [];
}>();

const questionsHeading = ref<HTMLHeadingElement | null>(null);

defineExpose({ heading: questionsHeading });
</script>

<template>
    <form
        class="vote-premium-panel mt-3 space-y-3 rounded-2xl border bg-white p-3 sm:p-5"
        @submit.prevent="emit('submit')"
    >
        <section aria-labelledby="meetup-questions">
            <h2
                id="meetup-questions"
                ref="questionsHeading"
                tabindex="-1"
                class="text-xl font-black"
            >
                {{ hasResponded ? 'Modifica tu asistencia' : '¿Te apuntas?' }}
            </h2>
            <p class="mt-1 text-sm text-zinc-600">
                Cuéntanos a qué partes del plan puedes venir.
            </p>
            <p
                v-if="responseDeadline"
                class="mt-2 text-xs font-medium text-zinc-700"
            >
                {{
                    hasResponded
                        ? 'Puedes modificar tu respuesta hasta el'
                        : 'Confirma antes del'
                }}
                {{ responseDeadline }} h.
            </p>

            <p class="mt-3 text-xs font-semibold text-zinc-600" role="status">
                {{ answeredCount }} de {{ activities.length }} opciones
                respondidas
            </p>
            <div
                class="mt-2 h-2 overflow-hidden rounded-full bg-violet-100"
                aria-hidden="true"
            >
                <div
                    class="h-full rounded-full bg-brand"
                    :style="{
                        width: `${(answeredCount / activities.length) * 100}%`,
                    }"
                />
            </div>

            <fieldset
                v-for="activity in activities"
                :key="activity.key"
                :disabled="processing"
                class="mt-3 min-w-0 rounded-xl border border-violet-100 bg-[#faf8fc] p-2.5 disabled:opacity-70 sm:p-3"
            >
                <legend class="sr-only">
                    {{ activity.label }}
                </legend>

                <div class="flex items-center gap-3">
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-violet-100 text-brand-ink sm:size-10"
                    >
                        <component
                            :is="activity.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <div>
                        <p class="font-bold">
                            {{ activity.label }}
                        </p>
                        <p class="text-xs text-zinc-600">
                            {{ meetupTimeLabel(activity.time) }}
                        </p>
                    </div>
                </div>

                <div class="mt-2 grid grid-cols-3 gap-1.5 sm:gap-2">
                    <label
                        v-for="choice in meetupAnswerChoices"
                        :key="choice.label"
                        class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center gap-1 rounded-xl border-2 px-1 py-2 text-sm font-bold focus-within:ring-2 focus-within:ring-violet-500 motion-safe:transition-colors"
                        :class="
                            answers[activity.key].value === choice.value
                                ? choice.selectedClass
                                : 'border-zinc-200 bg-white text-zinc-700'
                        "
                    >
                        <input
                            v-model="answers[activity.key].value"
                            :name="activity.key"
                            type="radio"
                            :value="choice.value"
                            class="sr-only"
                        />
                        <span
                            v-if="answers[activity.key].value === choice.value"
                            class="shrink-0"
                            aria-hidden="true"
                            >✓</span
                        >
                        {{ choice.label }}
                    </label>
                </div>
            </fieldset>
        </section>

        <section class="border-t border-violet-100 pt-3">
            <label
                class="flex items-center gap-2 text-sm font-bold"
                for="meetup-comment"
            >
                <MessageSquare
                    class="size-5 text-brand-ink"
                    aria-hidden="true"
                />
                ¿Algo que quieras comentar?
            </label>

            <textarea
                id="meetup-comment"
                v-model="comment"
                :disabled="processing"
                rows="2"
                maxlength="1000"
                placeholder="Llegaré más tarde, llevo algo para cenar..."
                class="mt-2 w-full resize-y rounded-xl border border-violet-200 bg-white px-3 py-2 text-base text-zinc-900"
            />

            <p class="mt-1 text-xs text-zinc-600">
                Opcional. Solo tú y el organizador podréis leerlo.
            </p>
        </section>

        <AlertError
            v-if="hasErrors || networkError"
            title="Revisa tu respuesta"
            :errors="[
                ...Object.values(errors),
                ...(networkError ? [networkError] : []),
            ]"
        />

        <button
            v-if="errors.response_version"
            type="button"
            class="min-h-11 w-full rounded-xl border border-violet-200 bg-white px-4 font-bold text-brand-ink"
            @click="emit('reload')"
        >
            Descartar mi edición y cargar los datos actuales
        </button>

        <button
            type="submit"
            :disabled="!ready || processing || busy"
            class="vote-premium-primary flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 py-3 font-black text-white disabled:bg-zinc-300 disabled:text-zinc-700"
        >
            <CheckCircle2 class="size-5" aria-hidden="true" />
            {{
                processing
                    ? 'Guardando...'
                    : hasResponded
                      ? 'Guardar cambios'
                      : 'Confirmar mi asistencia'
            }}
        </button>

        <button
            v-if="hasResponded"
            type="button"
            :disabled="processing"
            class="min-h-11 w-full rounded-xl border border-violet-200 bg-white px-4 font-bold text-brand-ink disabled:opacity-50"
            @click="emit('cancel')"
        >
            Cancelar cambios
        </button>

        <p class="text-center text-xs text-zinc-600">
            <span v-if="!ready"
                >Responde a todas las opciones para continuar.
            </span>
            Tu enlace es personal. Puedes modificar tus planes mientras las
            confirmaciones estén abiertas.
        </p>
    </form>
</template>
