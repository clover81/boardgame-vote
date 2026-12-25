<script setup lang="ts">
import { computed, ref } from 'vue';
import { BellRing, Copy, ExternalLink, Mail, MessageCircle } from '@lucide/vue';
import GuestAccountInvite from '@/components/GuestAccountInvite.vue';
import MeetupGuestEditor from '@/components/MeetupGuestEditor.vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { meetupAnswerLabel, meetupWhatsappUrl } from '@/lib/meetup-format';
import { playerNameColor, playerMeepleColor } from '@/lib/player-colors';
import type { JourneyPhase } from '@/types/meetup-journey';
import type {
    MeetupAccountInvite,
    MeetupActivityOption,
    MeetupDetails,
    MeetupInvitation,
} from '@/types/meetups';

const props = defineProps<{
    meetup: MeetupDetails;
    guest: MeetupInvitation;
    activities: MeetupActivityOption[];
    guestPhase: JourneyPhase;
    accountInvite: MeetupAccountInvite | null;
}>();

const copied = ref<{ url: string; success: boolean } | null>(null);

const canShare = computed(
    () =>
        !!props.guest.share_url &&
        (props.meetup.accepting_responses || props.guestPhase !== 'attendance'),
);
const inviteReady = computed(
    () => props.accountInvite?.invitation_id === props.guest.id,
);

const whatsappUrl = computed(() =>
    meetupWhatsappUrl(props.meetup, props.guest, props.guestPhase),
);

const shareLabel = computed(() => {
    if (props.guestPhase !== 'attendance') return 'Avisar';

    return props.guest.responded_at ? 'Reenviar' : 'WhatsApp';
});

const shareAriaLabel = computed(() => {
    const guest = props.guest;
    const target = guest.whatsapp_phone
        ? `al chat de ${guest.display_name}`
        : `a ${guest.display_name}`;

    if (props.guestPhase !== 'attendance') {
        return `Avisar por WhatsApp ${target} de la fase actual`;
    }

    return `${guest.responded_at ? 'Reenviar' : 'Enviar'} invitación por WhatsApp ${target}`;
});

const copyInvitation = async () => {
    const url = props.guest.share_url;
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        copied.value = { url, success: true };
    } catch {
        copied.value = { url, success: false };
    }
};
</script>

