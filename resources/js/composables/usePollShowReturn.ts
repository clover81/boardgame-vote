import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { backLink } from '@/lib/back-link';
import { getPollBackPath } from '@/lib/poll-return';

/**
 * De dónde se llegó a la ficha de una votación (quedada, historial o listado
 * con filtros) y cómo conservarlo en los enlaces y acciones de la ficha.
 */
export function usePollShowReturn(meetupId: () => number | null) {
    const page = usePage();
    const pollQuery = computed(
        () => new URLSearchParams(page.url.split('?')[1]?.split('#')[0]),
    );
    const fromHistory = computed(
        () => pollQuery.value.get('from') === 'history',
    );
    const fromMeetup = computed(
        () => meetupId() !== null && pollQuery.value.get('from') === 'meetup',
    );
    const meetupPreparationUrl = computed(
        () => `/meetups/${meetupId()}?focus=preparar-juegos#preparar-juegos`,
    );
    const backToPolls = computed(
        () => getPollBackPath(pollQuery.value.get('back')) ?? '/polls',
    );
    const pollBackLink = computed(() =>
        backLink(
            fromMeetup.value
                ? meetupPreparationUrl.value
                : fromHistory.value
                  ? '/plays'
                  : backToPolls.value,
        ),
    );

    const withPollReturn = (path: string) => {
        const params = new URLSearchParams();

        if (fromMeetup.value) params.set('from', 'meetup');
        if (backToPolls.value !== '/polls') {
            params.set('back', backToPolls.value);
        }

        return params.size
            ? `${path}${path.includes('?') ? '&' : '?'}${params}`
            : path;
    };

    const pollNavigationUrl = (id: number): string =>
        withPollReturn(
            `/polls/${id}${fromHistory.value ? '?from=history' : ''}`,
        );

    return {
        pollQuery,
        fromHistory,
        fromMeetup,
        meetupPreparationUrl,
        backToPolls,
        pollBackLink,
        withPollReturn,
        pollNavigationUrl,
    };
}
