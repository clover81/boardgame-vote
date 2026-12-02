<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { groupHref } from '@/lib/group-view';
import type { GroupView } from '@/types/group-statistics';
import {
    History, CalendarHeart, BarChart3,
} from '@lucide/vue';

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
        label: 'Próximas partidas',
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
    const path = items.find(item => item.id === props.active)?.href ?? '/group';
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
            :class="active === item.id
                ? 'premium-primary' : 'premium-outline'"
            class="flex min-h-14 min-w-0 flex-col items-center justify-center gap-1.5 rounded-xl px-1 py-2 text-center text-xs font-bold leading-tight sm:min-h-12 sm:flex-row sm:gap-2 sm:px-3 sm:text-sm"
        >
            <component
                :is="item.icon"
                class="size-5 shrink-0"
                aria-hidden="true"
            />

            <span class="min-w-0">
                {{ item.label }}
            </span>
        </Link>
    </nav>
    <section v-if="groupView?.is_owner" class="premium-panel mt-3 rounded-2xl p-3 sm:p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="premium-heading text-sm font-bold">
                    {{ groupView.preview_player_id ? `Vista previa · ${groupView.player_name}` : 'Vista del organizador' }}
                </p>
                <p class="premium-metadata mt-1 text-xs leading-5">
                    {{ groupView.preview_player_id
                        ? 'Solo lectura. No cambias de cuenta ni concedes permisos.'
                        : 'Consulta tu grupo completo o previsualiza la información de un jugador.' }}
                </p>
            </div>
            <label class="flex min-w-0 flex-col gap-1 text-xs font-semibold sm:min-w-52">
                Ver como
                <select
                    :value="groupView.preview_player_id ?? ''"
                    class="premium-control min-h-11 w-full rounded-xl border px-3 text-sm"
                    @change="changeView"
                >
                    <option value="">Organizador · grupo completo</option>
                    <option v-for="player in groupView.players" :key="player.id" :value="player.id">
                        {{ player.name }}
                    </option>
                </select>
            </label>
        </div>
    </section>
</template>
