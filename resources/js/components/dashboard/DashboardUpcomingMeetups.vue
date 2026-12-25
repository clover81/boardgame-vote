<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, Clock, UsersRound, Vote } from '@lucide/vue';
import {
    dashboardDayTile,
    meetupProgressRows,
    meetupTime,
} from '@/lib/dashboard';
import { meetupStatusLabels } from '@/lib/meetup-status';
import type { DashboardMeetupSummary } from '@/types/dashboard';

defineProps<{ meetups: DashboardMeetupSummary[] }>();
</script>

<template>
    <section aria-labelledby="upcoming-heading">
        <div class="flex items-baseline justify-between gap-3">
            <h2
                id="upcoming-heading"
                class="text-lg font-black text-foreground"
            >
                Más sesiones
            </h2>
            <!-- «Ver todas» es todas, aunque la última vez filtrara. -->
            <Link
                href="/meetups?ver=todas"
                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink dark:text-highlight-ink"
            >
                Ver todas
            </Link>
        </div>
        <ul
            class="mt-3 grid gap-2"
            :class="{
                'sm:grid-cols-2': meetups.length > 1,
                'lg:grid-cols-3': meetups.length > 2,
            }"
        >
            <li v-for="meetup in meetups" :key="meetup.id">
                <Link
                    :href="`/meetups/${meetup.id}?from=dashboard`"
                    class="flex h-full items-center gap-3 rounded-2xl border border-border bg-card p-3 transition hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:border-highlight/40 dark:focus-visible:outline-highlight"
                >
                    <span
                        class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-brand/10 leading-none text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
                    >
                        <span class="text-[10px] font-bold uppercase">
                            {{ dashboardDayTile(meetup.starts_on).month }}
                        </span>
                        <span class="text-lg font-black">
                            {{ dashboardDayTile(meetup.starts_on).day }}
                        </span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span
                            class="block font-bold wrap-break-word text-foreground"
                        >
                            {{ meetup.name }}
                        </span>
                        <span
                            class="mt-1 flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground"
                        >
                            <span
                                v-if="meetupTime(meetup.first_game_time)"
                                class="inline-flex items-center gap-1"
                            >
                                <Clock
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                {{ meetupTime(meetup.first_game_time) }}
                                <span aria-hidden="true">·</span>
                            </span>
                            {{
                                meetup.phase_label ??
                                meetupStatusLabels[meetup.status] ??
                                meetup.status
                            }}
                        </span>
                        <!-- Lo que se espera ahora: votos de cada partida
                             o, antes, respuestas (un borrador aún no se ha
                             enviado: nadie ha podido responder). -->
                        <span
                            v-for="row in meetup.status === 'draft'
                                ? []
                                : meetupProgressRows(meetup)"
                            :key="row.key"
                            class="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground"
                        >
                            <component
                                :is="row.voting ? Vote : UsersRound"
                                class="size-3.5 shrink-0"
                                aria-hidden="true"
                            />
                            {{ row.label }}
                        </span>
                    </span>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </li>
        </ul>
    </section>
</template>
