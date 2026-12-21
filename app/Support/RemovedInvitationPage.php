<?php

namespace App\Support;

use App\Models\Meetup;
use App\Models\MeetupInvitation;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lo que ve un invitado al abrir un enlace personal cuya invitación ya no
 * existe: el organizador le quitó de la sesión (antes de que respondiera) o
 * borró la sesión. En lugar de un «no encontrado» o de pedirle un enlace
 * nuevo que no va a llegar, se le explica con calma.
 */
class RemovedInvitationPage
{
    /** La invitación se borró (si existe con otro código, el enlace cambió). */
    public static function applies(int $invitation): bool
    {
        return ! MeetupInvitation::query()->whereKey($invitation)->exists();
    }

    /** Sigue siendo un 404 (el enlace ya no da acceso), pero con explicación. */
    public static function render(?Meetup $meetup = null): Response
    {
        if ($meetup !== null) {
            UiPalette::useOwnerPalette($meetup->created_by);
        }

        return Inertia::render('app/start', [
            'removed' => [
                'organizer' => $meetup?->creator?->name,
                'meetup' => $meetup?->name,
            ],
        ])->toResponse(request())->setStatusCode(Response::HTTP_NOT_FOUND);
    }
}
