<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { Copy, MailPlus, Share2, UserPlus } from '@lucide/vue';
import { edit as editPlayer } from '@/routes/players';
import { store } from '@/actions/App/Http/Controllers/MeetupGuestAccountController';

const props = defineProps<{
    /** Dentro del menú de más opciones: sin la separación de la tarjeta. */
    bare?: boolean;
    meetupId: number;
    guest: {
        id: number;
        player_id: number | null;
        display_name: string;
        account_status: 'self' | 'linked' | 'pending' | 'none' | null;
        can_invite_account: boolean;
        whatsapp_phone: string | null;
    };
    // Enlace recién generado para este invitado (solo se ve una vez).
    invite: { url: string; email: string } | null;
}>();

const form = useForm({});
const copied = ref<'ok' | 'error' | null>(null);
// El servidor devuelve los errores de la invitación en «email».
const emailError = computed(
    () => (form.errors as Partial<Record<'email', string>>).email,
);

// Sin correo no se le puede invitar: la invitación va ligada a su correo.
const needsEmail = computed(
    () =>
        props.invite === null &&
        props.guest.player_id !== null &&
        props.guest.account_status === 'none' &&
        !props.guest.can_invite_account,
);

const visible = computed(
    () =>
        props.invite !== null ||
        needsEmail.value ||
        (props.guest.can_invite_account &&
            (props.guest.account_status === 'none' ||
                props.guest.account_status === 'pending')),
);

const send = () => {
    if (form.processing) return;
    copied.value = null;
    form.post(
        store.url({ meetup: props.meetupId, invitation: props.guest.id }),
        { preserveScroll: true },
    );
};

const whatsappUrl = computed(() => {
    if (!props.invite) return '';

    const message = [
        `¡Hola, ${props.guest.display_name}!`,
        '',
        'Te invito a crear tu cuenta en Clover, la app de nuestras sesiones.',
        'Podrás ver tus estadísticas y las partidas del grupo.',
        '',
        'Tu invitación personal:',
        props.invite.url,
        '',
        `Regístrate con tu correo ${props.invite.email}. El enlace caduca en 7 días.`,
    ].join('\n');

    return `https://wa.me/${props.guest.whatsapp_phone ?? ''}?text=${encodeURIComponent(message)}`;
});

const copy = async () => {
    if (!props.invite) return;
    try {
        await navigator.clipboard.writeText(props.invite.url);
        copied.value = 'ok';
    } catch {
        copied.value = 'error';
    }
};
</script>

<template>
    <div
        v-if="visible"
        :class="
            bare
                ? ''
                : 'mt-2 border-t border-zinc-200/70 pt-2 dark:border-white/10'
        "
    >
        <div v-if="invite" class="space-y-2" role="status">
            <p
                class="text-xs leading-5 font-semibold text-emerald-800 dark:text-emerald-300"
            >
                Invitación lista. Mándasela a {{ guest.display_name }}:
            </p>
            <div class="flex gap-2">
                <a
                    :href="whatsappUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-3 text-xs font-bold text-white hover:bg-emerald-800"
                >
                    <Share2 class="size-4" aria-hidden="true" />
                    WhatsApp
                </a>
                <button
                    type="button"
                    class="premium-pill flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl px-3 text-xs font-bold"
                    @click="copy"
                >
                    <Copy class="size-4" aria-hidden="true" />
                    {{ copied === 'ok' ? 'Copiado' : 'Copiar enlace' }}
                </button>
            </div>
            <p
                v-if="copied === 'error'"
                class="text-xs break-all text-zinc-600 dark:text-zinc-300"
            >
                No se ha podido copiar. Enlace: {{ invite.url }}
            </p>
        </div>

        <Link
            v-else-if="needsEmail && guest.player_id !== null"
            :href="editPlayer(guest.player_id)"
            class="flex min-h-9 items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:underline"
        >
            <MailPlus class="size-4 shrink-0" aria-hidden="true" />
            Añade su correo para invitarle a Clover
        </Link>

        <button
            v-else
            type="button"
            :disabled="form.processing"
            class="flex min-h-9 items-center gap-1.5 text-xs font-bold text-brand-ink hover:underline disabled:opacity-50"
            @click="send"
        >
            <UserPlus class="size-4" aria-hidden="true" />
            <template v-if="form.processing">Preparando…</template>
            <template v-else-if="guest.account_status === 'pending'"
                >Invitación a Clover pendiente · Reenviar</template
            >
            <template v-else>Invitar a crear su cuenta</template>
        </button>

        <p
            v-if="emailError"
            role="alert"
            class="mt-1 text-xs text-red-700 dark:text-red-300"
        >
            {{ emailError }}
        </p>
    </div>
</template>
