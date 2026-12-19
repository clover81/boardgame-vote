<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { dashboardDayTile } from '@/lib/dashboard';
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
                Después
            </h2>
            <Link
                href="/meetups"
                class="-my-3 inline-block py-3 text-sm font-bold text-brand-ink dark:text-highlight-ink"
            >
                Quedadas
            </Link>
        </div>
        <ul class="mt-3 space-y-2">
            <li v-for="meetup in meetups" :key="meetup.id">
                <Link
                    :href="`/meetups/${meetup.id}?from=dashboard`"
                    class="flex items-center gap-3 rounded-2xl border border-border bg-card p-3 transition hover:border-brand/40 dark:hover:border-highlight/40"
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
                        <span class="block truncate font-bold text-foreground">
                            {{ meetup.name }}
                        </span>
                        <span class="block text-xs text-muted-foreground">
                            {{
                                meetup.phase_label ??
                                meetupStatusLabels[meetup.status] ??
                                meetup.status
                            }}
                            · {{ meetup.responded_count }}/{{
                                meetup.invitations_count
                            }}
                            respuestas
                        </span>
                    </span>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </Link>
            </li>
        </ul>
    </section>
</template>
