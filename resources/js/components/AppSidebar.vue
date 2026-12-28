<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { CalendarPlus } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

import NavMain from '@/components/NavMain.vue';
import SidebarAppearanceSwitcher from '@/components/SidebarAppearanceSwitcher.vue';
import SidebarInstallApp from '@/components/SidebarInstallApp.vue';
import SidebarReportProblem from '@/components/SidebarReportProblem.vue';
import NavUser from '@/components/NavUser.vue';
import { formatAppVersion } from '@/lib/app-version';
import { navGroups, withoutBottomNav } from '@/lib/navigation';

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

// Fecha del despliegue: así se sabe si el móvil ya tiene el último cambio.
const appVersion = formatAppVersion(__APP_BUILT_AT__);

const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();

const closeMobileSidebar = () => {
    if (isMobile.value) setOpenMobile(false);
};

// Cerrar también cuando se navega desde el menú de usuario u otra ruta Inertia.
watch(() => page.url, closeMobileSidebar);

const guestOnly = computed(() => page.props.guest_only_nav === true);

// En el móvil, "Más" solo enseña lo que no está ya en la barra inferior,
// para que Jugadores, Estadísticas y Grupo se vean sin hacer scroll.
const groups = computed(() => {
    const all = navGroups(
        page.props.can_access_group === true,
        guestOnly.value,
        page.props.can_discover_games === true,
    );

    return isMobile.value ? withoutBottomNav(all, guestOnly.value) : all;
});
</script>

<template>
    <Sidebar
        collapsible="icon"
        variant="inset"
        class="border-r border-brand/10 dark:border-highlight/10"
    >
        <SidebarHeader
            class="clover-premium nav-premium-header gap-4 px-3 pt-4 pb-4 max-md:gap-3 max-md:pt-3 max-md:pb-2"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/dashboard" @click="closeMobileSidebar">
                            <AppLogoIcon
                                class="nav-premium-brand size-9 rounded-xl"
                            />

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

            <SidebarMenu v-if="!guestOnly">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        tooltip="Nueva sesión de juegos"
                        class="clover-primary nav-premium-primary h-11 rounded-xl bg-brand px-3 font-bold text-white hover:bg-brand-hover hover:text-white active:bg-brand-hover active:text-white"
                    >
                        <Link
                            href="/meetups/create"
                            @click="closeMobileSidebar"
                        >
                            <CalendarPlus
                                class="palette-sidebar-primary-icon size-4 text-highlight-ink"
                            />
                            <span>Nueva sesión de juegos</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :groups="groups" />
        </SidebarContent>

        <SidebarFooter class="border-t border-border pt-3">
            <SidebarInstallApp />
            <SidebarReportProblem />
            <SidebarAppearanceSwitcher />
            <NavUser />
            <p
                v-if="appVersion"
                class="px-2 pt-1 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden"
            >
                {{ appVersion }}
            </p>
        </SidebarFooter>
    </Sidebar>

    <slot />
</template>
