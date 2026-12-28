<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useProblemReportHref } from '@/composables/useProblemReportHref';

const href = useProblemReportHref();
</script>

<template>
    <SidebarMenu>
        <SidebarMenuItem>
            <SidebarMenuButton
                as-child
                tooltip="Avisar de un problema"
                class="h-10 rounded-xl px-3 font-medium hover:bg-brand/10 hover:text-brand-ink dark:hover:bg-highlight/10 dark:hover:text-highlight-ink"
            >
                <Link :href="href" data-report-problem-link>
                    <LifeBuoy class="text-brand-ink dark:text-highlight-ink" />
                    <span>Avisar de un problema</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    </SidebarMenu>
</template>
