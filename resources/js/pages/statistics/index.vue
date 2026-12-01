<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface GameSummary {
    id: number;
    name: string;
    image_url: string | null;
    times_played: number;
    last_played_at: string | null;
}

interface UnpickedGame extends GameSummary {
    last_poll_id: number;
    poll_count: number;
}

interface Summary {
    total_plays: number;
    games_count: number;
    games_with_plays: number;
    games_without_plays: number;
}

const props = defineProps<{
    summary: Summary;
    mostPlayed: GameSummary[];
    unpickedGames: UnpickedGame[];
}>();

const page = usePage();

const brokenCoverIds = ref<number[]>([]);
const markCoverBroken = (id: number) => {
    if (!brokenCoverIds.value.includes(id)) brokenCoverIds.value.push(id);
};

const formatDate = (date: string | null): string => {
    if (!date) return 'Sin fecha';
    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric', month: 'short', year: 'numeric',
    }).format(new Date(`${date.slice(0, 10)}T12:00:00`));
};

const counters = [
    { key: 'games_count', label: 'Juegos activos en colección', href: '/games' },
    { key: 'total_plays', label: 'Partidas registradas', href: '/plays' },
    { key: 'games_with_plays', label: 'Juegos con partidas', href: '/games?played=yes' },
    { key: 'games_without_plays', label: 'Juegos sin partidas registradas', href: '/games?played=no' },
] as const;
</script>

<template>
    <Head title="Estadísticas" />
    <AppLayout>
        <div class="mx-auto w-full max-w-7xl px-4 pt-6 pb-24 sm:px-6">
            <h1 class="text-2xl font-bold text-zinc-900 dark:text-zinc-100 sm:text-3xl">
                Estadísticas
            </h1>

            <section aria-label="Resumen" class="mt-7 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Link
                    v-for="counter in counters"
                    :key="counter.key"
                    :href="counter.href"
                    class="rounded-2xl border border-zinc-200 bg-white p-4 transition hover:border-[#5200FF] hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#5200FF] dark:border-zinc-800 dark:bg-zinc-950 sm:p-5"
                >
                    <p class="text-3xl font-black text-[#5200FF] dark:text-[#CCFF00]">{{ props.summary[counter.key] }}</p>
                    <p class="mt-2 text-sm font-semibold leading-snug text-zinc-700 dark:text-zinc-300">{{ counter.label }}</p>
                </Link>
            </section>

            <div class="mt-8 grid gap-6 lg:grid-cols-2">
                <section class="min-w-0 rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-black">Los más jugados</h2>
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Tus 10 juegos con más partidas registradas.</p>
                        </div>
                        <Link href="/plays" class="text-sm font-bold text-[#5200FF] hover:underline dark:text-[#CCFF00]">Ver historial</Link>
                    </div>
                    <ol v-if="mostPlayed.length" class="mt-5 space-y-2">
                        <li v-for="(game, index) in mostPlayed" :key="game.id" class="flex items-center gap-3 rounded-xl bg-zinc-50 p-2.5 dark:bg-zinc-900">
                            <span class="w-5 shrink-0 text-center text-sm font-black text-zinc-500">{{ index + 1 }}</span>
                            <div class="flex h-14 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                <img v-if="game.image_url && !brokenCoverIds.includes(game.id)" :src="game.image_url" :alt="`Portada de ${game.name}`" loading="lazy" class="h-full w-full object-contain" @error="markCoverBroken(game.id)" />
                                <span v-else aria-hidden="true">🎲</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <Link :href="`/games/${game.id}?from=statistics`" class="rounded-sm font-bold wrap-anywhere text-zinc-900 hover:text-[#5200FF] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#5200FF] dark:text-zinc-100 dark:hover:text-[#CCFF00] dark:focus-visible:outline-[#CCFF00]">{{ game.name }}</Link>
                                <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Última: {{ formatDate(game.last_played_at) }}</p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-xl font-black text-[#5200FF] dark:text-[#CCFF00]">{{ game.times_played }}</p>
                                <p class="text-xs text-zinc-500">{{ game.times_played === 1 ? 'partida' : 'partidas' }}</p>
                            </div>
                        </li>
                    </ol>
                    <p v-else class="mt-5 rounded-xl bg-zinc-50 p-4 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">Todavía no has registrado partidas de los juegos de tu colección.</p>
                </section>

                <section class="min-w-0 rounded-2xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-950 sm:p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-black">Juegos por volver a proponer</h2>
                            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">Candidatos de votaciones resueltas que nunca han ganado y siguen sin partidas registradas.</p>
                        </div>
                        <Link href="/polls/create?back=%2Fstatistics" class="text-sm font-bold text-[#5200FF] hover:underline dark:text-[#CCFF00]">Nueva votación</Link>
                    </div>
                    <ul v-if="unpickedGames.length" class="mt-5 space-y-2">
                        <li v-for="game in unpickedGames" :key="game.id" class="flex items-center gap-3 rounded-xl bg-zinc-50 p-2.5 dark:bg-zinc-900">
                            <div class="flex h-12 w-10 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                <img v-if="game.image_url && !brokenCoverIds.includes(game.id)" :src="game.image_url" :alt="`Portada de ${game.name}`" loading="lazy" class="h-full w-full object-contain" @error="markCoverBroken(game.id)" />
                                <span v-else aria-hidden="true">🎲</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <Link :href="`/games/${game.id}?from=statistics`" class="rounded-sm font-bold wrap-anywhere text-zinc-900 hover:text-[#5200FF] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#5200FF] dark:text-zinc-100 dark:hover:text-[#CCFF00] dark:focus-visible:outline-[#CCFF00]">{{ game.name }}</Link>
                                <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ game.poll_count }} {{ game.poll_count === 1 ? 'vez' : 'veces' }} como candidato
                                    <span aria-hidden="true"> · </span>
                                    <Link :href="`/polls/${game.last_poll_id}?back=%2Fstatistics`" class="font-semibold text-[#5200FF] hover:underline dark:text-[#CCFF00]" :aria-label="`Ver última votación de ${game.name}`">Ver votación</Link>
                                </p>
                                <Link
                                    :href="`/polls/create?game_id=${game.id}&back=%2Fstatistics`"
                                    :aria-label="`Volver a proponer ${game.name}`"
                                    class="inline-flex min-h-11 items-center text-sm font-bold text-[#5200FF] hover:underline dark:text-[#CCFF00]"
                                >
                                    Volver a proponer
                                </Link>
                            </div>
                        </li>
                    </ul>
                    <p v-else class="mt-5 rounded-xl bg-zinc-50 p-4 text-sm text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">Todavía no hay juegos pendientes de volver a proponer.</p>
                </section>
            </div>
        </div>
        <ScrollToTopProgress
            :position-context="`statistics:${page.props.auth.user?.id}`"
            compact-on-mobile
        />
    </AppLayout>
</template>
