// Admitir únicamente enlaces web externos válidos.
export const externalUrl = (url: string | null): string | undefined => {
    if (!url) return undefined;

    try {
        const parsed = new URL(url);

        return ['http:', 'https:'].includes(parsed.protocol)
            ? parsed.href
            : undefined;
    } catch {
        return undefined;
    }
};

// Si no hay tutorial guardado, enlazamos a una búsqueda de YouTube,
// identificada claramente como búsqueda, nunca como vídeo verificado.
export const tutorialUrl = (game: {
    name: string;
    youtube_url: string | null;
}): string =>
    externalUrl(game.youtube_url) ??
    `https://www.youtube.com/results?search_query=${encodeURIComponent(
        `tutorial juego de mesa ${game.name} español`,
    )}`;
