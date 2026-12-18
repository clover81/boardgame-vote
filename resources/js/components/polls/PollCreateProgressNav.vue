<script setup lang="ts">
defineProps<{
    collectionCount: number;
    playerCount: number;
    candidateCount: number;
}>();
</script>

<template>
    <!-- Resumen persistente de la preparación de la votación. -->
    <nav
        aria-label="Progreso de creación de la votación"
        class="sticky top-2 z-30 mt-4 min-w-0 rounded-2xl border border-zinc-200 bg-white/95 p-2 shadow-md backdrop-blur sm:mt-6 sm:p-3 dark:border-zinc-700 dark:bg-zinc-950/95"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-1 text-xs font-bold sm:flex-nowrap sm:gap-2 sm:text-sm"
        >
            <div
                class="flex shrink-0 items-center gap-0.5 whitespace-nowrap sm:min-w-0 sm:flex-1 sm:gap-2"
            >
                <a
                    href="#poll-collections"
                    class="shrink-0 rounded-full px-1.5 py-3 transition hover:opacity-80 sm:px-3"
                    :class="
                        collectionCount
                            ? 'bg-violet-100 text-brand-ink dark:bg-violet-950 dark:text-violet-200'
                            : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                    "
                >
                    <span class="sm:hidden"
                        >{{ collectionCount ? '✓' : '1' }} Colec. ·
                        {{ collectionCount }}</span
                    >
                    <span class="hidden sm:inline"
                        >{{ collectionCount ? '✓' : '1' }}
                        Colecciones ·
                        {{ collectionCount }}</span
                    >
                </a>
                <a
                    href="#poll-players"
                    class="shrink-0 rounded-full px-1.5 py-3 transition hover:opacity-80 sm:px-3"
                    :class="
                        playerCount >= 2
                            ? 'bg-violet-100 text-brand-ink dark:bg-violet-950 dark:text-violet-200'
                            : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                    "
                >
                    <span class="sm:hidden"
                        >{{ playerCount >= 2 ? '✓' : '2' }} Jug. ·
                        {{ playerCount }}</span
                    >
                    <span class="hidden sm:inline"
                        >{{ playerCount >= 2 ? '✓' : '2' }} Jugadores ·
                        {{ playerCount }}</span
                    >
                </a>
                <a
                    :href="
                        playerCount >= 2 ? '#poll-candidates' : '#poll-players'
                    "
                    class="shrink-0 rounded-full px-1.5 py-3 transition hover:opacity-80 sm:px-3"
                    :class="
                        candidateCount
                            ? 'bg-violet-100 text-brand-ink dark:bg-violet-950 dark:text-violet-200'
                            : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'
                    "
                >
                    {{ candidateCount ? '✓' : '3' }} Juegos ·
                    {{ candidateCount }}
                </a>
            </div>
            <a
                href="#poll-review"
                class="shrink-0 rounded-lg bg-violet-100 px-2 py-3 whitespace-nowrap text-brand-ink hover:bg-violet-200 dark:bg-zinc-800 dark:text-highlight-ink dark:hover:bg-zinc-700"
            >
                Revisar ↓
            </a>
        </div>
    </nav>
</template>
