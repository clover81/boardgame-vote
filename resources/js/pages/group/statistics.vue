<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import GroupStatisticsPanel from '@/components/GroupStatisticsPanel.vue';
import ScrollToTopProgress from '@/components/ScrollToTopProgress.vue';
import type { GroupStatistics, GroupView } from '@/types/group-statistics';

defineProps<{
    groupStatistics: GroupStatistics;
    groupView: GroupView;
}>();
</script>

<template>
    <Head title="Estadísticas · Nuestro grupo" />
    <div
        class="clover-premium statistics-premium mx-auto box-border w-full max-w-7xl min-w-0 px-4 pt-4 pb-24 sm:px-6 sm:pt-6"
    >
        <GroupStatisticsPanel
            :statistics="groupStatistics"
            :group-view="groupView"
        />
    </div>
    <ScrollToTopProgress :remember-position="false" compact-on-mobile />
</template>
