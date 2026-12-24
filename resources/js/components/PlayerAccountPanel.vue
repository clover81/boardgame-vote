<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    UserCheck,
    UserPlus,
    Link2,
    Copy,
    Share2,
    ShieldCheck,
    Unlink,
    AlertTriangle,
} from '@lucide/vue';

import InputError from '@/components/InputError.vue';

export interface AccountLink {
    version: string;
    conflict: boolean;
    account: {
        name: string;
        verified: boolean;
        email_hint?: string | null;
        share_statistics: boolean;
    } | null;
    pending: {
        email: string;
        share_statistics: boolean;
        expires_at: string;
    } | null;
    invitation_url: string | null;
}

const props = defineProps<{
    player: {
        id: number;
        name: string;
        is_active: boolean;
    };
    accountLink: AccountLink;
}>();

const inviteForm = useForm({
    email: props.accountLink.pending?.email ?? '',
    account_version: props.accountLink.version,
    share_statistics: props.accountLink.pending?.share_statistics ?? true,
});

const accessForm = useForm({
    account_version: props.accountLink.version,
    share_statistics: props.accountLink.account?.share_statistics ?? false,
});

const actionForm = useForm({ account_version: props.accountLink.version });

const confirmation = ref<'unlink' | 'revoke' | null>(null);
const copied = ref(false);

const base = computed(() => `/players/${props.player.id}/account`);

const busy = computed(
    () =>
        inviteForm.processing || accessForm.processing || actionForm.processing,
);

watch(
    () => props.accountLink.account?.share_statistics,
    (value) => {
        accessForm.share_statistics = value ?? false;
    },
);

watch(
    () => props.accountLink.invitation_url,
    () => {
        copied.value = false;
    },
);

const generateInvitation = () => {
    if (busy.value) return;

    inviteForm.post(`${base.value}/invite`, {
        preserveScroll: true,
        onSuccess: () => {
            copied.value = false;
        },
    });
};

const saveAccess = () => {
    if (busy.value) return;

    accessForm.patch(base.value, {
        preserveScroll: true,
    });
};

const confirmAction = () => {
    if (!confirmation.value || busy.value) return;

    const url =
        confirmation.value === 'unlink'
            ? base.value
            : `${base.value}/invitation`;

    actionForm.delete(url, {
        preserveScroll: true,
        onSuccess: () => {
            confirmation.value = null;
            copied.value = false;
        },
    });
};

const copyInvitation = async () => {
    if (!props.accountLink.invitation_url) return;

    try {
        await navigator.clipboard.writeText(props.accountLink.invitation_url);

        copied.value = true;
    } catch {
        copied.value = false;
    }
};

const whatsappUrl = computed(() => {
    const url = props.accountLink.invitation_url;
    if (!url) return '';

    const message = [
        `¡Hola, ${props.player.name}!`,
        '',
        'Te invito a formar parte de nuestro grupo en Clover.',
        'Podrás vincular tu cuenta con tu jugador y consultar las estadísticas que compartamos.',
        '',
        'Tu invitación personal:',
        url,
        '',
        'El enlace es personal y caduca en 7 días.',
    ].join('\n');

    return `https://wa.me/?text=${encodeURIComponent(message)}`;
});

// Plegado con su estado a la vista. Se abre solo si hay algo que atender:
// una invitación pendiente, un conflicto o un error.
const accountSummary = computed(() => {
    if (props.accountLink.conflict) return 'Revisar: más de una cuenta';
    if (props.accountLink.account) {
        return props.accountLink.account.share_statistics
            ? `Cuenta de ${props.accountLink.account.name} · Ve las estadísticas`
            : `Cuenta de ${props.accountLink.account.name}`;
    }
    if (props.accountLink.pending) return 'Invitación pendiente';
    return 'Sin cuenta · Invítale para compartir estadísticas';
});
const page = usePage();
const open = ref(
    props.accountLink.conflict ||
        !!props.accountLink.pending ||
        !!props.accountLink.invitation_url ||
        !!page.props.errors?.account_version,
);
const bodyId = `player-account-${props.player.id}`;
</script>

