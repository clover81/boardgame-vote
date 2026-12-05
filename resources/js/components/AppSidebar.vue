<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import {
    BarChart3,
    CalendarHeart,
    Dices,
    Gamepad2,
    History,
    LibraryBig,
    Users,
    Vote,
} from '@lucide/vue';

import NavMain from '@/components/NavMain.vue';
import SidebarAppearanceSwitcher from '@/components/SidebarAppearanceSwitcher.vue';
import NavUser from '@/components/NavUser.vue';

import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';

import type { NavItem } from '@/types';

const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();

const closeMobileSidebar = () => {
    if (isMobile.value) setOpenMobile(false);
};

// Cerrar también cuando se navega desde el menú de usuario u otra ruta Inertia.
watch(() => page.url, closeMobileSidebar);

const mainNavItems = computed<NavItem[]>(() => [
    { title: 'Mi colección', href: '/games', icon: Gamepad2 },
    { title: 'Organizar partidas', href: '/meetups', icon: CalendarHeart },
    { title: 'Votaciones', href: '/polls', icon: Vote },
    { title: 'Mis partidas', href: '/plays', icon: History },
    { title: 'Colecciones', href: '/collections', icon: LibraryBig },
    { title: 'Jugadores', href: '/players', icon: Users },
    {
        title: 'Estadísticas',
        href: '/statistics',
        icon: BarChart3,
    },
    ...(page.props.can_access_group === true
        ? [
              {
                  title: 'Nuestro grupo',
                  href: '/group',
                  icon: Users,
              },
          ]
        : []),
]);
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        class="border-r border-[#5200FF]/10 dark:border-[#CCFF00]/10"
    >
        <SidebarHeader
            class="clover-premium nav-premium-header gap-4 px-3 pt-4 pb-4"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/games" @click="closeMobileSidebar">
                            <div
                                class="clover-brand nav-premium-brand flex size-9 shrink-0 items-center justify-center rounded-xl bg-[#5200FF]"
                            >
                                <Dices
                                    class="palette-sidebar-primary-icon size-5 text-[#CCFF00]"
                                />
                            </div>

                            <div class="grid min-w-0 flex-1 text-left">
                                <span class="truncate text-sm font-extrabold">
                                    Juegos de mesa
                                </span>
                                <span
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    Clover
                                </span>
                            </div>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>

            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        tooltip="Crear votación"
                        class="clover-primary nav-premium-primary h-11 rounded-xl bg-[#5200FF] px-3 font-bold text-white hover:bg-[#4200D0] hover:text-white active:bg-[#4200D0] active:text-white"
                    >
                        <Link href="/polls/create" @click="closeMobileSidebar">
                            <Vote
                                class="palette-sidebar-primary-icon size-4 text-[#CCFF00]"
                            />
                            <span>Crear votación</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter class="border-t border-border pt-3">
            <SidebarAppearanceSwitcher />
            <NavUser />
        </SidebarFooter>
    </Sidebar>

    <slot />
</template>
