/**
 * Formatos de las fichas de juego. Los formateadores de Intl se crean una
 * sola vez: dentro de <script setup> se crearían de nuevo en cada ficha, y
 * con cientos de fichas era de lo más lento al pintar el catálogo.
 */
const playDate = new Intl.DateTimeFormat('es-ES', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});
const complexityOneDecimal = new Intl.NumberFormat('es-ES', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});
const complexityTwoDecimals = new Intl.NumberFormat('es-ES', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** «3 mar 2026», o «Nunca» sin fecha (fecha AAAA-MM-DD). */
export function formatPlayDate(date: string | null): string {
    if (!date) return 'Nunca';

    return playDate.format(new Date(`${date}T12:00:00`));
}

/** «2,5» (Mis juegos). */
export function formatComplexity(value: number | string): string {
    return complexityOneDecimal.format(Number(value));
}

/** «2,50» (catálogo compartido). */
export function formatComplexityPrecise(value: number | string): string {
    return complexityTwoDecimals.format(Number(value));
}
