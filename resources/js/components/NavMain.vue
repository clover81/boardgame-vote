<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { sectionForPath } from '@/lib/navigation';
import type { NavGroup } from '@/types';

const props = defineProps<{
    groups: NavGroup[];
}>();

const page = usePage();
const { isMobile, setOpenMobile } = useSidebar();

const closeMobileSidebar = () => {
    if (isMobile.value) setOpenMobile(false);
};

// Mantener marcada la sección también al abrir sus páginas interiores.
const activeSection = computed(() => sectionForPath(props.groups, page.url));
</script>

<template>
    <SidebarGroup
        v-for="group in groups"
        :key="group.label ?? group.items[0]?.title"
        class="clover-premium nav-premium-group px-2 py-1 max-md:py-0"
    >
        <SidebarGroupLabel
            v-if="group.label"
            class="px-3 text-[10px] font-bold tracking-[0.18em] text-brand-ink/70 uppercase max-md:h-7 dark:text-highlight-ink/70"
        >
            {{ group.label }}
        </SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in group.items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="activeSection?.href === item.href"
                    :tooltip="item.title"
                    class="clover-nav-item nav-premium-item h-10 rounded-xl px-3 font-medium transition-colors hover:bg-brand/10 hover:text-brand-ink data-[active=true]:bg-brand data-[active=true]:font-bold data-[active=true]:text-white dark:hover:bg-highlight/10 dark:hover:text-highlight-ink dark:data-[active=true]:bg-highlight dark:data-[active=true]:text-black"
                >
                    <Link :href="item.href" @click="closeMobileSidebar">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
