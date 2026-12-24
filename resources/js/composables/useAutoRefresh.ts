import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

import {
    AUTO_REFRESH_INTERVAL_MS,
    AUTO_REFRESH_STALE_MS,
    autoRefreshDue,
} from '@/lib/auto-refresh';

/**
 * Vuelve a pedir `only` cada `interval` mientras la pantalla está a la vista,
 * y al volver a ella si los datos se han quedado viejos. Nunca interrumpe:
 * espera si hay otra visita en marcha o si `busy()` (un formulario a medias).
 */
export function useAutoRefresh(options: {
    /** Sin `only`, se recarga la pantalla entera. */
    only?: () => string[];
    enabled: () => boolean;
    busy?: () => boolean;
    interval?: number;
    onSuccess?: () => void;
}) {
    const interval = options.interval ?? AUTO_REFRESH_INTERVAL_MS;
    const refreshing = ref(false);
    const failed = ref(false);
    const lastUpdated = ref(Date.now());
    const now = ref(Date.now());
    let visits = 0;
    let timer: ReturnType<typeof setInterval> | null = null;
    let resumeTimer: ReturnType<typeof setTimeout> | null = null;
    const stop: Array<() => void> = [];

    const canRefresh = () =>
        !refreshing.value &&
        visits === 0 &&
        options.enabled() &&
        !(options.busy?.() ?? false);

    const refreshNow = () => {
        if (!canRefresh()) return;

        refreshing.value = true;
        router.reload({
            ...(options.only ? { only: options.only() } : {}),
            onSuccess: () => {
                failed.value = false;
                lastUpdated.value = Date.now();
                options.onSuccess?.();
            },
            onNetworkError: () => {
                failed.value = true;
                return false;
            },
            onFinish: () => {
                refreshing.value = false;
            },
        });
    };

    const tick = (after: number) => {
        now.value = Date.now();
        if (document.hidden) return;
        if (autoRefreshDue(lastUpdated.value, now.value, after)) refreshNow();
    };

    const onVisibilityChange = () => {
        if (document.hidden) return;
        // La app puede recargar la pantalla entera al volver: se le deja
        // empezar y solo se actualiza si nadie lo ha hecho ya.
        if (resumeTimer) clearTimeout(resumeTimer);
        resumeTimer = setTimeout(() => tick(AUTO_REFRESH_STALE_MS), 800);
    };

    onMounted(() => {
        stop.push(
            router.on('start', () => {
                visits++;
            }),
            router.on('finish', () => {
                visits = Math.max(0, visits - 1);
            }),
            // Cualquier recarga de esta pantalla cuenta como actualizada.
            router.on('success', () => {
                lastUpdated.value = Date.now();
                failed.value = false;
            }),
        );
        timer = setInterval(() => tick(interval), Math.min(interval, 5_000));
        document.addEventListener('visibilitychange', onVisibilityChange);
    });

    onBeforeUnmount(() => {
        stop.forEach((remove) => remove());
        if (timer) clearInterval(timer);
        if (resumeTimer) clearTimeout(resumeTimer);
        document.removeEventListener('visibilitychange', onVisibilityChange);
    });

    return { refreshing, failed, lastUpdated, now, refreshNow };
}
