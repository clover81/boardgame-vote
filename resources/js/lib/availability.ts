/**
 * «Buscar fecha entre todos»: lógica de la rejilla de disponibilidad, sin
 * Vue, para poder probarla. Cada día propuesto es una lista de medias horas
 * reales (el servidor ya tiene en cuenta el cambio de hora); cada media hora
 * está vacía, «puede» o «quizá».
 */

export type SlotState = 'yes' | 'maybe';
export type Brush = SlotState | 'clear';

export interface Slot {
    index: number;
    label: string;
    hour: number;
    minute: number;
}

export interface AvailabilityWindow {
    id: number;
    date: string;
    weekday: string;
    day: number;
    month: string;
    label: string;
    short_label: string;
    start_time: string;
    end_time: string;
    end_label: string;
    crosses_midnight: boolean;
    slots: Slot[];
    past: boolean;
}

export interface AvailabilityRange {
    window: number;
    from: number;
    to: number;
    state: SlotState;
}

/** Estado de cada media hora de cada día: window id → índice → estado. */
export type Draft = Record<number, Record<number, SlotState>>;

export function draftFromRanges(ranges: AvailabilityRange[]): Draft {
    const draft: Draft = {};

    for (const range of ranges) {
        const day = (draft[range.window] ??= {});
        for (let slot = range.from; slot < range.to; slot++) {
            // Si se solapan, «puede» gana a «quizá», igual que en el servidor.
            day[slot] = day[slot] === 'yes' ? 'yes' : range.state;
        }
    }

    return draft;
}

/** Tramos seguidos con el mismo estado, ordenados. */
export function rangesFromDraft(draft: Draft): AvailabilityRange[] {
    const ranges: AvailabilityRange[] = [];

    for (const [windowId, slots] of Object.entries(draft)) {
        const indexes = Object.keys(slots)
            .map(Number)
            .sort((a, b) => a - b);
        let current: AvailabilityRange | null = null;

        for (const index of indexes) {
            const state = slots[index];
            if (current && current.to === index && current.state === state) {
                current.to = index + 1;
                continue;
            }
            current = {
                window: Number(windowId),
                from: index,
                to: index + 1,
                state,
            };
            ranges.push(current);
        }
    }

    return ranges.sort((a, b) => a.window - b.window || a.from - b.from);
}

/** Pinta [from, to) de un día con el pincel elegido. Devuelve un borrador nuevo. */
export function paint(
    draft: Draft,
    windowId: number,
    from: number,
    to: number,
    brush: Brush,
): Draft {
    const day = { ...draft[windowId] };

    for (let slot = Math.min(from, to); slot < Math.max(from, to); slot++) {
        if (brush === 'clear') delete day[slot];
        else day[slot] = brush;
    }

    const next = { ...draft, [windowId]: day };
    if (Object.keys(day).length === 0) delete next[windowId];

    return next;
}

/**
 * Minuto de reloj de cada media hora, contando desde la medianoche del día
 * propuesto: tras cruzar la medianoche sigue por encima de 1440. La hora
 * repetida de octubre conserva su minuto de reloj (no es un salto de día).
 */
export function wallMinutes(slots: Slot[]): number[] {
    let offset = 0;
    let previous = -1;

    return slots.map((slot) => {
        const minute = slot.hour * 60 + slot.minute;
        if (previous >= 0 && minute + offset < previous - 12 * 60)
            offset += 24 * 60;
        previous = minute + offset;

        return previous;
    });
}

/** Índices de un día entre dos horas de reloj [desde, hasta); «hasta» ≤ «desde» cruza la medianoche. */
export function slotsBetween(
    window: AvailabilityWindow,
    from: string,
    to: string,
): [number, number] | null {
    const minutes = wallMinutes(window.slots);
    const start = toMinutes(from);
    let end = toMinutes(to);
    if (end <= start) end += 24 * 60;

    // Un horario que empieza de madrugada cuenta desde el día siguiente.
    const shift =
        minutes.length && minutes[0] > start && minutes[0] - start >= 12 * 60
            ? 24 * 60
            : 0;
    const inside = minutes
        .map((minute, index) => ({ minute, index }))
        .filter(({ minute }) => minute >= start + shift && minute < end + shift)
        .map(({ index }) => index);

    if (inside.length === 0) return null;

    return [inside[0], inside[inside.length - 1] + 1];
}

