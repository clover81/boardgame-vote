<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronRight, Gamepad2, Heart } from '@lucide/vue';
import { ref } from 'vue';
import type {
    DashboardFriendCatalog,
    DashboardWishlistSharing,
} from '@/types/dashboard';

const props = defineProps<{
    catalog: DashboardFriendCatalog;
    // Solo el amigo ligado a otro organizador decide si este ve su lista.
    sharing?: DashboardWishlistSharing | null;
}>();

const saving = ref(false);

const toggleSharing = () => {
    if (!props.sharing || saving.value) return;

    router.put(
        '/me-apetece/compartir',
        { shared: !props.sharing.shared },
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
        },
    );
};
</script>

<template>
    <section
        aria-labelledby="dashboard-wishlist-heading"
        class="space-y-4 rounded-2xl border border-brand/20 bg-card p-4 sm:p-5 dark:border-highlight/20"
    >
        <div class="flex items-start gap-3">
            <span
                aria-hidden="true"
                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand-ink dark:bg-highlight/10 dark:text-highlight-ink"
            >
                <Heart class="size-6" />
            </span>
            <div class="min-w-0">
                <h2
                    id="dashboard-wishlist-heading"
                    class="text-lg font-black text-foreground"
                >
                    Me apetece jugar
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Marca los juegos que te apetece jugar con un corazón.
                    {{
                        sharing?.shared
                            ? `${sharing.organizer} ve tu lista y te la tiene en cuenta al preparar las sesiones.`
                            : 'Tu lista es privada y puedes usarla para proponer juegos en las sesiones.'
                    }}
                </p>
            </div>
        </div>

        <div
            v-if="sharing && sharing.organizer"
            class="flex items-center justify-between gap-3 rounded-xl bg-muted/60 px-3 py-2"
        >
            <p
                id="dashboard-wishlist-sharing"
                class="min-w-0 text-sm font-semibold text-foreground"
            >
                Compartir mi lista con {{ sharing.organizer }}
            </p>
            <!-- Zona táctil de 44 px alrededor del interruptor. -->
            <button
                type="button"
                role="switch"
                :aria-checked="sharing.shared"
                aria-labelledby="dashboard-wishlist-sharing"
                class="-my-1 -mr-1 flex size-11 w-14 shrink-0 items-center justify-center rounded-full disabled:opacity-60"
                :disabled="saving"
                @click="toggleSharing"
            >
                <span
                    class="relative inline-flex h-7 w-12 items-center rounded-full transition-colors"
                    :class="
                        sharing.shared
                            ? 'bg-brand'
                            : 'bg-zinc-300 dark:bg-zinc-600'
                    "
                    aria-hidden="true"
                >
                    <span
                        class="inline-block size-5 rounded-full bg-white shadow transition-transform"
                        :class="
                            sharing.shared ? 'translate-x-6' : 'translate-x-1'
                        "
                    />
                </span>
            </button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2">
            <Link
                :href="catalog.browse_url"
                class="clover-primary flex min-h-11 items-center gap-2 rounded-xl bg-brand px-3 py-2.5 text-sm font-bold text-white transition hover:bg-brand-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
            >
                <Gamepad2
                    class="size-5 shrink-0 text-highlight"
                    aria-hidden="true"
                />
                <span class="flex-1">Ver todos los juegos</span>
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            </Link>
            <Link
                :href="catalog.wishlist_url"
                class="flex min-h-11 items-center gap-2 rounded-xl border border-border px-3 py-2.5 text-sm font-bold text-foreground transition hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:hover:border-highlight/40"
            >
                <Heart class="size-5 shrink-0" aria-hidden="true" />
                <span class="flex-1">Ver mi lista personal</span>
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            </Link>
        </div>
    </section>
</template>
