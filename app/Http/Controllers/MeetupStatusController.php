<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeetupStatusController extends Controller
{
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

            $locked->status = 'open';

            if (
                !$locked->acceptsResponses()
                || !$locked->invitations()->exists()
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Revisa la fecha, el plazo y los invitados.',
                ]);
            }

            $locked->save();
        });

        return back()->with('success', 'Partida abierta para recibir respuestas.');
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

        return back()->with('success', 'Confirmaciones cerradas.');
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
