export const getPollBackPath = (back: string | null): string | null =>
    back === '/dashboard' ||
    back === '/statistics' ||
    back === '/games' ||
    back?.startsWith('/games?') ||
    /^\/games\/[1-9]\d*(?:\?[^#\r\n]*)?$/u.test(back ?? '') ||
    back?.startsWith('/polls?')
        ? back
        : null;

export const getPollReturnUrl = (pageUrl: string): string | null => {
    const raw = new URLSearchParams(pageUrl.split('?')[1] ?? '').get(
        'poll_return',
    );

    if (!raw) return null;

    const match = raw.match(/^\/polls\/[1-9]\d*(?:\?([^#]*))?$/);
    if (!match) return null;

    const input = new URLSearchParams(match[1] ?? '');
    const clean = new URLSearchParams();

    const origin = input.get('from');
    if (origin === 'history' || origin === 'meetup') {
        clean.set('from', origin);
    }

    const back = getPollBackPath(input.get('back'));
    if (back) {
        clean.set('back', back);
    }

    const path = raw.split('?')[0];
    return `${path}${clean.size ? `?${clean}` : ''}`;
};
