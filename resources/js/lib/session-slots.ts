/**
 * Nombre de cada turno de una sesión de dos partidas. Es el mismo en la
 * asistencia, las votaciones y los enlaces de los invitados.
 */
export function slotName(slot: number | null | undefined): string {
    return slot === 2 ? 'Segunda partida' : 'Primera partida';
}

/** En mitad de una frase: «la votación de la segunda partida». */
export function slotNameLower(slot: number | null | undefined): string {
    return slotName(slot).toLowerCase();
}

/** Sufijo con el que se nombran las votaciones de cada turno. */
export const slotSuffixPattern =
    /\s*[·–—-]\s*(?:Juego\s*[12]|(?:Primera|Segunda)\s+partida)\s*$/iu;
