<script setup lang="ts">
import { computed } from 'vue';
import { CalendarClock } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { today } from '@/lib/local-date';
import { playMeetupDate } from '@/lib/play-form';

export interface PlayMeetupOption {
    id: number;
    name: string;
    starts_on: string;
}

/*
| ¿De qué sesión sin votación es la partida? Sale en el enlace de sus
| invitados, así que nunca se asocia sola: si la fecha coincide con una
| única sesión, se sugiere y quien registra la acepta con un toque.
| Si la sesión elegida es de otro día, se avisa sin impedirlo (una partida
| puede terminar pasada la medianoche) y se ofrece usar su fecha.
*/
const props = defineProps<{
    options: PlayMeetupOption[];
    error?: string;
    inputId?: string;
}>();

const meetupId = defineModel<number | null>({ required: true });
const date = defineModel<string>('date', { required: true });

const currentDay = today();
const shortDate = (value: string) => playMeetupDate(value, currentDay);

const suggestion = computed(() => {
    if (meetupId.value !== null) return null;
    const sameDay = props.options.filter((m) => m.starts_on === date.value);

    return sameDay.length === 1 ? sameDay[0] : null;
});

const otherDay = computed(() => {
    const selected = props.options.find((m) => m.id === meetupId.value);

    return selected && date.value && selected.starts_on !== date.value
        ? selected
        : null;
});

const id = computed(() => props.inputId ?? 'play-meetup');
</script>

<template>
    <div v-if="options.length" class="min-w-0">
        <label :for="id" class="block text-sm font-bold">
            ¿De qué sesión?
        </label>
        <select
            :id="id"
            v-model="meetupId"
            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3"
        >
            <option :value="null">De ninguna sesión</option>
            <option
                v-for="option in options"
                :key="option.id"
                :value="option.id"
            >
                {{ option.name }} · {{ shortDate(option.starts_on) }}
            </option>
        </select>
        <button
            v-if="suggestion"
            type="button"
            class="mt-2 min-h-11 text-left text-sm font-bold text-brand-ink underline underline-offset-2 dark:text-highlight-ink"
            @click="meetupId = suggestion.id"
        >
            ¿Es de «{{ suggestion.name }}»? Asociarla
        </button>
        <div
            v-if="otherDay"
            class="premium-panel mt-2 rounded-xl px-3 py-2"
            role="status"
        >
            <p class="flex gap-2 text-sm leading-5">
                <CalendarClock
                    class="mt-0.5 size-4 shrink-0 text-amber-600 dark:text-amber-400"
                    aria-hidden="true"
                />
                <span>
                    La sesión fue el {{ shortDate(otherDay.starts_on) }} y la
                    partida tiene fecha del {{ shortDate(date) }}. Si terminó
                    otro día, puedes dejarla así.
                </span>
            </p>
            <button
                type="button"
                class="mt-1 min-h-11 text-left text-sm font-bold text-brand-ink underline underline-offset-2 dark:text-highlight-ink"
                @click="date = otherDay.starts_on"
            >
                Usar la fecha de la sesión ({{ shortDate(otherDay.starts_on) }})
            </button>
        </div>
        <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
            Así sale en el enlace de los invitados de esa sesión.
        </p>
        <InputError :message="error" />
    </div>
</template>
