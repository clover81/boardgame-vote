<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\Poll;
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

        DB::transaction(function () use ($meetup, $userId) {
            $locked = Meetup::query()->whereKey($meetup->id)
                ->lockForUpdate()->firstOrFail();
            abort_unless($locked->created_by === $userId, 403);

            // Una nueva votación de esta sesión también bloquea primero la partida.
            // No borrar votos, candidatos, participantes ni partidas jugadas.
            $polls = Poll::query()->where('meetup_id', $locked->id);

            abort_if((clone $polls)->where(function ($query) use ($userId) {
                $query->where('created_by', '<>', $userId)->orWhereNull('created_by');
            })->exists(), 403);

            $polls->where('created_by', $userId)->update([
                'meetup_id' => null,
                'meetup_slot' => null,
            ]);

            // Las invitaciones y respuestas se borran por su FK en cascada.
            $locked->delete();
        }, 3);

        return redirect()->route('meetups.index')
            ->with('success', 'Partida organizada eliminada definitivamente.');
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

            $locked->update(['status' => 'open']);
        });

        return redirect()->route('meetups.show', $meetup)
            ->with('success', 'Partida abierta para recibir respuestas.');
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
                $locked->update(['status' => 'cancelled']);
            }
        });

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('success', 'Partida cancelada.');
    }
}
