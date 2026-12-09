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

export function playerMeepleColor(
    name: string | null | undefined,
    savedColor?: string | null,
): string {
    return (
        meepleColors[resolvePlayerColor(name, savedColor)] ?? 'text-zinc-500'
    );
}
