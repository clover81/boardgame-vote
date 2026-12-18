<script setup lang="ts">
import type { BggPreview } from '@/types/collections';

defineProps<{
    preview: BggPreview;
    items: BggPreview['games'];
}>();

const tab = defineModel<'games' | 'expansions'>('tab', { required: true });
</script>

<template>
    <div class="mt-7">
        <p class="mb-4 text-sm text-zinc-500">
            Cuenta: <strong>{{ preview.username }}</strong>
        </p>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900">
                <p class="text-xs text-zinc-500">Juegos nuevos</p>
                <p class="mt-1 text-2xl font-black">
                    {{ preview.summary.games_new }}
                </p>
            </div>

            <div class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900">
                <p class="text-xs text-zinc-500">Juegos existentes</p>
                <p class="mt-1 text-2xl font-black">
                    {{ preview.summary.games_existing }}
                </p>
            </div>

            <div class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900">
                <p class="text-xs text-zinc-500">Expansiones nuevas</p>
                <p class="mt-1 text-2xl font-black">
                    {{ preview.summary.expansions_new }}
                </p>
            </div>

            <div class="rounded-xl bg-zinc-100 p-4 dark:bg-zinc-900">
                <p class="text-xs text-zinc-500">Expansiones existentes</p>
                <p class="mt-1 text-2xl font-black">
                    {{ preview.summary.expansions_existing }}
                </p>
            </div>
        </div>

        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
            Las fichas existentes se reutilizan al importar a esta colección.
        </p>

        <div class="mt-6 flex flex-wrap gap-3">
            <button
                type="button"
                class="rounded-lg px-4 py-2 text-sm font-bold"
                :class="
                    tab === 'games'
                        ? 'bg-brand text-white'
                        : 'bg-zinc-100 text-zinc-700'
                "
                :aria-pressed="tab === 'games'"
                @click="tab = 'games'"
            >
                Juegos ({{ preview.summary.games }})
            </button>

            <button
                type="button"
                class="rounded-lg px-4 py-2 text-sm font-bold"
                :class="
                    tab === 'expansions'
                        ? 'bg-brand text-white'
                        : 'bg-zinc-100 text-zinc-700'
                "
                :aria-pressed="tab === 'expansions'"
                @click="tab = 'expansions'"
            >
                Expansiones ({{ preview.summary.expansions }})
            </button>
        </div>

        <div
            :key="tab"
            :tabindex="items.length ? 0 : undefined"
            role="region"
            :aria-label="
                tab === 'games' ? 'Juegos de BGG' : 'Expansiones de BGG'
            "
            class="mt-4 max-h-96 overflow-y-auto rounded-xl border border-zinc-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-zinc-700"
        >
            <p
                v-if="!items.length"
                class="px-4 py-5 text-sm text-zinc-600 dark:text-zinc-400"
            >
                {{
                    tab === 'games'
                        ? 'BGG no ha devuelto juegos para esta colección.'
                        : 'BGG no ha devuelto expansiones para esta colección.'
                }}
            </p>
            <div
                v-for="item in items"
                :key="item.bgg_id"
                class="flex flex-col items-start gap-2 border-b border-zinc-100 px-4 py-3 last:border-0 sm:flex-row sm:items-center sm:justify-between sm:gap-3 dark:border-zinc-800"
            >
                <div class="min-w-0">
                    <p class="text-sm font-semibold wrap-break-word">
                        {{ item.name }}
                    </p>
                    <p class="text-xs text-zinc-500">
                        BGG ID: {{ item.bgg_id }}
                    </p>
                </div>

                <span
                    class="shrink-0 rounded-full px-3 py-1 text-xs font-bold"
                    :class="
                        item.status === 'existing'
                            ? 'bg-emerald-100 text-emerald-800'
                            : 'bg-violet-100 text-violet-800'
                    "
                >
                    {{
                        item.status === 'existing'
                            ? 'Ficha existente'
                            : 'Ficha nueva'
                    }}
                </span>
            </div>
        </div>
    </div>
</template>
