import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { problemReportHref } from '@/lib/problem-report';

export function useProblemReportHref() {
    const page = usePage();

    return computed(() => problemReportHref(page.url));
}