/** Aplica el mismo horario a varios días; «todo» usa el horario completo de cada uno. */
export function applyToDays(
    draft: Draft,
    windows: AvailabilityWindow[],
    windowIds: number[],
    range: 'all' | { from: string; to: string },
    brush: Brush,
): Draft {
    let next = draft;

    for (const window of windows) {
        if (!windowIds.includes(window.id) || window.past) continue;
        const span =
            range === 'all'
                ? ([0, window.slots.length] as [number, number])
                : slotsBetween(window, range.from, range.to);
        if (span) next = paint(next, window.id, span[0], span[1], brush);
    }

    return next;
}

/** Propuestas rápidas para un día: todo, y las dos mitades en hora en punto. */
export function presets(
    window: AvailabilityWindow,
): Array<{ key: string; label: string; from: string; to: string }> {
    const slots = window.slots;
    if (slots.length === 0) return [];

    const all = {
        key: 'all',
        label: `${window.start_time}–${window.end_label}`,
        from: window.start_time,
        to: window.end_label,
    };
    if (slots.length < 4) return [all];

    let middle = Math.round(slots.length / 2);
    while (middle < slots.length - 1 && slots[middle].minute !== 0) middle++;
    const split = slots[middle].label;

    return [
        all,
        {
            key: 'first',
            label: `${window.start_time}–${split}`,
            from: window.start_time,
            to: split,
        },
        {
            key: 'second',
            label: `${split}–${window.end_label}`,
            from: split,
            to: window.end_label,
        },
    ];
}

/** Resumen de un día del borrador: «17:00–20:00 · 21:00–23:00 quizá». */
export function daySummary(window: AvailabilityWindow, draft: Draft): string {
    const ranges = rangesFromDraft({ [window.id]: draft[window.id] ?? {} });
    if (ranges.length === 0) return 'Sin marcar';

    return ranges
        .map((range) => {
            const from = window.slots[range.from]?.label ?? window.start_time;
            const to = window.slots[range.to]?.label ?? window.end_label;

            return `${from}–${to}${range.state === 'maybe' ? ' (quizá)' : ''}`;
        })
        .join(' · ');
}

export function sameDraft(a: Draft, b: Draft): boolean {
    return (
        JSON.stringify(rangesFromDraft(a)) ===
        JSON.stringify(rangesFromDraft(b))
    );
}

/** Horas en punto agrupadas para pintar la rejilla sin partir una hora en dos filas. */
export function hourGroups(
    slots: Slot[],
): Array<{ label: string; slots: Slot[] }> {
    const groups: Array<{ label: string; slots: Slot[] }> = [];

    for (const slot of slots) {
        const last = groups[groups.length - 1];
        if (last && slot.minute !== 0 && last.slots.length < 2) {
            last.slots.push(slot);
        } else {
            groups.push({
                label: String(slot.hour).padStart(2, '0'),
                slots: [slot],
            });
        }
    }

    return groups;
}

/** «2 h 30 min», «3 h», «45 min». */
export function durationLabel(minutes: number): string {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;
    if (hours === 0) return `${rest} min`;

    return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}

/** Cuántos pueden, en palabras, sin depender del color. */
export function peopleLabel(yes: number, maybe: number): string {
    const sure = `${yes} ${yes === 1 ? 'puede' : 'pueden'}`;

    return maybe > 0 ? `${sure} · ${maybe} quizá` : sure;
}

export function heatDescription(
    total: number,
    yes: number,
    maybe: number,
): string {
    if (yes === 0 && maybe === 0) return 'nadie puede todavía';
    if (yes === 0) return `nadie seguro, ${maybe} quizá`;

    return `hasta ${yes} de ${total} ${yes === 1 ? 'puede' : 'pueden'}${maybe ? ` y ${maybe} quizá` : ''}`;
}

