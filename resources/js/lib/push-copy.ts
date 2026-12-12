import type { JourneyPhase } from '@/types/meetup-journey';

/**
 * Qué avisos le llegarán al invitado si activa las notificaciones, según la
 * fase en la que se le ofrece: no se promete lo que ya ha pasado.
 */
export function pushDescription(phase: JourneyPhase): string {
    return {
        attendance:
            'Una notificación cuando se abra la votación, haya resultado o se registre la partida.',
        voting: 'Una notificación cuando haya resultado o se registre la partida.',
        result: 'Una notificación cuando se registre la partida y cuando te inviten a otra quedada.',
        play: 'Una notificación cuando te inviten a la próxima quedada.',
    }[phase];
}
