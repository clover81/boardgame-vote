<?php

namespace App\Http\Controllers;

use App\Models\Poll;
use App\Support\PollReturn;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de una votación antes de cerrarse: sistema de puntuación y plazo
 * para votar.
 */
final class PollSettingsController extends Controller
{
    private const DEADLINE_TIMEZONE = 'Europe/Madrid';

    public function updateVotingMode(Request $request, Poll $poll): RedirectResponse
    {
        abort_unless((int) $poll->created_by === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'ranking_slots' => [
                'sometimes', 'required', 'integer', 'between:1,3',
                'prohibits:single_choice',
            ],
            'single_choice' => [
                'sometimes', 'required', 'boolean',
                'prohibits:ranking_slots',
            ],
        ]);

        if (
            ! array_key_exists('ranking_slots', $validated)
            && ! array_key_exists('single_choice', $validated)
        ) {
            return back()->withErrors([
                'poll' => 'Selecciona el sistema de puntuación.',
            ]);
        }

        return DB::transaction(function () use ($poll, $request, $validated): RedirectResponse {
            $current = Poll::query()->lockForUpdate()->findOrFail($poll->id);

            abort_unless(
                (int) $current->created_by === (int) $request->user()->id,
                403
            );

            // El voto público también bloquea la fila de la votación.
            // Así no cambiamos las reglas mientras alguien está votando.
            if (
                ! in_array($current->status, ['draft', 'open'], true)
                || $current->tie_break_for_poll_id !== null
                || $current->votes()->exists()
            ) {
                return back()->withErrors([
                    'poll' => 'Solo puedes cambiar la puntuación antes de recibir el primer voto.',
                ]);
            }

            if (array_key_exists('ranking_slots', $validated)) {
                $requested = (int) $validated['ranking_slots'];
                $candidateCount = $current->candidates()->count();
                $maximum = max(1, min(3, $candidateCount - 1));

                if ($candidateCount === 0 || $requested > $maximum) {
                    return back()->withErrors([
                        'poll' => 'El número de preferencias supera el permitido para los juegos candidatos.',
                    ]);
                }

                $current->update([
                    'ranking_slots' => $requested,
                    'single_choice' => $requested === 1,
                ]);
            } else {
                // Mantener la compatibilidad con peticiones antiguas.
                if ($current->ranking_slots !== null) {
                    return back()->withErrors([
                        'poll' => 'Esta votación utiliza el selector de preferencias.',
                    ]);
                }

                $current->update([
                    'single_choice' => (bool) $validated['single_choice'],
                ]);
            }

            return redirect()
                ->route('polls.show', PollReturn::show($current))
                ->with('success', 'Sistema de puntuación actualizado.');
        });
    }

    /**
     * Pone, cambia o quita el plazo para votar. Al vencer, la votación se
     * cierra sola si hay algún voto completo.
     */
    public function updateDeadline(Request $request, Poll $poll): RedirectResponse
    {
        abort_unless((int) $poll->created_by === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'voting_deadline_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ], [
            'voting_deadline_at.date_format' => 'Indica el día y la hora del plazo.',
        ]);

        $deadline = null;
        if (! empty($validated['voting_deadline_at'])) {
            $deadline = CarbonImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $validated['voting_deadline_at'],
                self::DEADLINE_TIMEZONE
            );

            if ($deadline === null || $deadline->lessThanOrEqualTo(now()->addMinutes(5))) {
                throw ValidationException::withMessages([
                    'voting_deadline_at' => 'El plazo tiene que ser dentro de al menos 5 minutos.',
                ]);
            }

            $deadline = $deadline->utc();
        }

        DB::transaction(function () use ($poll, $deadline): void {
            $current = Poll::query()->whereKey($poll->id)->lockForUpdate()->firstOrFail();

            if (! in_array($current->status, ['draft', 'open'], true)) {
                throw ValidationException::withMessages([
                    'voting_deadline_at' => 'La votación ya está cerrada.',
                ]);
            }

            $current->update(['voting_deadline_at' => $deadline]);
        });

        return back()->with('success', $deadline === null
            ? 'Plazo para votar quitado.'
            : 'Plazo para votar guardado.');
    }
}
