import { computed, ref, watch } from 'vue';
import {
    carriedPlayResult,
    emptyPlayResult,
    hasPlayResult,
    type PlayResult,
} from '../lib/play-results';

/**
 * Al cambiar de juego, el resultado (ganadores o resultado del equipo) no
 * pasa al nuevo sin querer: se vacía y se ofrece conservarlo, por si solo
 * se estaba corrigiendo el juego. Al editar, volver al juego original
 * recupera el resultado guardado.
 */
export function usePlayResultCarry(options: {
    gameId: () => number | null;
    gameName: (id: number) => string | null;
    usesTeamResult: () => boolean;
    participantIds: () => number[];
    read: () => PlayResult;
    write: (result: PlayResult) => void;
    original?: { gameId: number; result: PlayResult };
}) {
    const previous = ref<{
        gameName: string | null;
        result: PlayResult;
    } | null>(null);

    watch(options.gameId, (next, before) => {
        if (next === before) return;

        // El resultado del juego que se deja se guarda para ofrecerlo,
        // también al quitar la selección (sin juego no se puede conservar).
        const current = options.read();
        if (before !== null && hasPlayResult(current)) {
            previous.value = {
                gameName: options.gameName(before),
                result: current,
            };
        }

        if (
            next !== null &&
            options.original &&
            next === options.original.gameId
        ) {
            options.write({
                winners: options.original.result.winners.filter((id) =>
                    options.participantIds().includes(id),
                ),
                teamResult: options.original.result.teamResult,
            });
            previous.value = null;

            return;
        }

        // Un resultado puesto antes de elegir el primer juego no es de
        // otro juego: se mantiene. Al dejar un juego, se vacía.
        if (before !== null) options.write(emptyPlayResult());
    });

    // Con un resultado nuevo en el juego actual, la oferta anterior caduca
    // y no vuelve a aparecer si luego se borra.
    watch(
        () => hasPlayResult(options.read()),
        (has) => {
            if (has) previous.value = null;
        },
    );

    /** Resultado anterior que se puede conservar en el juego elegido. */
    const offer = computed(() => {
        if (
            !previous.value ||
            options.gameId() === null ||
            hasPlayResult(options.read())
        )
            return null;

        const result = carriedPlayResult(
            previous.value.result,
            options.usesTeamResult(),
            options.participantIds(),
        );

        return result ? { gameName: previous.value.gameName, result } : null;
    });

    const keep = () => {
        if (!offer.value || options.gameId() === null) return;

        options.write(offer.value.result);
        previous.value = null;
    };

    return { offer, keep };
}
