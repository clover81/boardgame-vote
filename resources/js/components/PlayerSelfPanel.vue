<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { UserRound } from '@lucide/vue';
import { destroy, store } from '@/routes/players/self';

export interface PlayerSelf {
    is_self: boolean;
    can_mark: boolean;
}

const props = defineProps<{
    player: { id: number; name: string };
    selfPlayer: PlayerSelf;
}>();

const form = useForm({});

const mark = () => {
    if (form.processing) return;
    form.post(store.url(props.player.id), { preserveScroll: true });
};

const unmark = () => {
    if (form.processing) return;
    form.delete(destroy.url(props.player.id), { preserveScroll: true });
};
</script>

<template>
    <!-- Para un amigo, una sola fila discreta: casi nunca se usa. -->
    <section
        v-if="!selfPlayer.is_self && selfPlayer.can_mark"
        class="premium-panel mt-5 flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 rounded-2xl p-3 sm:p-4"
        aria-labelledby="player-self-heading"
    >
        <UserRound
            class="size-5 shrink-0 text-muted-foreground"
            aria-hidden="true"
        />
        <div class="min-w-0 flex-[1_1_12rem]">
            <h2 id="player-self-heading" class="text-sm font-bold">
                ¿Eres tú?
            </h2>
            <p class="premium-metadata text-xs leading-4">
                Márcalo para apuntarte y votar en tus sesiones como uno más.
            </p>
        </div>
        <button
            type="button"
            class="premium-outline min-h-11 shrink-0 rounded-xl px-3 text-sm font-bold disabled:opacity-50"
            :disabled="form.processing"
            @click="mark"
        >
            Este jugador soy yo
        </button>
    </section>

    <section
        v-else-if="selfPlayer.is_self"
        class="premium-panel mt-5 min-w-0 rounded-2xl p-4 sm:p-6"
        aria-labelledby="player-self-heading"
    >
        <div class="flex items-start gap-3">
            <div
                class="flex size-11 shrink-0 items-center justify-center rounded-xl"
                :class="
                    selfPlayer.is_self ? 'bg-brand text-white' : 'premium-pill'
                "
            >
                <UserRound class="size-6" aria-hidden="true" />
            </div>
            <div class="min-w-0 flex-1">
                <h2
                    id="player-self-heading"
                    class="premium-heading text-lg font-black"
                >
                    {{
                        selfPlayer.is_self
                            ? 'Este jugador eres tú'
                            : '¿Eres tú?'
                    }}
                </h2>
                <p class="premium-metadata mt-1 text-sm leading-5">
                    <template v-if="selfPlayer.is_self">
                        En tus sesiones participas como un invitado más: te
                        apuntas y votas desde «Responder», y te llegan sus
                        avisos en los móviles donde actives las notificaciones.
                    </template>
                    <template v-else>
                        Márcalo para apuntarte y votar en tus propias sesiones
                        como uno más, con los avisos en tu móvil.
                    </template>
                </p>
            </div>
        </div>

        <button
            v-if="!selfPlayer.is_self"
            type="button"
            class="premium-primary mt-4 min-h-11 w-full rounded-xl px-4 text-sm font-bold disabled:opacity-50"
            :disabled="form.processing"
            @click="mark"
        >
            Este jugador soy yo
        </button>
        <button
            v-else
            type="button"
            class="mt-3 min-h-11 text-sm font-semibold text-muted-foreground underline-offset-2 hover:underline disabled:opacity-50"
            :disabled="form.processing"
            @click="unmark"
        >
            No soy yo
        </button>
    </section>
</template>