<template>
    <!-- Una fila por invitado: nombre y respuestas a la izquierda, acciones
         a la derecha; lo que se despliega va debajo, a todo lo ancho. -->
    <article
        class="premium-card flex min-w-0 flex-wrap items-center gap-x-2 gap-y-2 rounded-xl p-2.5 sm:p-3"
    >
        <div class="min-w-0 flex-[1_1_7rem]">
            <p
                :class="[
                    'flex min-w-0 items-center gap-1.5 text-sm font-bold sm:text-base',
                    playerNameColor(guest.display_name, guest.color),
                ]"
            >
                <MeepleIcon
                    :class="[
                        'size-5 shrink-0',
                        playerMeepleColor(guest.display_name, guest.color),
                    ]"
                    aria-hidden="true"
                />
                <span class="min-w-0 wrap-anywhere">{{
                    guest.display_name
                }}</span>
                <span
                    v-if="guest.account_status === 'self'"
                    class="shrink-0 rounded-full bg-brand px-2 py-0.5 text-[11px] font-black text-white"
                    >Tú</span
                >
                <span
                    v-if="guest.push_alerts"
                    class="inline-flex shrink-0 text-zinc-500 dark:text-zinc-400"
                    title="Recibe los avisos en el móvil"
                >
                    <BellRing class="size-4" aria-hidden="true" />
                    <span class="sr-only">(recibe los avisos en el móvil)</span>
                </span>
                <span
                    v-else-if="guest.email_alerts"
                    class="inline-flex shrink-0 text-zinc-500 dark:text-zinc-400"
                    title="Recibe los avisos por correo"
                >
                    <Mail class="size-4" aria-hidden="true" />
                    <span class="sr-only">(recibe los avisos por correo)</span>
                </span>
            </p>

            <span
                v-if="!guest.responded_at"
                class="premium-pill premium-metadata mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold"
            >
                Sin responder
            </span>
            <ul
                v-else
                class="mt-1 flex flex-wrap items-center gap-1"
                :aria-label="`Respuestas de ${guest.display_name}`"
            >
                <li
                    v-for="activity in activities"
                    :key="activity.key"
                    :title="`${activity.label}: ${meetupAnswerLabel(guest[activity.key])}`"
                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-bold"
                    :class="{
                        'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300':
                            guest[activity.key] === 'yes',
                        'bg-red-50 text-red-800 dark:bg-red-500/15 dark:text-red-300':
                            guest[activity.key] === 'no',
                        'bg-amber-50 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300':
                            guest[activity.key] === 'maybe',
                        'premium-pill premium-metadata':
                            guest[activity.key] === null,
                    }"
                >
                    <component
                        :is="activity.icon"
                        class="size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    <span class="sr-only">{{ activity.label }}:</span>
                    {{ meetupAnswerLabel(guest[activity.key]) }}
                </li>
            </ul>
        </div>

        <MeetupGuestEditor
            :meetup-id="meetup.id"
            :guest="guest"
            :has-second-game="meetup.has_second_game"
            :has-dinner="meetup.has_dinner"
            :status="meetup.status"
            :has-personal-link="!!guest.personal_url"
            :recovery-url="null"
        >
            <template v-if="canShare" #share>
                <!-- Tú participas como uno más: abres tu enlace en vez de enviarlo. -->
                <a
                    v-if="guest.account_status === 'self'"
                    :href="guest.share_url ?? undefined"
                    class="flex min-h-11 items-center justify-center gap-1.5 rounded-xl px-3 text-center text-xs font-bold"
                    :class="
                        guest.responded_at
                            ? 'premium-outline'
                            : 'bg-brand text-white hover:bg-brand-hover'
                    "
                >
                    <ExternalLink class="size-4 shrink-0" aria-hidden="true" />
                    {{ guest.responded_at ? 'Abrir mi enlace' : 'Responder' }}
                </a>
                <template v-else>
                    <a
                        :href="whatsappUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        :aria-label="shareAriaLabel"
                        :title="shareLabel"
                        class="flex size-11 shrink-0 items-center justify-center gap-1.5 rounded-xl text-center text-xs font-bold max-[359px]:size-10 sm:w-auto sm:px-3"
                        :class="
                            guest.responded_at
                                ? 'border border-emerald-700/30 text-emerald-800 hover:bg-emerald-50 dark:border-emerald-400/30 dark:text-emerald-300 dark:hover:bg-emerald-500/10'
                                : 'bg-emerald-700 text-white hover:bg-emerald-800'
                        "
                    >
                        <MessageCircle
                            class="size-5 shrink-0 sm:size-4"
                            aria-hidden="true"
                        />
                        <span class="max-sm:sr-only">{{ shareLabel }}</span>
                    </a>
                </template>
            </template>
            <template #options>
                <button
                    v-if="canShare && guest.account_status !== 'self'"
                    type="button"
                    class="premium-outline flex min-h-11 w-full items-center justify-center gap-2 rounded-lg text-xs font-bold"
                    :aria-label="`Copiar enlace de ${guest.display_name}`"
                    @click="copyInvitation()"
                >
                    <Copy class="size-4 shrink-0" aria-hidden="true" />
                    Copiar enlace personal
                </button>
                <GuestAccountInvite
                    v-if="!inviteReady"
                    bare
                    :meetup-id="meetup.id"
                    :guest="guest"
                    :invite="null"
                />
            </template>
            <template v-if="guest.personal_url" #link>
                <label class="block text-xs font-semibold">
                    Mostrar enlace personal
                    <input
                        :value="guest.personal_url"
                        readonly
                        :aria-label="`Enlace personal de ${guest.display_name}`"
                        class="premium-control mt-1 min-h-11 w-full min-w-0 rounded-lg px-2 text-xs"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                </label>
            </template>
            <template #feedback>
                <div
                    v-if="
                        meetup.accepting_responses &&
                        guest.share_url &&
                        copied?.url === guest.share_url
                    "
                    class="w-full min-w-0 basis-full"
                >
                    <p role="status" class="premium-metadata text-xs">
                        {{
                            copied.success
                                ? 'Enlace copiado. Compártelo solo con este invitado.'
                                : 'No se ha podido copiar automáticamente. Selecciona el enlace.'
                        }}
                    </p>
                    <input
                        v-if="!copied.success"
                        :value="guest.share_url"
                        readonly
                        :aria-label="`Copiar manualmente el enlace de ${guest.display_name}`"
                        class="premium-control mt-1 min-h-11 w-full min-w-0 rounded-lg px-2 text-xs"
                        @focus="($event.target as HTMLInputElement).select()"
                    />
                </div>
            </template>
        </MeetupGuestEditor>

        <!-- La invitación recién preparada se ve en la tarjeta; el resto de
             la cuenta vive en «Más opciones» (en borrador no hay menú). -->
        <GuestAccountInvite
            v-if="inviteReady || meetup.status === 'draft'"
            class="w-full basis-full"
            :meetup-id="meetup.id"
            :guest="guest"
            :invite="inviteReady ? accountInvite : null"
        />
    </article>
</template>
