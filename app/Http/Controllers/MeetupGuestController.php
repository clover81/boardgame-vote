<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use App\Services\MeetupResponseService;
use App\Support\MeetupPersonalLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeetupGuestController extends Controller
{
    public function update(
        Request $request,
        Meetup $meetup,
        int $invitation
    ): RedirectResponse {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        DB::transaction(function () use (
            $request,
            $meetup,
            $invitation
        ) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($locked->status === 'cancelled', 403);

            $guest = $locked->invitations()
                ->whereKey($invitation)
                ->lockForUpdate()
                ->firstOrFail();

            $version = $request->validate([
                'response_version' => [
                    $request->headers->has('X-Inertia') ? 'required' : 'sometimes',
                    'string',
                    'size:64',
                ],
            ], [
                'response_version.required' => 'Actualiza la quedada antes de editar la asistencia.',
            ])['response_version'] ?? null;

            if ($version !== null && ! hash_equals(MeetupResponseService::responseVersion($locked, $guest), $version)) {
                throw ValidationException::withMessages([
                    'response_version' => 'La asistencia o los horarios han cambiado. No se ha guardado tu edición.',
                ]);
            }

            $validated = $request->validate([
                'first_game' => [
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'second_game' => [
                    Rule::excludeIf(! $locked->has_second_game),
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'dinner' => [
                    Rule::excludeIf(! $locked->has_dinner),
                    'required',
                    Rule::in(MeetupInvitation::ANSWERS),
                ],
                'comment' => [
                    'nullable',
                    'string',
                    'max:1000',
                ],
            ]);

            $comment = trim($validated['comment'] ?? '');

            $guest->fill([
                'first_game' => $validated['first_game'],
                'second_game' => $validated['second_game'] ?? null,
                'dinner' => $validated['dinner'] ?? null,
                'comment' => $comment === '' ? null : $comment,
            ]);

            if (
                ! $guest->hasResponded()
                || $guest->isDirty()
            ) {
                $guest->responded_at = now();
                $guest->save();
            }

            // Conservamos el acceso personal existente.
            // Las correcciones del organizador no envían correo.
        }, 3);

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('success', 'Asistencia actualizada.');
    }

    public function regenerateLink(
        Request $request,
        Meetup $meetup,
        int $invitation
    ): RedirectResponse {
        abort_unless(
            $meetup->created_by === $request->user()->id,
            403
        );

        $personalLink = DB::transaction(function () use (
            $meetup,
            $invitation
        ) {
            $locked = Meetup::query()
                ->whereKey($meetup->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                in_array($locked->status, ['draft', 'cancelled'], true),
                403
            );

            $guest = $locked->invitations()
                ->whereKey($invitation)
                ->lockForUpdate()
                ->firstOrFail();

            $credential = bin2hex(random_bytes(32));

            $guest->forceFill([
                'response_token_hash' => hash('sha256', $credential),
            ])->save();

            return MeetupPersonalLink::url($locked, $guest);
        }, 3);

        return redirect()
            ->route('meetups.show', $meetup)
            ->with('meetup_recovery', [
                'meetup_id' => $meetup->id,
                'invitation_id' => $invitation,
                'url' => $personalLink,
            ])
            ->with('success', 'Nuevo enlace personal generado.');
    }
}
