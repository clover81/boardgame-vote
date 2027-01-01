<?php

namespace App\Http\Controllers;

use App\Actions\Availability\SaveAvailability;
use App\Models\AvailabilityParticipant;
use App\Models\User;
use App\Services\GroupStatisticsService;
use App\Support\Availability\AvailabilityPersonalLink;
use App\Support\Availability\AvailabilityPollPresenter;
use App\Support\UiPalette;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página del invitado con su enlace personal. Ve y cambia lo suyo; del
 * resto, solo números: cuántos pueden cada día y las mejores opciones.
 */
class PublicAvailabilityController extends Controller
{
    public function show(int $participant, string $code): Response
    {
        [$poll, $guest] = AvailabilityPersonalLink::find($participant, $code);
        abort_if($poll->status === 'cancelled', 404);
        UiPalette::useOwnerPalette($poll->created_by);

        $presenter = new AvailabilityPollPresenter($poll);
        $me = collect($presenter->participants())->firstWhere('id', $guest->id);

        return Inertia::render('availability/guest', [
            'poll' => $presenter->summary(),
            'organizer' => User::query()->whereKey($poll->created_by)->value('name'),
            'windows' => $presenter->windows(),
            'me' => $me,
            'heat' => $presenter->heat(),
            'options' => $presenter->options(3, withPeople: false),
            'meetupScheduled' => $poll->meetup_id !== null,
            'saveUrl' => route('availability.guest.save', ['participant' => $guest->id, 'code' => $code], false),
        ]);
    }

    public function save(Request $request, int $participant, string $code, SaveAvailability $save): RedirectResponse
    {
        $save->handle(
            fn () => AvailabilityPersonalLink::find($participant, $code, lock: true),
            $request->only(['ranges', 'unavailable', 'version', 'revision']),
            byOrganizer: false,
        );

        return back()->with('success', 'Disponibilidad guardada. Puedes cambiarla hasta que se cierre.');
    }

    /**
     * Un amigo con cuenta abre su consulta desde Inicio o desde el historial:
     * a su enlace personal. Solo consultas de la cuenta que le creó como
     * jugador y en las que participa; las convertidas se abren en modo
     * lectura (ya no aceptan respuestas) y las canceladas, nunca.
     */
    public function fromAccount(Request $request, int $poll, GroupStatisticsService $access): RedirectResponse
    {
        $player = $access->linkedPlayer($request->user());
        abort_unless($player !== null, 403);

        $guest = AvailabilityParticipant::query()
            ->where('availability_poll_id', $poll)
            ->where('player_id', $player->id)
            ->whereHas('poll', fn ($query) => $query->where('created_by', $player->created_by)->whereIn('status', ['open', 'closed', 'converted']))
            ->with('poll')
            ->firstOrFail();

        return redirect()->to(AvailabilityPersonalLink::url($guest->poll, $guest));
    }
}
