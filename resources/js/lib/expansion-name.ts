const SEPARATORS = [' – ', ' — ', ' - ', ': '];

const normalize = (value: string): string =>
    value.toLocaleLowerCase('es').replace(/\s+/g, ' ').trim();

/**
 * Nombre corto de una expansión cuando se muestra junto a su juego base.
 *
 * BoardGameGeek suele repetir el juego al principio ("Star Wars: Outer Rim –
 * Unfinished Business"). Si ese prefijo coincide con el inicio del nombre del
 * juego, se quita y queda solo lo propio de la expansión. Si no, se deja el
 * nombre completo.
 */
export function shortExpansionName(
    gameName: string,
    expansionName: string,
): string {
    const game = normalize(gameName);
    let best = '';

    for (const separator of SEPARATORS) {
        let index = expansionName.indexOf(separator);

        while (index > 0) {
            const prefix = normalize(expansionName.slice(0, index));

            if (
                prefix.length > best.length &&
                (game === prefix || game.startsWith(`${prefix} `))
            ) {
                best = expansionName.slice(0, index + separator.length);
            }

            index = expansionName.indexOf(separator, index + 1);
        }
    }

    const rest = expansionName.slice(best.length).trim();

    return rest.length > 0 ? rest : expansionName;
}
