<script setup lang="ts">
import { slotName } from '@/lib/session-slots';
import { voteHero, heroSizes } from '@/lib/hero-images';
import { AlarmClock, CalendarHeart, Trophy } from '@lucide/vue';
import type { VotePoll } from '@/types/vote';

defineProps<{
    poll: VotePoll;
    inMeetup: boolean;
    guestName?: string | null;
    voteSaved: boolean;
    needsSecondChoice: boolean;
    needsThirdChoice: boolean;
}>();
</script>

<template>
    <header
        class="relative isolate overflow-hidden rounded-3xl bg-hero-deep text-white shadow-lg ring-1 shadow-hero-deep/15 ring-violet-950/10 sm:rounded-[28px]"
    >
        <!-- Fotografía de la estantería de votaciones. -->
        <img
            :src="voteHero.src"
            :srcset="voteHero.srcset"
            :sizes="heroSizes"
            fetchpriority="high"
            alt=""
            aria-hidden="true"
            width="2000"
            height="924"
            loading="eager"
            decoding="async"
            class="pointer-events-none absolute inset-0 h-full w-full object-cover object-[center_40%] brightness-[1.12] saturate-[1.34] sm:object-[center_41%]"
        />

        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 bg-gradient-to-t from-hero-deep/95 via-hero-mid/65 to-hero-deep/10 sm:from-hero-mid/75 sm:via-hero-mid/10 sm:to-transparent"
        ></div>
        <div
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 hidden bg-gradient-to-r from-hero-deep/90 via-hero-mid/35 to-hero-deep/5 sm:block"
        ></div>

        <div
            class="relative z-10 px-4 pt-4 pb-5 sm:flex sm:min-h-[230px] sm:flex-col sm:justify-between sm:gap-5 sm:px-7 sm:py-6 lg:min-h-[250px] lg:px-9 lg:py-7"
        >
            <!-- Identidad Clover -->
            <div
                class="inline-flex w-fit max-w-full items-center gap-2.5 rounded-xl bg-hero-deep/85 pr-3 sm:bg-transparent sm:pr-0"
            >
                <span
                    class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-highlight ring-1 ring-white/25 sm:size-11"
                    aria-hidden="true"
                >
                    <CalendarHeart
                        v-if="inMeetup"
                        class="size-5 sm:size-6"
                        :stroke-width="2.2"
                    />
                    <Trophy
                        v-else
                        class="size-5 sm:size-6"
                        :stroke-width="2.2"
                    />
                </span>

                <div class="min-w-0 drop-shadow-sm">
                    <p
                        class="text-sm leading-tight font-black tracking-tight sm:text-base"
                    >
                        {{ inMeetup ? 'Clover' : 'Juegos de mesa' }}
                    </p>
                    <p class="text-xs font-medium text-zinc-200">
                        {{ inMeetup ? 'Invitación personal' : 'Clover' }}
                    </p>
                </div>
            </div>

            <!-- Información de la votación -->
            <div class="mt-9 min-w-0 sm:mt-0 sm:max-w-[66%]">
                <div
                    v-if="poll.session_position !== null"
                    class="mb-2.5 flex flex-wrap items-center gap-x-2.5 gap-y-1.5"
                >
                    <span
                        class="inline-flex rounded-full border border-white/40 bg-hero-mid/80 px-3 py-1 text-xs font-bold text-white"
                    >
                        {{ slotName(poll.session_position) }}
                    </span>

                    <span
                        v-if="poll.status !== 'closed'"
                        class="text-xs font-medium text-zinc-100 sm:text-sm"
                    >
                        Cada partida se vota por separado
                    </span>
                </div>

                <p
                    v-if="guestName"
                    class="mb-1 text-lg font-bold wrap-anywhere text-highlight-ink drop-shadow-[0_2px_8px_rgba(0,0,0,0.6)]"
                >
                    ¡Hola, {{ guestName }}!
                </p>

                <h1
                    class="border-l-[3px] border-highlight pl-3 text-[clamp(1.65rem,4.8vw,2.75rem)] leading-[1.06] font-black tracking-tight text-balance wrap-anywhere text-white drop-shadow-[0_2px_10px_rgba(0,0,0,0.7)] sm:pl-4"
                >
                    {{ poll.name.replace(/ (\d+)$/, '\u00a0$1') }}
                </h1>

                <p
                    class="mt-2 pl-[15px] text-sm/5 font-medium text-zinc-100 sm:pl-[19px] sm:text-base/6"
                >
                    <template v-if="poll.status === 'open' && voteSaved">
                        {{
                            needsSecondChoice
                                ? 'Tus preferencias ya están guardadas.'
                                : 'Tu voto ya está guardado.'
                        }}
                    </template>

                    <template v-else-if="poll.status === 'open'">
                        {{
                            needsThirdChoice
                                ? 'Elige tres juegos distintos: 3, 2 y 1 puntos.'
                                : needsSecondChoice
                                  ? 'Elige tu primera y segunda opción.'
                                  : poll.candidates.length > 1
                                    ? 'Elige un juego y confirma tu voto.'
                                    : 'Confirma tu voto para este juego.'
                        }}
                    </template>

                    <template v-else-if="poll.status === 'draft'">
                        La votación aún no está abierta. Vuelve a este enlace
                        cuando empiece.
                    </template>

                    <template v-else> La votación ha terminado. </template>
                </p>
                <p
                    v-if="poll.voting_deadline_label"
                    class="mt-2 ml-[15px] inline-flex items-center gap-1.5 rounded-full bg-black/45 px-3 py-1 text-xs font-bold text-white sm:ml-[19px] sm:text-sm"
                >
                    <AlarmClock class="size-4" aria-hidden="true" />
                    Se cierra {{ poll.voting_deadline_label }}
                </p>
            </div>
        </div>
    </header>
</template>
