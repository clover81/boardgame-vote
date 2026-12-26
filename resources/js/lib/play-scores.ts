// Puntuaciones opcionales de una partida. En el formulario se escriben como
// texto (admite coma o punto, signo y hasta dos decimales); vacío significa
// «sin puntuación», que no es lo mismo que cero.

export type ScoreInputs = Record<number, string>;

const SCORE_PATTERN = /^-?0*\d{1,8}(?:[.,]\d{1,2})?$/;

const tidy = (text: string): string =>
    text.trim().replace(/\s+/g, '').replace(/^[−–]/, '-').replace(/^\+/, '');

// null si está vacío; undefined si no es una puntuación válida.
export const parseScore = (
    text: string | null | undefined,
): string | null | undefined => {
    const value = tidy(text ?? '');

    if (value === '') return null;

    return SCORE_PATTERN.test(value) ? value.replace(',', '.') : undefined;
};

export const isValidScore = (text: string | null | undefined): boolean =>
    parseScore(text) !== undefined;

export const SCORE_RANGE_MESSAGE =
    'Como máximo 99.999.999,99, en positivo o en negativo.';

// Qué le pasa a un valor no válido, dicho para quien lo escribe; null si
// está vacío o es válido.
export const scoreProblem = (
    text: string | null | undefined,
): string | null => {
    if (isValidScore(text)) return null;

    const match = /^-?(\d+)(?:[.,](\d+))?$/.exec(tidy(text ?? ''));
    if (!match) return 'Escribe solo un número, por ejemplo 12 o 7,5.';
    if (match[1].replace(/^0+(?=\d)/, '').length > 8)
        return SCORE_RANGE_MESSAGE;

    return 'Usa como mucho 2 decimales.';
};

// Primer error del servidor para unas puntuaciones (el campo o sus hijos).
export const scoreServerError = (
    errors: Record<string, string | undefined>,
    fields: string[],
): string | undefined =>
    Object.entries(errors).find(
        ([key, message]) =>
            message &&
            fields.some(
                (field) => key === field || key.startsWith(`${field}.`),
            ),
    )?.[1];

// El teclado numérico de algunos móviles no tiene signo menos.
export const toggleScoreSign = (text: string): string => {
    const value = tidy(text);

    return value.startsWith('-') ? value.slice(1) : `-${value}`;
};

const formatter = new Intl.NumberFormat('es-ES', { maximumFractionDigits: 2 });

export const formatScore = (value: number): string => formatter.format(value);

// Valor guardado (número) a texto del campo, con coma decimal.
export const scoreInput = (value: number | null | undefined): string =>
    value === null || value === undefined
        ? ''
        : String(value).replace('.', ',');

export const scoreInputs = (
    scores: Record<number, number> | null | undefined,
): ScoreInputs =>
    Object.fromEntries(
        Object.entries(scores ?? {}).map(([id, value]) => [
            Number(id),
            scoreInput(value),
        ]),
    );

// Puntuaciones que se envían: solo las de participantes con valor.
export const scoresPayload = (
    scores: ScoreInputs,
    participantIds: number[],
): Record<number, string> =>
    Object.fromEntries(
        participantIds.flatMap((id) => {
            const value = parseScore(scores[id]);

            return typeof value === 'string' ? [[id, value]] : [];
        }),
    );

export const hasInvalidScores = (
    scores: ScoreInputs,
    participantIds: number[],
    teamScore?: string,
): boolean =>
    participantIds.some((id) => !isValidScore(scores[id])) ||
    !isValidScore(teamScore);

// Quita del formulario las puntuaciones de quien ya no participa.
export const keepParticipantScores = (
    scores: ScoreInputs,
    participantIds: number[],
): ScoreInputs =>
    Object.fromEntries(
        Object.entries(scores).filter(([id]) =>
            participantIds.includes(Number(id)),
        ),
    );

export const hasAnyScore = (scores: ScoreInputs, teamScore?: string): boolean =>
    Object.values(scores).some((value) => tidy(value) !== '') ||
    tidy(teamScore ?? '') !== '';
