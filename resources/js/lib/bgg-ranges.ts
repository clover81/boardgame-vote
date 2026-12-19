// Rangos (jugadores, duración) recibidos de BoardGameGeek. Un valor que no
// es un entero positivo, o supera el máximo admitido, se descarta; un rango
// invertido se descarta entero para no guardar datos contradictorios.
export const bggRange = (
    min: unknown,
    max: unknown,
    upper = Number.POSITIVE_INFINITY,
): { min: number | null; max: number | null } => {
    const valid = (value: unknown): number | null =>
        typeof value === 'number' &&
        Number.isInteger(value) &&
        value > 0 &&
        value <= upper
            ? value
            : null;

    const from = valid(min);
    const to = valid(max);

    return from !== null && to !== null && from > to
        ? { min: null, max: null }
        : { min: from, max: to };
};
