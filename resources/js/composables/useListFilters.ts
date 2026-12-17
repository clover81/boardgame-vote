import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';

export const useListFilters = (
    path: string,
    getFilters: () => Record<string, string | number | undefined>,
) => {
    const filterStatus = ref<'idle' | 'pending' | 'failed'>('idle');
    let timer: ReturnType<typeof setTimeout> | null = null;
    let revision = 0;
    let cancelRequest: (() => void) | null = null;

    const cancelScheduledFilters = () => {
        if (timer === null) return;

        clearTimeout(timer);
        timer = null;
        filterStatus.value = 'idle';
    };

    const cancelVisit = () => {
        revision += 1;
        cancelRequest?.();
        cancelRequest = null;
    };

    const applyFilters = () => {
        cancelScheduledFilters();
        cancelVisit();
        const current = revision;
        filterStatus.value = 'pending';

        router.get(path, getFilters(), {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onCancelToken: (token) => {
                cancelRequest = () => token.cancel();
            },
            onNetworkError: () => {
                if (current === revision) filterStatus.value = 'failed';

                return false;
            },
            onFinish: () => {
                if (current !== revision) return;

                cancelRequest = null;
                if (filterStatus.value === 'pending')
                    filterStatus.value = 'idle';
            },
        });
    };

    const scheduleFilters = (delay: number) => {
        cancelScheduledFilters();
        cancelVisit();
        filterStatus.value = 'pending';
        timer = setTimeout(applyFilters, delay);
    };

    const flushScheduledFilters = () => {
        if (timer !== null) applyFilters();
    };

    onBeforeUnmount(() => {
        cancelScheduledFilters();
        cancelVisit();
    });

    return {
        filterStatus,
        applyFilters,
        scheduleFilters,
        flushScheduledFilters,
        cancelScheduledFilters,
    };
};
