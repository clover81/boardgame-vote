<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronDown, Layers3, Puzzle, Clock } from '@lucide/vue';
import { computed } from 'vue';

type Kind = 'games' | 'expansions' | 'pending';

interface BggItem {
    id?: number;
    bgg_id?: number;
    game_id?: number;
    name?: string;
    base_game?: string;
    reason?: string;
    reused?: boolean;
}

const props = defineProps<{
    kind: Kind;
    count: number;
    entries?: BggItem[];
    hasReport: boolean;
}>();

const titles: Record<Kind, string> = {
    games: 'Juegos añadidos a la colección',
    expansions: 'Expansiones añadidas a la colección',
    pending: 'Expansiones pendientes',
};

const title = computed(() => titles[props.kind]);
const items = computed(() => props.entries ?? []);

const advice = (reason: string): string => {
    if (
        reason.includes('El juego base no pertenece') ||
        reason.includes('No se encontró un juego base')
    ) {
        return 'Si todavía tienes la expansión, revisa que también posees su juego base en BGG. Si ya no tienes la expansión, retírala de BGG. Después vuelve a sincronizar.';
    }

    if (reason.includes('varios juegos base')) {
        return 'BGG relaciona esta expansión con varios juegos base. Revisa cuál corresponde antes de volver a importar.';
    }

    if (reason.includes('no devolvió detalles')) {
        return 'BGG no ha facilitado todos los datos. Puedes volver a sincronizar más adelante.';
    }

    return 'Revisa la expansión y su juego base antes de intentar otra sincronización.';
};
</script>

<template>
    <details class="premium-card group min-w-0 rounded-xl">
        <summary
            class="flex min-w-0 cursor-pointer list-none items-center justify-between gap-2 p-3 focus-visible:rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#5200FF] sm:p-4 dark:focus-visible:outline-[#CCFF00] [&::-webkit-details-marker]:hidden"
        >
            <component
                :is="
                    kind === 'games'
                        ? Layers3
                        : kind === 'expansions'
                          ? Puzzle
                          : Clock
                "
                class="size-5 shrink-0 text-violet-600 dark:text-violet-300"
                aria-hidden="true"
            />
            <span
                class="flex min-w-0 flex-1 items-center justify-between gap-2 @min-[38rem]/collections:flex-col @min-[38rem]/collections:items-start"
            >
                <span class="premium-metadata text-xs leading-5 font-semibold">
                    {{ title }}
                </span>
                <span
                    class="premium-heading shrink-0 text-2xl font-black tabular-nums"
                >
                    {{ count }}
                </span>
            </span>
            <ChevronDown
                class="premium-metadata size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                aria-hidden="true"
            />
        </summary>

        <div class="premium-divider border-t px-3 pt-3 pb-3 sm:px-4">
            <p
                v-if="!hasReport && count > 0"
                class="text-sm leading-6 text-zinc-600 dark:text-zinc-300"
            >
                Esta sincronización es anterior al registro detallado. Se
                conservó la cantidad, pero no los nombres. El desglose estará
                disponible en la próxima sincronización.
            </p>

            <p
                v-else-if="!items.length"
                class="text-sm text-zinc-600 dark:text-zinc-300"
            >
                No hay elementos que mostrar.
            </p>

            <ul v-else class="max-h-80 space-y-3 overflow-y-auto pr-1">
                <li
                    v-for="(item, index) in items"
                    :key="`${item.bgg_id ?? 'item'}-${index}`"
                    class="min-w-0 border-b border-zinc-200 pb-3 last:border-0 last:pb-0 dark:border-zinc-700"
                >
                    <Link
                        v-if="kind === 'games' && item.id"
                        :href="`/games/${item.id}`"
                        class="font-semibold text-violet-700 underline underline-offset-2 dark:text-violet-300"
                    >
                        {{ item.name || 'Juego sin nombre' }}
                    </Link>

                    <Link
                        v-else-if="kind === 'expansions' && item.game_id"
                        :href="`/games/${item.game_id}`"
                        class="font-semibold text-violet-700 underline underline-offset-2 dark:text-violet-300"
                    >
                        {{ item.name || 'Expansión sin nombre' }}
                    </Link>

                    <p v-else class="font-semibold wrap-break-word">
                        {{ item.name || 'Elemento sin nombre' }}
                    </p>

                    <p
                        v-if="kind === 'expansions' && item.base_game"
                        class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                    >
                        Juego base: {{ item.base_game }}
                    </p>

                    <p
                        v-if="kind !== 'pending' && item.reused"
                        class="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                    >
                        Ficha existente reutilizada
                    </p>

                    <template v-if="kind === 'pending'">
                        <p
                            class="mt-2 text-sm text-zinc-600 dark:text-zinc-300"
                        >
                            Motivo: {{ item.reason || 'No especificado' }}
                        </p>
                        <p
                            class="mt-2 text-sm leading-6 text-amber-800 dark:text-amber-200"
                        >
                            {{ advice(item.reason ?? '') }}
                        </p>
                    </template>
                </li>
            </ul>

            <p
                v-if="kind === 'pending' && count > 0"
                class="mt-3 text-xs leading-5 text-zinc-500 dark:text-zinc-400"
            >
                Para volver a revisar estas expansiones, utiliza «Sincronizar
                con BGG». La consulta sin importar no cambia este resultado.
            </p>
        </div>
    </details>
</template>
