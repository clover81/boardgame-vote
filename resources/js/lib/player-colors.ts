/** Paleta segura y compartida para identificar jugadores. */
export const playerColorOptions = [
    {
        id: 'violet',
        label: 'Morado',
        // Tonos fijos: la paleta Calm Blue reasigna las familias violet y
        // purple de Tailwind, y el morado acabaría pareciendo turquesa.
        swatch: 'bg-[#8b5cf6]',
        text: 'text-[#6d28d9] dark:text-[#c4b5fd]',
    },
    {
        id: 'pink',
        label: 'Rosa',
        swatch: 'bg-pink-500',
        text: 'text-pink-700 dark:text-pink-300',
    },
    {
        id: 'yellow',
        label: 'Amarillo',
        swatch: 'bg-yellow-400',
        text: 'player-color-yellow text-[#806600] dark:text-yellow-300',
    },
    {
        id: 'teal',
        label: 'Turquesa',
        swatch: 'bg-teal-400',
        text: 'text-teal-700 dark:text-teal-300',
    },
    {
        id: 'blue',
        label: 'Azul',
        swatch: 'bg-blue-500',
        text: 'text-blue-700 dark:text-blue-300',
    },
    {
        id: 'green',
        label: 'Verde',
        swatch: 'bg-green-500',
        text: 'text-green-700 dark:text-green-300',
    },
    {
        id: 'orange',
        label: 'Naranja',
        swatch: 'bg-orange-500',
        text: 'text-orange-700 dark:text-orange-300',
    },
    {
        id: 'red',
        label: 'Rojo',
        swatch: 'bg-red-500',
        text: 'text-red-700 dark:text-red-300',
    },
    {
        id: 'indigo',
        label: 'Índigo',
        swatch: 'bg-[#4f46e5]',
        text: 'text-[#4338ca] dark:text-[#a5b4fc]',
    },
    {
        id: 'sky',
        label: 'Celeste',
        swatch: 'bg-[#38bdf8]',
        text: 'text-[#0277bd] dark:text-[#7dd3fc]',
    },
    {
        id: 'cyan',
        label: 'Cian',
        swatch: 'bg-[#06b6d4]',
        text: 'text-[#0e7490] dark:text-[#67e8f9]',
    },
    {
        id: 'lime',
        label: 'Lima',
        swatch: 'bg-[#84cc16]',
        text: 'text-[#4d7c0f] dark:text-[#bef264]',
    },
    {
        id: 'brown',
        label: 'Marrón',
        swatch: 'bg-[#8b5a2b]',
        text: 'text-[#6b4423] dark:text-[#d6a77a]',
    },
    {
        id: 'maroon',
        label: 'Granate',
        swatch: 'bg-[#9f1239]',
        text: 'text-[#881337] dark:text-[#fda4af]',
    },
    {
        id: 'fuchsia',
        label: 'Fucsia',
        swatch: 'bg-[#d946ef]',
        text: 'text-[#a21caf] dark:text-[#f0abfc]',
    },
    {
        id: 'coral',
        label: 'Coral',
        swatch: 'bg-[#f97362]',
        text: 'text-[#c23a2a] dark:text-[#fdab9f]',
    },
] as const;

// Tonalidad original del meeple; no debe confundirse con el color
// más oscuro del texto, que se usa para asegurar legibilidad.
const meepleColors: Record<string, string> = {
    violet: 'text-[#8b5cf6]',
    pink: 'text-pink-500',
    yellow: 'player-color-yellow text-yellow-400',
    teal: 'text-teal-400',
    blue: 'text-blue-500',
    green: 'text-green-500',
    orange: 'text-orange-500',
    red: 'text-red-500',
    indigo: 'text-[#4f46e5] dark:text-[#818cf8]',
    sky: 'text-[#38bdf8]',
    cyan: 'text-[#06b6d4]',
    lime: 'text-[#84cc16]',
    brown: 'text-[#8b5a2b] dark:text-[#b07a45]',
    maroon: 'text-[#9f1239] dark:text-[#e11d48]',
    fuchsia: 'text-[#d946ef]',
    coral: 'text-[#f97362]',
};

const fallbackNames: Record<string, string> = {
    alejandro: 'violet',
    ana: 'pink',
    miki: 'yellow',
    alejo: 'teal',
};

// Se actualiza en cada navegación autenticada con los datos de la cuenta actual.
let assignedColors: Record<string, string> = {};

const normalize = (name: string | null | undefined): string =>
    (name ?? '').trim().toLocaleLowerCase('es');

export function setPlayerColors(
    colors: Record<string, string> | undefined,
): void {
    assignedColors = colors ?? {};
}

const resolvePlayerColor = (
    name: string | null | undefined,
    savedColor?: string | null,
): string => {
    const key = normalize(name);
    return savedColor || assignedColors[key] || fallbackNames[key] || '';
};

export function playerNameColor(
    name: string | null | undefined,
    savedColor?: string | null,
): string {
    const color = resolvePlayerColor(name, savedColor);
    return (
        playerColorOptions.find((option) => option.id === color)?.text ??
        'text-zinc-700 dark:text-zinc-200'
    );
}

/** Color del meeple para un id de color concreto (selector de colores). */
export function meepleColorFor(colorId: string): string {
    return meepleColors[colorId] ?? 'text-zinc-500';
}

export function playerMeepleColor(
    name: string | null | undefined,
    savedColor?: string | null,
): string {
    return (
        meepleColors[resolvePlayerColor(name, savedColor)] ?? 'text-zinc-500'
    );
}

/** Color del meeple solo si el jugador tiene uno; si no, null. */
export function playerMeepleColorIfAny(
    name: string | null | undefined,
    savedColor?: string | null,
): string | null {
    return meepleColors[resolvePlayerColor(name, savedColor)] ?? null;
}

/** Colores claros en los que una inicial blanca no se lee bien. */
const lightSwatches = new Set([
    'yellow',
    'teal',
    'green',
    'orange',
    'sky',
    'cyan',
    'lime',
    'coral',
]);

/**
 * Fondo del círculo con la inicial. Es el mismo color del jugador salvo en
 * los tonos medios donde el texto blanco no llega al contraste mínimo
 * (4,5:1): ahí se usa un tono algo más oscuro de la misma familia.
 */
const avatarSwatches: Record<string, string> = {
    violet: 'bg-[#7c3aed]',
    pink: 'bg-[#db2777]',
    red: 'bg-[#dc2626]',
    blue: 'bg-[#2563eb]',
    fuchsia: 'bg-[#c026d3]',
};

export function avatarSwatchFor(colorId: string | null): string {
    if (colorId !== null && colorId in avatarSwatches) {
        return avatarSwatches[colorId];
    }

    return (
        playerColorOptions.find((option) => option.id === colorId)?.swatch ??
        'bg-zinc-500'
    );
}

/** Color de texto para escribir encima del círculo de un jugador. */
export function swatchTextFor(colorId: string | null): string {
    return colorId !== null && lightSwatches.has(colorId)
        ? 'text-zinc-900'
        : 'text-white';
}
