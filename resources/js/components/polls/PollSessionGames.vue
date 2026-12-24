<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';

type PollStatus = 'draft' | 'open' | 'closed';

defineProps<{
    status: PollStatus;
    /** 1 o 2 cuando la votación es un juego de una sesión de dos. */
    sessionPosition: number | null;
    /** El otro juego de la sesión, si ya existe. */
    linkedPoll: { id: number; name: string; status: PollStatus } | null;
    linkedPollUrl: string | null;
    canAddSecondGame: boolean;
    plannedSecondGame: boolean;
    prepareSecondGameUrl: string | null;
    addSecondGameUrl: string;
}>();

const sessionStatusLabel = (item: { status: PollStatus }): string =>
    item.status === 'open'
        ? 'Votación abierta'
        : item.status === 'closed'
          ? 'Votación cerrada'
          : 'En preparación';

const statusDotClass = (status: PollStatus): string =>
    status === 'open'
        ? 'bg-emerald-500'
        : status === 'closed'
          ? 'bg-violet-500'
          : 'bg-zinc-400';
</script>

<template>
    <nav
        v-if="linkedPoll && sessionPosition"
        aria-label="Juegos de la sesión"
        class="mt-4"
    >
        <div
            class="grid grid-cols-2 gap-1 rounded-2xl bg-zinc-100 p-1 dark:bg-zinc-900"
        >
            <template v-for="slot in [1, 2]" :key="slot">
                <div
                    v-if="slot === sessionPosition"
                    aria-current="page"
                    class="min-w-0 rounded-xl bg-white px-3 py-2.5 shadow-sm ring-1 ring-violet-200 dark:bg-zinc-800 dark:ring-violet-800"
                >
                    <p
                        class="text-base font-black text-brand-ink dark:text-highlight-ink"
                    >
                        Juego&nbsp;{{ slot }}
                    </p>
                    <p
                        class="mt-0.5 flex items-center gap-1.5 text-sm font-semibold text-zinc-700 dark:text-zinc-200"
                    >
                        <span
                            aria-hidden="true"
                            class="size-2 shrink-0 rounded-full"
                            :class="statusDotClass(status)"
                        />
                        {{ sessionStatusLabel({ status }) }}
                    </p>
                </div>
                <Link
                    v-else
                    :href="linkedPollUrl ?? undefined"
                    class="min-w-0 rounded-xl px-3 py-2.5 transition hover:bg-white/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:bg-zinc-800/60"
                >
                    <p
                        class="flex items-center justify-between gap-1 text-base font-bold text-zinc-700 dark:text-zinc-200"
                    >
                        <span>Juego&nbsp;{{ slot }}</span>
                        <ChevronRight
                            class="size-4 shrink-0 text-zinc-400"
                            aria-hidden="true"
                        />
                    </p>
                    <p
                        class="mt-0.5 flex items-center gap-1.5 text-sm text-zinc-600 dark:text-zinc-400"
                    >
                        <span
                            aria-hidden="true"
                            class="size-2 shrink-0 rounded-full"
                            :class="statusDotClass(linkedPoll.status)"
                        />
                        {{ sessionStatusLabel(linkedPoll) }}
                    </p>
                </Link>
            </template>
        </div>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
            Cada juego tiene su propia votación.
        </p>
    </nav>

    <section
        v-if="
            !linkedPoll &&
            (sessionPosition || canAddSecondGame || plannedSecondGame)
        "
        aria-label="Información de la sesión"
        class="mt-4 rounded-2xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/20"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <p
                class="text-sm font-black text-brand-ink dark:text-highlight-ink"
            >
                {{
                    sessionPosition || plannedSecondGame
                        ? `Juego ${sessionPosition ?? 1} de 2`
                        : 'Votación individual'
                }}
            </p>

            <span
                v-if="
                    prepareSecondGameUrl ||
                    (plannedSecondGame && canAddSecondGame)
                "
                class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900 dark:bg-amber-950 dark:text-amber-200"
            >
                Juego 2 pendiente
            </span>
        </div>

        <Link
            v-if="prepareSecondGameUrl"
            :href="prepareSecondGameUrl"
            class="premium-primary mt-3 inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-center text-sm font-bold"
        >
            Preparar votación de la segunda partida
        </Link>

        <template v-else-if="canAddSecondGame">
            <p class="mt-2 text-sm leading-6 text-zinc-700 dark:text-zinc-300">
                {{
                    plannedSecondGame
                        ? 'La primera partida está preparada. Falta la votación de la segunda.'
                        : 'Puedes añadir la votación de una segunda partida antes de abrir esta.'
                }}
            </p>

            <p
                v-if="plannedSecondGame"
                class="mt-2 text-sm font-semibold text-amber-800 dark:text-amber-200"
            >
                Prepara el segundo juego antes de abrir el primero. Después de
                abrirlo, ya no podrás añadirlo.
            </p>

            <Link
                :href="addSecondGameUrl"
                class="mt-3 inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2.5 text-sm font-black transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                :class="
                    plannedSecondGame
                        ? 'bg-highlight text-black hover:brightness-95'
                        : 'border border-violet-300 bg-white text-brand-ink hover:bg-violet-100 dark:border-violet-700 dark:bg-zinc-900 dark:text-violet-200 dark:hover:bg-violet-950'
                "
            >
                {{
                    plannedSecondGame
                        ? 'Preparar juego 2'
                        : 'Añadir un segundo juego'
                }}
            </Link>
        </template>

        <p
            v-else-if="plannedSecondGame"
            class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300"
        >
            El segundo juego quedó sin configurar. Esta votación ya no está en
            borrador, por lo que no se puede añadir una segunda votación a la
            sesión.
        </p>
    </section>
</template>
