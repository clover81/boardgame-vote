export const normalizeSearchText = (text: string): string =>
    text
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLocaleLowerCase('es')
        .replace(/['’]/g, '')
        .replace(/[^\p{L}\p{N}]+/gu, ' ');

export const gameSearchTerms = (text: string): string[] =>
    normalizeSearchText(text).split(/\s+/).filter(Boolean);

export const matchesGameName = (name: string, terms: string[]): boolean => {
    if (!terms.length) return true;

    const normalizedName = normalizeSearchText(name);
    return terms.every((term) => normalizedName.includes(term));
};
