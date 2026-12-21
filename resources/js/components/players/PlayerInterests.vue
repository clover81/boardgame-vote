<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Heart, Lightbulb } from '@lucide/vue';
import PlayingCardsFanIcon from '@/components/icons/PlayingCardsFanIcon.vue';

export interface InterestGame {
    id: number;
    name: string;
    image_url: string | null;
    can_view: boolean;
}

export interface PlayerInterestsData {
    proposals: (InterestGame & { times: number; last_on: string })[];
    wishlist: {
        shared: boolean;
        total: number;
        games: InterestGame[];
    } | null;
}

defineProps<{
    playerId: number;
    playerName: string;
    interests: PlayerInterestsData;
}>();

const timesLabel = (times: number) =>
    times === 1 ? 'Propuesto 1 vez' : `Propuesto ${times} veces`;

const lastLabel = (date: string) =>
    new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    })
        .format(new Date(`${date}T12:00:00`))
        .replace('.', '');
</script>

<template>
    <section
        aria-labelledby="player-interests-heading"
        class="premium-panel mt-6 rounded-2xl p-4 sm:p-6"
    >
        <p
            class="text-xs font-extrabold tracking-wide text-brand-ink uppercase dark:text-violet-400"
        >
            QUÉ LE APETECE
        </p>
        <h2
            id="player-interests-heading"
            class="premium-heading mt-1 text-xl font-bold"
        >
            Lo que quiere jugar
        </h2>

        <div class="mt-5 grid gap-6 lg:grid-cols-2">
            <!-- PROPUESTAS EN LAS SESIONES -->
            <div>
                <h3
                    class="flex items-center gap-2 text-sm font-bold text-foreground"
                >
                    <Lightbulb
                        class="size-4 text-brand-ink"
                        aria-hidden="true"
                    />
                    Ha propuesto en tus sesiones
                </h3>

                <ul v-if="interests.proposals.length" class="mt-3 space-y-2">
                    <li v-for="game in interests.proposals" :key="game.id">
                        <component
                            :is="game.can_view ? Link : 'div'"
                            :href="
                                game.can_view
                                    ? `/games/${game.id}?player_return=${playerId}`
                                    : undefined
                            "
                            class="flex min-w-0 items-center gap-3 rounded-xl border border-border bg-muted/40 p-2.5"
                            :class="
                                game.can_view &&
                                'transition-colors hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand'
                            "
                        >
                            <span
                                class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-muted"
                            >
                                <img
                                    v-if="game.image_url"
                                    :src="game.image_url"
                                    alt=""
                                    class="h-full w-full object-contain"
                                    loading="lazy"
                                />
                                <PlayingCardsFanIcon
                                    v-else
                                    class="size-5 text-brand-ink"
                                    aria-hidden="true"
                                />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span
                                    class="line-clamp-2 leading-snug font-bold break-words text-foreground"
                                    >{{ game.name }}</span
                                >
                                <span
                                    class="mt-0.5 block text-xs text-muted-foreground sm:text-sm"
                                >
                                    {{ timesLabel(game.times) }} · última
                                    {{ lastLabel(game.last_on) }}
                                </span>
                            </span>
                        </component>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-muted-foreground">
                    Todavía no ha propuesto juegos en tus sesiones.
                </p>
            </div>

            <!-- SU LISTA «ME APETECE JUGAR» -->
            <div>
                <h3
                    class="flex items-center gap-2 text-sm font-bold text-foreground"
                >
                    <Heart
                        class="size-4 fill-current text-brand-ink"
                        aria-hidden="true"
                    />
                    Su lista «Me apetece jugar»
                </h3>

                <template v-if="interests.wishlist?.shared">
                    <ul
                        v-if="interests.wishlist.games.length"
                        class="mt-3 flex flex-wrap gap-2"
                    >
                        <li
                            v-for="game in interests.wishlist.games"
                            :key="game.id"
                        >
                            <component
                                :is="game.can_view ? Link : 'span'"
                                :href="
                                    game.can_view
                                        ? `/games/${game.id}?player_return=${playerId}`
                                        : undefined
                                "
                                class="flex min-h-11 max-w-full items-center gap-2 rounded-full border border-border bg-muted/40 py-1 pr-3 pl-1"
                                :class="
                                    game.can_view &&
                                    'transition-colors hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand'
                                "
                            >
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-muted"
                                >
                                    <img
                                        v-if="game.image_url"
                                        :src="game.image_url"
                                        alt=""
                                        class="h-full w-full object-cover"
                                        loading="lazy"
                                    />
                                    <PlayingCardsFanIcon
                                        v-else
                                        class="size-4 text-brand-ink"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span
                                    class="min-w-0 text-sm font-semibold break-words text-foreground"
                                    >{{ game.name }}</span
                                >
                            </component>
                        </li>
                    </ul>
                    <p v-else class="mt-3 text-sm text-muted-foreground">
                        La comparte, pero todavía no ha marcado ningún juego.
                    </p>
                    <p
                        v-if="
                            interests.wishlist.total >
                            interests.wishlist.games.length
                        "
                        class="mt-2 text-sm text-muted-foreground"
                    >
                        Y
                        {{
                            interests.wishlist.total -
                            interests.wishlist.games.length
                        }}
                        más.
                    </p>
                </template>
                <p
                    v-else-if="interests.wishlist"
                    class="mt-3 text-sm text-muted-foreground"
                >
                    {{ playerName }} no comparte su lista. Si quiere, puede
                    activarlo desde Inicio en su cuenta de Clover.
                </p>
                <p v-else class="mt-3 text-sm text-muted-foreground">
                    Solo se puede compartir con cuenta en Clover. Invítale desde
                    «Cuenta y permisos» más abajo.
                </p>
            </div>
        </div>
    </section>
</template>
