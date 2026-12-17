<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Play;
use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeetupStatusController extends Controller
{
    public function destroy(Request $request, Meetup $meetup): RedirectResponse
    {
        $userId = (int) $request->user()->id;
        abort_unless($meetup->created_by === $userId, 403);

        $request->validate([
            'confirmation' => ['required', 'string', 'in:ELIMINAR'],
        ], [
            'confirmation.required' => 'Escribe ELIMINAR para confirmar.',
            'confirmation.in' => 'Escribe ELIMINAR para confirmar.',
        ]);

        $keptPolls = DB::transaction(function () use ($meetup, $userId): bool {
            $locked = Meetup::query()->whereKey($meetup->id)
                ->lockForUpdate()->firstOrFail();
            abort_unless($locked->created_by === $userId, 403);

            // Esperamos al registro de partidas antes de decidir qué se conserva.
            // Una lectura sin bloqueo anterior podría fijar una vista antigua en MySQL.
            $polls = Poll::query()->where('meetup_id', $locked->id)
                ->orderBy('id')->lockForUpdate()->get(['id', 'created_by', 'meetup_slot']);
            $pollIds = $polls->modelKeys();
            $rounds = Poll::query()->whereIn('tie_break_for_poll_id', $pollIds)
                ->orderBy('id')->lockForUpdate()->get(['id', 'created_by']);

            // Al borrar una original también se borran sus desempates en cascada.
            abort_if($polls->contains(fn (Poll $poll) => $poll->created_by !== $userId)
                || $rounds->contains(fn (Poll $round) => $round->created_by !== $userId), 403);

            $hasPlays = $pollIds !== [] && DB::table('plays')
                ->whereIn('poll_id', [...$pollIds, ...$rounds->modelKeys()])
                ->lockForUpdate()->first(['id']) !== null;

            if ($hasPlays) {
                // Fuera de la quedada, el juego 2 sigue unido al juego 1 para
                // que la sesión se vea junta en la lista de votaciones.
                $slots = $polls->pluck('id', 'meetup_slot');
                $first = $slots->get(1);
                $second = $slots->get(2);

                // MySQL no admite un UPDATE con subconsulta a la misma tabla:
                // se comprueba antes que el juego 1 no tenga ya un juego 2.
                if (
                    $first !== null && $second !== null
                    && Poll::query()->where('parent_poll_id', $first)->lockForUpdate()->first(['id']) === null
                ) {
                    Poll::query()->whereKey($second)
                        ->whereNull('parent_poll_id')
                        ->update(['parent_poll_id' => $first]);
                }

                Poll::query()->whereIn('id', $pollIds)->update([
                    'meetup_id' => null,
                    'meetup_slot' => null,
                ]);
            } elseif ($pollIds !== []) {
                // Participantes, candidatos, votos, colecciones y rondas de
                // desempate se eliminan mediante sus FK en cascada.
                Poll::query()->whereIn('id', $pollIds)->delete();
            }

            // Las invitaciones y respuestas se borran por su FK en cascada.
            $locked->delete();

            return $hasPlays;
        }, 3);

        return redirect()->route('meetups.index')
            ->with('success', $keptPolls
                ? 'Quedada eliminada. Sus votaciones se conservan porque tienen partidas registradas.'
                : 'Quedada eliminada definitivamente, junto con sus votaciones.');
    }

    public function open(Request $request, Meetup $meetup): RedirectResponse
    {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        DB::transaction(function () use ($meetup) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'open') {
                return;
            }

            abort_unless(
                in_array($locked->status, ['draft', 'closed'], true),
                403
            );

            if ($locked->openingIssue($locked->invitations()->exists()) !== null) {
                throw ValidationException::withMessages([
                    'status' => 'Revisa la fecha, el plazo y los invitados.',
                ])->redirectTo(route('meetups.show', $meetup));
            }

            $wasDraft = $locked->status === 'draft';
            $locked->update(['status' => 'open']);

            // Reabrir las confirmaciones no vuelve a invitar a nadie.
            if ($wasDraft) {
                rescue(fn () => app(MeetupGuestNotifier::class)->meetupOpened($locked));
            }
        });

        return redirect()->route('meetups.show', $meetup)
            ->with('success', 'Quedada abierta para recibir respuestas.');
    }

    public function close(Request $request, Meetup $meetup): RedirectResponse
    {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        DB::transaction(function () use ($meetup) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === 'closed') {
                return;
            }

            abort_unless($locked->status === 'open', 403);

            $locked->update(['status' => 'closed']);
        });

        return redirect()->route('meetups.show', $meetup)
            ->with('success', 'Confirmaciones cerradas.');
    }

    public function cancel(
        Request $request,
        Meetup $meetup
    ): RedirectResponse {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        DB::transaction(function () use ($meetup) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'cancelled') {
                $wasPublished = $locked->status !== 'draft';
                $locked->update(['status' => 'cancelled']);

                if ($wasPublished) {
                    rescue(fn () => app(MeetupGuestNotifier::class)->meetupCancelled($locked));
                }
            }
        });

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('success', 'Quedada cancelada.');
    }

    /**
     * Activa o desactiva el modo "sin votación": el organizador elige los
     * juegos y el enlace personal pasa de la asistencia a la partida.
     */
    public function voting(Request $request, Meetup $meetup): RedirectResponse
    {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        $validated = $request->validate([
            'skip_voting' => ['required', 'boolean'],
        ]);
        $skip = (bool) $validated['skip_voting'];

        DB::transaction(function () use ($meetup, $skip) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($locked->status === 'cancelled', 403);

            // Una votación ya abierta o cerrada no puede desaparecer del
            // recorrido de los invitados.
            if ($skip && $locked->polls()
                ->where('created_by', $locked->created_by)
                ->whereIn('status', ['open', 'closed'])
                ->exists()) {
                throw ValidationException::withMessages([
                    'skip_voting' => 'Esta quedada ya tiene una votación en marcha o cerrada.',
                ])->redirectTo(route('meetups.show', $meetup));
            }

            // Las partidas registradas sin votación cuelgan de la quedada: con
            // votación el recorrido las buscaría por votación y desaparecerían.
            if (! $skip && $locked->skip_voting
                && Play::query()->where('meetup_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'skip_voting' => 'Esta quedada tiene partidas registradas. Para volver a activar la votación, edítalas y desvincúlalas de la quedada. Se conservarán en tu historial.',
                ])->redirectTo(route('meetups.show', $meetup));
            }

            $locked->update(['skip_voting' => $skip]);
        });

        return redirect()->route('meetups.show', $meetup)
            ->with('success', $skip
                ? 'Esta quedada no tendrá votación: tú eliges los juegos.'
                : 'La votación vuelve a formar parte de la quedada.');
    }
}
