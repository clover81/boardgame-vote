<script setup lang="ts">
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';

export interface PlayMeetupOption {
    id: number;
    name: string;
    starts_on: string;
}

/*
| ¿De qué quedada sin votación es la partida? Sale en el enlace de sus
| invitados, así que nunca se asocia sola: si la fecha coincide con una
| única quedada, se sugiere y quien registra la acepta con un toque.
*/
const props = defineProps<{
    options: PlayMeetupOption[];
    date: string;
    error?: string;
    inputId?: string;
}>();

const meetupId = defineModel<number | null>({ required: true });

const shortDate = (date: string) =>
    new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short' }).format(
        new Date(`${date}T12:00:00`),
    );

const suggestion = computed(() => {
    if (meetupId.value !== null) return null;
    const sameDay = props.options.filter((m) => m.starts_on === props.date);

    return sameDay.length === 1 ? sameDay[0] : null;
});

const id = computed(() => props.inputId ?? 'play-meetup');
</script>

<template>
    <div v-if="options.length" class="min-w-0">
        <label :for="id" class="block text-sm font-bold">
            ¿De qué quedada?
        </label>
        <select
            :id="id"
            v-model="meetupId"
            class="premium-control mt-2 min-h-11 w-full min-w-0 rounded-xl px-3 py-3"
        >
            <option :value="null">De ninguna quedada</option>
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
        <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
            Así sale en el enlace de los invitados de esa quedada.
        </p>
        <InputError :message="error" />
    </div>
</template>
