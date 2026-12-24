<script setup lang="ts">
import { CheckCircle2, Pencil } from '@lucide/vue';
import { nextTick, onMounted, ref } from 'vue';

import PushOptIn from '@/components/PushOptIn.vue';
import { focusWasLost } from '@/lib/focus';
import {
    meetupAnswerClass,
    meetupAnswerLabel,
    meetupTimeLabel,
} from '@/lib/meetup-public';
import { pushDescription } from '@/lib/push-copy';
import type { MeetupActivity, MeetupOwnResponse } from '@/types/meetup-public';

const props = defineProps<{
    activities: MeetupActivity[];
    ownResponse: MeetupOwnResponse;
    justSaved: boolean;
    acceptingResponses: boolean;
    cancelled: boolean;
    responseDeadline: string | null;
    /** Aviso de notificaciones debajo de la respuesta, si toca. */
    push?: { public_key: string; url: string } | null;
}>();

const emit = defineEmits<{
    edit: [];
}>();

const editResponseButton = ref<HTMLButtonElement | null>(null);

defineExpose({ editButton: editResponseButton });

// Al guardar, el formulario desaparece y el foco caía al principio de la
// página: llevarlo al aviso de respuesta guardada.
const savedHeading = ref<HTMLHeadingElement | null>(null);

onMounted(async () => {
    if (!props.justSaved) return;

    await nextTick();

    if (focusWasLost()) savedHeading.value?.focus({ preventScroll: true });
});
</script>

<template>
    <section
        class="vote-premium-panel mt-4 rounded-2xl border bg-white p-4 sm:p-6"
    >
        <div class="text-center">
            <span
                class="mx-auto flex size-12 items-center justify-center rounded-full bg-violet-100 text-brand-ink"
                :class="{ 'meetup-saved-pop': justSaved }"
            >
                <CheckCircle2 class="size-7" aria-hidden="true" />
            </span>
            <div role="status">
                <h2
                    ref="savedHeading"
                    tabindex="-1"
                    class="mt-2 text-xl font-black"
                >
                    {{ justSaved ? '¡Respuesta guardada!' : 'Tu respuesta' }}
                </h2>
            </div>
        </div>

        <div class="mt-3 space-y-2">
            <div
                v-for="activity in activities"
                :key="activity.key"
                class="flex items-center gap-2 rounded-xl border border-violet-100 bg-[#faf8fc] p-2.5"
            >
                <component
                    :is="activity.icon"
                    class="size-5 shrink-0 text-brand-ink"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold">
                        {{ activity.label }}
                    </p>
                    <p class="text-xs text-zinc-600">
                        {{ meetupTimeLabel(activity.time) }}
                    </p>
                </div>
                <span
                    class="shrink-0 rounded-full px-3 py-1 text-xs font-bold"
                    :class="meetupAnswerClass(ownResponse[activity.key])"
                >
                    {{ meetupAnswerLabel(ownResponse[activity.key]) }}
                </span>
            </div>
        </div>

        <p
            v-if="ownResponse.comment"
            class="mt-4 rounded-xl bg-violet-50 p-3 text-sm wrap-anywhere whitespace-pre-line text-violet-900"
        >
            {{ ownResponse.comment }}
        </p>

        <button
            v-if="acceptingResponses"
            ref="editResponseButton"
            type="button"
            class="vote-premium-outline mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border px-4 py-3 font-bold text-brand-ink"
            @click="emit('edit')"
        >
            <Pencil class="size-4" aria-hidden="true" />
            Modificar mi respuesta
        </button>

        <p
            v-else
            class="mt-3 rounded-xl bg-zinc-100 p-3 text-center text-sm font-medium"
        >
            {{
                cancelled
                    ? 'La sesión está cancelada.'
                    : 'Las confirmaciones están cerradas.'
            }}
        </p>

        <p
            v-if="responseDeadline && acceptingResponses"
            class="mt-2 text-center text-xs text-zinc-600"
        >
            Puedes modificar tu respuesta hasta el
            {{ responseDeadline }} h.
        </p>

        <PushOptIn
            v-if="push"
            :public-key="push.public_key"
            :url="push.url"
            :description="pushDescription('attendance')"
        />
    </section>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .meetup-saved-pop {
        animation: meetup-saved-pop 420ms ease-out both;
    }
}

@keyframes meetup-saved-pop {
    0% {
        transform: scale(0.82);
        opacity: 0.6;
    }
    65% {
        transform: scale(1.08);
        opacity: 1;
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}
</style>
