<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { groupHref } from '@/lib/group-view';
import type { GroupView } from '@/types/group-statistics';
import { History, CalendarHeart, BarChart3 } from '@lucide/vue';

const props = defineProps<{
    active: 'history' | 'activity' | 'statistics';
    groupView?: GroupView;
}>();

const items = [
    {
        id: 'history',
        label: 'Historial',
        href: '/group',
        icon: History,
    },
    {
        id: 'activity',
        label: 'Quedadas',
        href: '/group/activity',
        icon: CalendarHeart,
    },
    {
        id: 'statistics',
        label: 'Estadísticas',
        href: '/group/statistics',
        icon: BarChart3,
    },
] as const;
const changeView = (event: Event) => {
    const value = (event.target as HTMLSelectElement).value;
    const path =
        items.find((item) => item.id === props.active)?.href ?? '/group';
    router.get(path, value ? { preview_player_id: Number(value) } : {});
};
</script>

<template>
    <nav
        aria-label="Navegación de nuestro grupo"
        class="premium-panel grid min-w-0 grid-cols-3 gap-1.5 rounded-2xl p-1.5 sm:gap-2 sm:p-2"
    >
        <Link
            v-for="item in items"
            :key="item.id"
            :href="groupHref(item.href, groupView)"
            :aria-current="active === item.id ? 'page' : undefined"
            :class="active === item.id ? 'premium-primary' : 'premium-outline'"
            class="flex min-h-14 min-w-0 flex-col items-center justify-center gap-1 rounded-xl px-1 py-2 text-center text-xs leading-tight font-bold sm:min-h-12 sm:flex-row sm:gap-2 sm:px-3 sm:text-sm"
        >
            <component
                :is="item.icon"
                class="size-4 shrink-0 sm:size-5"
                aria-hidden="true"
            />

            <span class="min-w-0 truncate">
                {{ item.label }}
            </span>
        </Link>
    </nav>
    <section
        v-if="groupView?.is_owner"
        class="premium-panel mt-2 rounded-xl p-2.5 sm:p-4"
    >
        <div class="flex items-center justify-between gap-2.5 sm:gap-3">
            <div class="min-w-0 shrink-0 sm:shrink">
                <label
                    for="group-view-player"
                    class="premium-heading text-xs font-bold sm:text-sm"
                >
                    <template v-if="groupView.preview_player_id">
                        Vista previa<span class="max-sm:hidden">
                            · solo lectura</span
                        >
                    </template>
                    <template v-else>
                        Ver<span class="max-sm:hidden"> grupo</span> como
                    </template>
                </label>
                <p class="premium-metadata mt-1 hidden text-xs sm:block">
                    {{
                        groupView.preview_player_id
                            ? 'No cambias de cuenta ni concedes permisos.'
                            : 'Selecciona un jugador para previsualizar su información.'
                    }}
                </p>
            </div>
            <select
                id="group-view-player"
                :value="groupView.preview_player_id ?? ''"
                class="premium-control min-h-11 w-full min-w-0 flex-1 rounded-xl border px-3 text-sm sm:w-auto sm:max-w-[60%] sm:flex-none"
                @change="changeView"
            >
                <option value="">Organizador · grupo completo</option>
                <option
                    v-for="player in groupView.players"
                    :key="player.id"
                    :value="player.id"
                >
                    {{ player.name }}
                </option>
            </select>
        </div>
    </section>
</template>
