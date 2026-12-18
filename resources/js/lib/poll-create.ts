import { nextTick } from 'vue';

export const formatPlayDate = (date: string | null): string => {
    if (!date) {
        return '';
    }

    return new Intl.DateTimeFormat('es-ES', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(`${date}T12:00:00`));
};

export const revealCandidateOptions = async (event: Event) => {
    const input = event.currentTarget;

    if (!(input instanceof HTMLInputElement) || !input.checked) return;
    if (!window.matchMedia('(max-width: 639px)').matches) return;

    await nextTick();

    if (!input.isConnected || !input.checked) return;

    const card = input.closest('article');
    const options = card?.querySelector('[data-candidate-options]');

    if (!options) return;

    const rect = options.getBoundingClientRect();
    const availableBottom = window.innerHeight - 20;

    // Acompañar la expansión sin saltar al final de la tarjeta.
    const distance = Math.min(
        120,
        Math.max(0, Math.ceil(rect.bottom - availableBottom)),
    );

    if (distance < 8) return;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    window.scrollBy({
        top: distance,
        behavior: reducedMotion ? 'instant' : 'smooth',
    });
};
