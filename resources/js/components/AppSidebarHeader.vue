<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import MeepleIcon from '@/components/icons/MeepleIcon.vue';
import { playerColorOptions, playerMeepleColor } from '@/lib/player-colors';
import { LayoutGrid, Settings } from '@lucide/vue';
import { navGroups, sectionForPath } from '@/lib/navigation';

import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage();

// El color pertenece a un jugador registrado por ESTA cuenta, no a otra cuenta.
// Si el nombre de usuario incluye apellidos, intentamos también el primer nombre.
const welcomeFirstName = computed(() => {
    const name = page.props.auth?.user?.name?.trim() ?? '';
    return name.split(/\s+/)[0] || 'jugador';
});

const welcomeMeepleColor = computed(() => {
    // La vinculación explícita prevalece sobre buscar un jugador por nombre.
    // Conservamos la tonalidad original del meeple, incluso en modo claro.
    const linkedColor = page.props.profile_player_color as
        | string
        | null
        | undefined;
    if (linkedColor) {
        return playerMeepleColor(null, linkedColor);
    }

    const fullName = (page.props.auth?.user?.name ?? '')
        .trim()
        .toLocaleLowerCase('es');
    const firstName = fullName.split(/\s+/)[0];
    const assigned = page.props.player_colors as
        | Record<string, string>
        | undefined;
    const colorId = assigned?.[fullName] ?? assigned?.[firstName];

    // Reutilizamos la paleta validada de Jugadores; sin color asignado, neutro.
    return (
        playerColorOptions.find((option) => option.id === colorId)?.text ??
        'text-zinc-600 dark:text-white'
    );
});

const currentSection = computed(() => {
    const path = page.url.split('?')[0];
    const section = sectionForPath(
        navGroups(
            page.props.can_access_group === true,
            false,
            page.props.can_discover_games === true,
        ),
        path,
    );

    if (section) {
        return { title: section.title, icon: section.icon ?? LayoutGrid };
    }

    if (path === '/settings' || path.startsWith('/settings/')) {
        return { title: 'Ajustes', icon: Settings };
    }

    return { title: 'Mi espacio', icon: LayoutGrid };
});
</script>

<template>
    <header
        class="clover-premium nav-premium-topbar clover-topbar flex h-14 shrink-0 items-center gap-3 border-b border-border/60 bg-background px-4 sm:px-6"
    >
        <!-- En móvil el menú se abre desde "Más" en la barra inferior. -->
        <SidebarTrigger
            class="-ml-1 hidden h-11 w-11 shrink-0 rounded-lg hover:bg-brand/10 md:inline-flex lg:h-7 lg:w-7"
        />

        <span class="hidden h-5 w-px shrink-0 bg-border/70 md:block"></span>

        <div class="flex min-w-0 items-center gap-2">
            <component
                :is="currentSection.icon"
                class="clover-section-icon size-4 shrink-0 text-highlight-ink"
            />

            <span class="truncate text-sm font-semibold text-foreground/85">
                {{ currentSection.title }}
            </span>
        </div>

        <div class="ml-auto flex min-w-0 items-center gap-3 pl-2">
            <span
                class="nav-premium-meeple flex size-9 shrink-0 items-center justify-center rounded-xl"
                aria-hidden="true"
            >
                <MeepleIcon class="size-6" :class="welcomeMeepleColor" />
            </span>
            <div class="hidden min-w-0 text-right lg:block">
                <span
                    class="block truncate text-sm leading-tight font-bold text-foreground"
                >
                    ¡Bienvenido, {{ welcomeFirstName }}!
                </span>
                <span class="block text-xs text-muted-foreground">
                    Tu ludoteca
                </span>
            </div>
        </div>
    </header>
</template>
