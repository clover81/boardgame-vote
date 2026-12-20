<script setup lang="ts">
import type { SuggestionPlayerFilter } from './types';

defineProps<{
    expectedPlayers: number;
    playerOptions: number;
    playerCount: number;
    control: string;
}>();

const playerFilter = defineModel<SuggestionPlayerFilter>('playerFilter', {
    required: true,
});
const duration = defineModel<string>('duration', { required: true });
const difficulty = defineModel<string>('difficulty', { required: true });
const mode = defineModel<string>('mode', { required: true });
const idealOnly = defineModel<boolean>('idealOnly', { required: true });
</script>

<template>
    <details class="mt-2 rounded-xl border border-zinc-200 p-2.5">
        <summary
            class="flex min-h-9 cursor-pointer items-center text-sm font-bold text-brand-ink"
        >
            Filtros
        </summary>
        <div class="grid grid-cols-2 gap-2">
            <label class="min-w-0 text-xs font-bold"
                >Jugadores
                <select v-model="playerFilter" :class="control">
                    <option value="auto">
                        {{
                            expectedPlayers
                                ? `Previstos (${expectedPlayers})`
                                : 'Según asistencia'
                        }}
                    </option>
                    <option value="all">Cualquiera</option>
                    <option
                        v-for="count in playerOptions"
                        :key="count"
                        :value="count"
                    >
                        {{ count }}
                    </option>
                </select>
            </label>
            <label class="min-w-0 text-xs font-bold"
                >Duración máxima
                <select v-model="duration" :class="control">
                    <option value="all">Cualquiera</option>
                    <option
                        v-for="limit in [30, 60, 90, 120, 180]"
                        :key="limit"
                        :value="String(limit)"
                    >
                        {{ limit }} min
                    </option>
                </select>
            </label>
            <label class="min-w-0 text-xs font-bold"
                >Dificultad
                <select v-model="difficulty" :class="control">
                    <option value="all">Cualquiera</option>
                    <option value="easy">Ligero</option>
                    <option value="medium">Medio</option>
                    <option value="hard">Experto</option>
                </select>
            </label>
            <label class="min-w-0 text-xs font-bold"
                >Modalidad
                <select v-model="mode" :class="control">
                    <option value="all">Cualquiera</option>
                    <option value="competitive">Competitivo</option>
                    <option value="cooperative">Cooperativo</option>
                    <option value="semi_cooperative">Semicooperativo</option>
                    <option value="unknown">Sin clasificar</option>
                </select>
            </label>
        </div>
        <label
            v-if="playerCount"
            class="mt-2 flex min-h-11 items-center gap-2 text-sm"
        >
            <input
                v-model="idealOnly"
                type="checkbox"
                class="size-4 accent-brand"
            />
            Solo ideales a {{ playerCount }}
        </label>
    </details>
</template>