<template>
    <section
        class="premium-panel mt-5 min-w-0 rounded-2xl p-4 sm:p-6"
        aria-label="Cuenta y permisos del jugador"
    >
        <h2>
            <button
                type="button"
                class="flex w-full items-center gap-3 rounded-xl text-left"
                :aria-expanded="open"
                :aria-controls="bodyId"
                @click="open = !open"
            >
                <span
                    class="premium-pill flex size-11 shrink-0 items-center justify-center rounded-xl"
                >
                    <UserCheck
                        v-if="accountLink.account"
                        class="size-6"
                        aria-hidden="true"
                    />
                    <UserPlus v-else class="size-6" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="premium-heading block text-lg font-black">
                        Cuenta y permisos
                    </span>
                    <span
                        class="premium-metadata block text-sm font-medium wrap-anywhere"
                    >
                        {{ accountSummary }}
                    </span>
                </span>
                <ChevronDown
                    class="size-5 shrink-0 transition-transform motion-reduce:transition-none"
                    :class="open ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
        </h2>

        <div v-show="open" :id="bodyId">
            <p class="premium-metadata mt-3 text-sm leading-5">
                Vincula a tus amigos con sus jugadores y comparte las
                estadísticas del grupo.
            </p>
            <p
                v-if="$page.props.errors.account_version"
                role="alert"
                class="mt-4 text-sm font-semibold text-red-700 dark:text-red-300"
            >
                {{ $page.props.errors.account_version }}
            </p>

            <div
                v-if="accountLink.conflict"
                class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                role="alert"
            >
                <AlertTriangle class="mr-1 inline size-4" />
                Existe más de una cuenta vinculada. Hay que revisar la
                asociación antes de conceder permisos.
            </div>

            <template v-else-if="accountLink.account">
                <div class="premium-divider mt-4 border-t pt-4">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="min-w-0">
                            <p class="premium-metadata text-xs font-semibold">
                                Cuenta vinculada
                            </p>
                            <p class="mt-1 font-bold wrap-anywhere">
                                {{ accountLink.account.name }}
                            </p>
                        </div>

                        <span
                            class="rounded-full px-3 py-1 text-xs font-bold"
                            :class="
                                accountLink.account.verified
                                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'
                            "
                        >
                            {{
                                accountLink.account.verified
                                    ? 'Correo verificado'
                                    : 'Pendiente de verificar'
                            }}
                        </span>
                    </div>

                    <p
                        v-if="!accountLink.account.verified"
                        class="premium-metadata mt-2 text-sm leading-6"
                    >
                        {{ accountLink.account.name }} tiene que abrir el correo
                        de confirmación que le enviamos<template
                            v-if="accountLink.account.email_hint"
                        >
                            a
                            <span class="font-semibold wrap-anywhere">{{
                                accountLink.account.email_hint
                            }}</span></template
                        >. Hasta entonces no verá las estadísticas del grupo. Si
                        no le llega (que mire también en spam), puede reenviarlo
                        desde Inicio.
                    </p>

                    <form class="mt-4 space-y-3" @submit.prevent="saveAccess">
                        <label
                            class="premium-card flex cursor-pointer items-start gap-3 rounded-xl p-3"
                        >
                            <input
                                v-model="accessForm.share_statistics"
                                type="checkbox"
                                class="mt-1 size-5 shrink-0 accent-current"
                                :disabled="
                                    busy ||
                                    (!player.is_active &&
                                        !accountLink.account.share_statistics)
                                "
                            />

                            <div class="min-w-0">
                                <p class="text-sm font-bold">
                                    Compartir estadísticas del grupo
                                </p>
                                <p
                                    class="premium-metadata mt-1 text-xs leading-5"
                                >
                                    Permite consultar todo tu historial de
                                    partidas, incluso aquellas en las que este
                                    amigo no participó, y sus estadísticas
                                    personales. No concede permisos de edición.
                                </p>
                            </div>
                        </label>

                        <InputError
                            :message="accessForm.errors.share_statistics"
                        />

                        <button
                            type="submit"
                            class="premium-primary min-h-11 w-full rounded-xl px-4 py-2.5 text-sm font-bold disabled:opacity-50 sm:w-auto"
                            :disabled="
                                busy ||
                                accessForm.share_statistics ===
                                    accountLink.account.share_statistics ||
                                (!player.is_active &&
                                    accessForm.share_statistics)
                            "
                        >
                            {{
                                accessForm.processing
                                    ? 'Guardando...'
                                    : 'Guardar permisos'
                            }}
                        </button>

                        <p
                            v-if="accessForm.recentlySuccessful"
                            role="status"
                            class="text-sm font-semibold text-emerald-700 dark:text-emerald-400"
                        >
                            Permisos guardados.
                        </p>
                    </form>

                    <div
                        v-if="
                            !accountLink.account.verified || !player.is_active
                        "
                        class="premium-metadata mt-3 text-xs leading-5"
                    >
                        El acceso compartido solo estará disponible cuando el
                        jugador esté activo y el correo de la cuenta esté
                        verificado.
                    </div>

                    <button
                        v-if="confirmation !== 'unlink'"
                        type="button"
                        class="mt-4 inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-red-700 hover:underline dark:text-red-400"
                        :disabled="busy"
                        @click="confirmation = 'unlink'"
                    >
                        <Unlink class="size-4" aria-hidden="true" />
                        Desvincular cuenta
                    </button>
                </div>
            </template>

            <template v-else-if="player.is_active">
                <div class="premium-divider mt-4 border-t pt-4">
                    <div
                        v-if="accountLink.pending"
                        class="premium-card mb-4 rounded-xl p-3"
                    >
                        <p class="premium-heading text-sm font-bold">
                            Invitación pendiente
                        </p>
                        <p class="premium-metadata mt-1 text-sm wrap-anywhere">
                            {{ accountLink.pending.email }}
                        </p>
                        <p class="premium-metadata mt-1 text-xs">
                            Generar otra invitación invalidará la anterior.
                        </p>
                    </div>

                    <form
                        class="space-y-3"
                        @submit.prevent="generateInvitation"
                    >
                        <label
                            :for="`invite-email-${player.id}`"
                            class="block text-sm font-bold"
                        >
                            Correo electrónico de tu amigo
                        </label>

                        <input
                            :id="`invite-email-${player.id}`"
                            v-model="inviteForm.email"
                            type="email"
                            autocomplete="off"
                            required
                            maxlength="255"
                            :disabled="busy"
                            placeholder="amigo@ejemplo.com"
                            class="premium-control min-h-11 w-full rounded-xl border px-3 text-base"
                        />

                        <InputError :message="inviteForm.errors.email" />

                        <label class="flex items-start gap-3">
                            <input
                                v-model="inviteForm.share_statistics"
                                type="checkbox"
                                class="mt-0.5 size-5 shrink-0 accent-current"
                                :disabled="busy"
                            />
                            <span class="text-sm font-semibold">
                                Compartir estadísticas del grupo cuando acepte
                                la invitación.
                            </span>
                        </label>

                        <InputError
                            :message="inviteForm.errors.share_statistics"
                        />

                        <button
                            type="submit"
                            :disabled="busy"
                            class="premium-primary inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl px-4 py-3 text-sm font-bold disabled:opacity-50 sm:w-auto"
                        >
                            <Link2 class="size-4" aria-hidden="true" />
                            {{
                                inviteForm.processing
                                    ? 'Generando...'
                                    : accountLink.pending
                                      ? 'Generar nuevo enlace'
                                      : 'Generar invitación personal'
                            }}
                        </button>
                    </form>

                    <div
                        v-if="accountLink.invitation_url"
                        class="premium-card mt-4 space-y-3 rounded-xl p-3 sm:p-4"
                    >
                        <p
                            class="premium-heading flex items-center gap-2 text-sm font-bold"
                        >
                            <ShieldCheck class="size-5 shrink-0" />
                            Invitación preparada
                        </p>

                        <p class="premium-metadata text-xs leading-5">
                            Enlace personal de un solo uso, válido durante siete
                            días. Compártelo únicamente con tu amigo.
                        </p>

                        <input
                            readonly
                            aria-label="Enlace de invitación personal"
                            :value="accountLink.invitation_url"
                            class="premium-control min-h-11 w-full rounded-lg border px-3 text-xs"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />

                        <div class="grid gap-2 sm:grid-cols-2">
                            <button
                                type="button"
                                class="premium-outline flex min-h-11 items-center justify-center gap-2 rounded-xl px-3 text-sm font-bold"
                                @click="copyInvitation"
                            >
                                <Copy class="size-4" aria-hidden="true" />
                                {{
                                    copied ? 'Enlace copiado' : 'Copiar enlace'
                                }}
                            </button>

                            <a
                                :href="whatsappUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="flex min-h-11 items-center justify-center gap-2 rounded-xl bg-emerald-700 px-3 text-sm font-bold text-white"
                            >
                                <Share2 class="size-4" aria-hidden="true" />
                                WhatsApp
                            </a>
                        </div>
                    </div>

                    <button
                        v-if="accountLink.pending && confirmation !== 'revoke'"
                        type="button"
                        :disabled="busy"
                        class="mt-3 min-h-11 text-sm font-semibold text-red-700 hover:underline dark:text-red-400"
                        @click="confirmation = 'revoke'"
                    >
                        Revocar invitación
                    </button>
                </div>
            </template>

            <div v-else class="mt-4 space-y-3">
                <p class="premium-metadata text-sm">
                    Activa este jugador para generar una invitación personal.
                </p>
                <div
                    v-if="accountLink.pending"
                    class="premium-card rounded-xl p-3"
                >
                    <p class="text-sm font-bold">Invitación pendiente</p>
                    <p class="premium-metadata mt-1 text-sm wrap-anywhere">
                        {{ accountLink.pending.email }}
                    </p>
                    <p class="premium-metadata mt-1 text-xs">
                        No se puede aceptar mientras el jugador esté inactivo.
                        Puedes revocarla ahora para impedir que vuelva a ser
                        válida al activarlo.
                    </p>
                    <button
                        v-if="confirmation !== 'revoke'"
                        type="button"
                        :disabled="busy"
                        class="mt-2 min-h-11 text-sm font-semibold text-red-700 hover:underline dark:text-red-400"
                        @click="confirmation = 'revoke'"
                    >
                        Revocar invitación
                    </button>
                </div>
            </div>

            <div
                v-if="confirmation"
                class="mt-4 space-y-3 rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/40"
            >
                <p class="text-sm font-bold text-red-900 dark:text-red-200">
                    {{
                        confirmation === 'unlink'
                            ? '¿Desvincular esta cuenta?'
                            : '¿Revocar la invitación?'
                    }}
                </p>

                <p class="text-sm text-red-800 dark:text-red-300">
                    {{
                        confirmation === 'unlink'
                            ? 'Se retirará el acceso compartido, pero se conservarán la cuenta, el jugador y todas sus partidas.'
                            : 'El enlace anterior dejará de funcionar.'
                    }}
                </p>

                <div class="flex flex-wrap gap-2">
                    <button
                        type="button"
                        class="min-h-11 rounded-xl bg-red-700 px-4 text-sm font-bold text-white disabled:opacity-50"
                        :disabled="busy"
                        @click="confirmAction"
                    >
                        Confirmar
                    </button>

                    <button
                        type="button"
                        class="premium-outline min-h-11 rounded-xl px-4 text-sm font-bold"
                        :disabled="busy"
                        @click="confirmation = null"
                    >
                        Cancelar
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>
