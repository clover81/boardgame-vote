<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, ChevronRight, Crown, Gamepad2 } from '@lucide/vue';
import { dashboardDayTile } from '@/lib/dashboard';
import { playResultText } from '@/lib/meetup-next-step';
import type { DashboardLastMeetup } from '@/types/dashboard';

defineProps<{ lastMeetup?: DashboardLastMeetup | null }>();
</script>

<template>
    <section aria-labelledby="friend-idle-heading" class="space-y-3">
        <div
            class="flex items-start gap-3 rounded-2xl border border-border bg-card p-4"
        >
            <span
                class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                aria-hidden="true"
            >
                <Check class="size-5" />
            </span>
            <div class="min-w-0">
                <h2 id="friend-idle-heading" class="font-black text-foreground">
                    Estás al día
                </h2>
                <p class="mt-0.5 text-sm text-muted-foreground">
                    Cuando te inviten a una sesión de juegos, aparecerá aquí
                    para que confirmes si vas y votes a qué jugar.
                </p>
            </div>
        </div>

        <Link
            v-if="lastMeetup"
            :href="lastMeetup.url"
            class="flex items-center gap-3 rounded-2xl border border-border bg-card p-3 transition hover:border-brand/40 dark:hover:border-highlight/40"
        >
            <span
                class="flex size-12 shrink-0 flex-col items-center justify-center rounded-xl bg-muted leading-none text-foreground"
                aria-hidden="true"
            >
                <span class="text-lg font-black">{{
                    dashboardDayTile(lastMeetup.starts_on).day
                }}</span>
                <span
                    class="text-[11px] font-bold text-muted-foreground uppercase"
                    >{{ dashboardDayTile(lastMeetup.starts_on).month }}</span
                >
            </span>
            <span class="min-w-0 flex-1">
                <span
                    class="block text-xs font-bold tracking-wide text-muted-foreground uppercase"
                >
                    Tu última sesión
                </span>
                <span class="block truncate font-bold text-foreground">
                    {{ lastMeetup.name }}
                </span>
                <span
                    v-for="(entry, index) in lastMeetup.games"
                    :key="index"
                    class="mt-0.5 flex items-center gap-1 text-sm text-muted-foreground"
                >
                    <Crown
                        v-if="
                            entry.winners.length || entry.team_result === 'won'
                        "
                        class="size-4 shrink-0 text-amber-500"
                        aria-hidden="true"
                    />
                    <Gamepad2
                        v-else
                        class="size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span class="truncate">
                        {{ entry.game
                        }}<template v-if="playResultText(entry)">
                            · {{ playResultText(entry) }}
                        </template>
                    </span>
                </span>
                <span
                    v-if="!lastMeetup.games.length"
                    class="mt-0.5 block text-sm text-muted-foreground"
                >
                    Ver tu invitación
                </span>
            </span>
            <ChevronRight
                class="size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
        </Link>
    </section>
</template>
