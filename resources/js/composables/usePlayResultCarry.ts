import { computed, ref, watch } from 'vue';
import {
    carriedPlayResult,
    emptyPlayResult,
    hasPlayResult,
    type PlayResult,
} from '@/lib/play-results';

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
        if (before === null || next === before) return;

        const current = options.read();
        if (hasPlayResult(current)) {
            previous.value = {
                gameName: options.gameName(before),
                result: current,
            };
        }

        if (options.original && next === options.original.gameId) {
            options.write({
                winners: options.original.result.winners.filter((id) =>
                    options.participantIds().includes(id),
                ),
                teamResult: options.original.result.teamResult,
            });
            previous.value = null;

            return;
        }

        options.write(emptyPlayResult());
    });

    /** Resultado anterior que se puede conservar en el juego elegido. */
    const offer = computed(() => {
        if (!previous.value || hasPlayResult(options.read())) return null;

        const result = carriedPlayResult(
            previous.value.result,
            options.usesTeamResult(),
            options.participantIds(),
        );

        return result ? { gameName: previous.value.gameName, result } : null;
    });

    const keep = () => {
        if (!offer.value) return;

        options.write(offer.value.result);
        previous.value = null;
    };

    return { offer, keep };
}
