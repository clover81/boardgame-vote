<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    History, CalendarHeart, BarChart3,
} from '@lucide/vue';

defineProps<{
    active: 'history' | 'activity' | 'statistics';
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
        href: '/statistics',
        icon: BarChart3,
    },
] as const;
</script>

<template>
    <nav
        aria-label="Navegación de nuestro grupo"
        class="premium-panel grid min-w-0 grid-cols-3 gap-1.5 rounded-2xl p-1.5 sm:gap-2 sm:p-2"
    >
        <Link
            v-for="item in items"
            :key="item.id"
            :href="item.href"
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
</template>
