<script setup lang="ts">
import { computed } from 'vue';
import { RotateCcw } from '@lucide/vue';
import type { PlayResult } from '@/lib/play-results';

const props = defineProps<{
    offer: { gameName: string | null; result: PlayResult };
    players: { id: number; name: string }[];
}>();

defineEmits<{ keep: [] }>();

const what = computed(() => {
    const { result } = props.offer;
    if (result.teamResult !== null) {
        return result.teamResult === 'won'
            ? 'victoria del equipo'
            : 'derrota del equipo';
    }

    const names = props.players
        .filter((player) => result.winners.includes(player.id))
        .map((player) => player.name);

    return names.length === 1
        ? `ganador: ${names[0]}`
        : `ganadores: ${names.join(', ')}`;
});
</script>

<template>
    <div
        class="premium-panel flex flex-wrap items-center justify-between gap-2 rounded-2xl px-4 py-3"
        role="status"
    >
        <p class="premium-metadata min-w-0 flex-1 text-sm leading-5">
            Al cambiar de juego se ha quitado el resultado{{
                offer.gameName ? ` de ${offer.gameName}` : ''
            }}
            ({{ what }}).
        </p>
        <button
            type="button"
            class="premium-outline inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-bold"
            @click="$emit('keep')"
        >
            <RotateCcw class="size-4 shrink-0" aria-hidden="true" />
            Conservarlo
        </button>
    </div>
</template>