/** Añade fechas hasta el límite, sin quitar las que ya se eligieron. */
export function appendCandidateDates(
    selected: string[],
    candidates: string[],
    maximum: number,
): string[] {
    const dates = new Set(selected);

    for (const date of candidates) {
        if (dates.size >= maximum) break;
        dates.add(date);
    }

    return [...dates].sort();
}

/** Fechas de un mes en semanas de lunes a domingo (null = hueco). */
export function monthGrid(
    year: number,
    month: number,
): Array<Array<string | null>> {
    const first = new Date(Date.UTC(year, month, 1));
    const days = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    const lead = (first.getUTCDay() + 6) % 7;
    const cells: Array<string | null> = Array.from(
        { length: lead },
        () => null,
    );

    for (let day = 1; day <= days; day++) {
        cells.push(
            `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`,
        );
    }
    while (cells.length % 7) cells.push(null);

    const weeks: Array<Array<string | null>> = [];
    for (let i = 0; i < cells.length; i += 7) weeks.push(cells.slice(i, i + 7));

    return weeks;
}

export function monthTitle(year: number, month: number): string {
    const name = new Intl.DateTimeFormat('es-ES', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, month, 1)));

    return name.charAt(0).toUpperCase() + name.slice(1);
}

/** Opciones de hora cada media hora, de 00:00 a 23:30. */
export function halfHours(): string[] {
    return Array.from(
        { length: 48 },
        (_, i) =>
            `${String(Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`,
    );
}

function toMinutes(time: string): number {
    const [hour, minute] = time.split(':').map(Number);

    return hour * 60 + minute;
}

/**
 * Cuánto falta para el plazo, en palabras y siempre en hora de Madrid:
 * «Cierra en 3 días», «Cierra mañana a las 20:00», «Cierra hoy a las
 * 20:00», «Cierra en 45 min». Sin plazo o ya vencido, null.
 */
export function countdownLabel(
    closesAt: string | null,
    now: Date = new Date(),
): string | null {
    if (!closesAt) return null;
    const close = new Date(closesAt);
    const minutes = Math.floor((close.getTime() - now.getTime()) / 60000);
    if (Number.isNaN(minutes) || close.getTime() <= now.getTime()) return null;
    if (minutes === 0) return 'Cierra en menos de 1 min';
    if (minutes < 60) return `Cierra en ${minutes} min`;

    const madrid = (date: Date) =>
        new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Europe/Madrid',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(date);
    const clock = new Intl.DateTimeFormat('es-ES', {
        timeZone: 'Europe/Madrid',
        hour: '2-digit',
        minute: '2-digit',
    }).format(close);
    const days = Math.round(
        (Date.parse(madrid(close)) - Date.parse(madrid(now))) / 86400000,
    );

    if (days === 0) return `Cierra hoy a las ${clock}`;
    if (days === 1) return `Cierra mañana a las ${clock}`;

    return `Cierra en ${days} días`;
}

/**
 * Mensaje para compartir la mejor opción por WhatsApp: solo números, nunca
 * nombres ni enlaces personales.
 */
export function bestOptionShareText(
    pollName: string,
    option: {
        day_label: string;
        time_label: string;
        yes_count: number;
        maybe_count: number;
    },
    total: number,
): string {
    const maybe = option.maybe_count ? ` (y ${option.maybe_count} quizá)` : '';

    return `📅 «${pollName}»: la mejor fecha por ahora es el ${option.day_label.toLowerCase()}, ${option.time_label}. Podemos ${option.yes_count} de ${total}${maybe}. ¿La cerramos?`;
}

/**
 * Tramos de un día para la mini franja del calendario: posición y ancho en
 * porcentaje del horario, e intensidad de 0 a 1 respecto al mejor momento
 * de ese día (quizá cuenta la mitad), para que se vea cuándo se concentra
 * la gente aunque nunca coincidan muchos. «peak» marca los tramos punta.
 */
export function stripSegments(
    segments: Array<{ from: number; to: number; yes: number; maybe: number }>,
    slots: number,
    total: number,
): Array<{ left: number; width: number; intensity: number; peak: boolean }> {
    if (slots <= 0 || total <= 0) return [];
    const score = (segment: { yes: number; maybe: number }) =>
        segment.yes + segment.maybe / 2;
    const present = segments.filter(
        (segment) => segment.yes + segment.maybe > 0,
    );
    const best = Math.max(0, ...present.map(score));

    return present.map((segment) => ({
        left: (segment.from / slots) * 100,
        width: ((segment.to - segment.from) / slots) * 100,
        intensity: best ? score(segment) / best : 0,
        peak: best > 0 && score(segment) === best,
    }));
}

/**
 * Iniciales para distinguir meeples: una letra, o dos si varias personas
 * empiezan igual (la segunda del nombre o, con dos palabras, la del segundo).
 */
export function meepleInitials(
    people: Array<{ id: number; name: string }>,
): Map<number, string> {
    const words = (name: string) =>
        name
            .replace(/\s*\(tú\)\s*$/u, '')
            .trim()
            .split(/\s+/u)
            .filter(Boolean);
    const first = (name: string) =>
        (words(name)[0]?.[0] ?? '').toLocaleUpperCase('es');
    const counts = new Map<string, number>();
    for (const person of people) {
        const letter = first(person.name);
        counts.set(letter, (counts.get(letter) ?? 0) + 1);
    }

    const candidates = people.map((person) => {
        const letter = first(person.name);
        if (!letter) return { ...person, letter: '?', label: '?' };
        if ((counts.get(letter) ?? 0) < 2)
            return { ...person, letter, label: letter };
        const [one, two] = words(person.name);
        const second = two
            ? two[0].toLocaleUpperCase('es')
            : (one[1] ?? '').toLocaleLowerCase('es');

        return { ...person, letter, label: letter + second };
    });
    const labelCounts = new Map<string, number>();
    for (const { label } of candidates) {
        labelCounts.set(label, (labelCounts.get(label) ?? 0) + 1);
    }
    const result = new Map<number, string>();
    const used = new Set<string>();
    for (const { id, label } of candidates) {
        if (labelCounts.get(label) === 1) {
            result.set(id, label);
            used.add(label);
        }
    }

    // Los empates reales (Ana, Andrea, Anabel) reciben un sufijo estable
    // por id, independiente del orden en cada opción.
    for (const { id, letter } of candidates.sort((a, b) => a.id - b.id)) {
        if (result.has(id)) continue;
        let number = 1;
        while (used.has(`${letter}${number}`)) number++;
        const label = `${letter}${number}`;
        result.set(id, label);
        used.add(label);
    }

    return result;
}

/** «Ana», «Ana y Bea», «Ana, Bea y Carlos». */
export function namesList(names: string[]): string {
    if (names.length <= 1) return names[0] ?? '';

    return `${names.slice(0, -1).join(', ')} y ${names[names.length - 1]}`;
}

/**
 * Reparto de meeples de una opción: cuatro estados, con un tope visual.
 */
export function meepleRow<T>(
    yes: T[],
    maybe: T[],
    no: T[],
    pending: T[],
    limit = 8,
): {
    shown: Array<{ item: T; state: 'yes' | 'maybe' | 'no' | 'pending' }>;
    hidden: number;
} {
    const all = [
        ...yes.map((item) => ({ item, state: 'yes' as const })),
        ...maybe.map((item) => ({ item, state: 'maybe' as const })),
        ...no.map((item) => ({ item, state: 'no' as const })),
        ...pending.map((item) => ({ item, state: 'pending' as const })),
    ];

    return {
        shown: all.slice(0, limit),
        hidden: Math.max(0, all.length - limit),
    };
}

/** Los que no pueden ya han respondido; los pendientes aún no. */
export function remainingAvailability(
    total: number,
    responded: number,
    yes: number,
    maybe: number,
): { no: number; pending: number } {
    return {
        no: Math.max(0, responded - yes - maybe),
        pending: Math.max(0, total - responded),
    };
}
