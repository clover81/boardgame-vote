<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Services\GroupStatisticsService;
use App\Services\MeetupResponseService;
use App\Support\MeetupCalendar;
use App\Support\MeetupPersonalLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PublicMeetupController extends Controller
{
    private function findMeetup(string $token): Meetup
    {
        return Meetup::query()->where('public_token', $token)
            ->where('status', '!=', 'draft')->firstOrFail();
    }

    // The old common link never discloses a guest list or accepts answers.
    public function show(string $token): Response
    {
        $this->findMeetup($token);

        return Inertia::render('meetups/access', [
            'recoverUrl' => route('meetups.public.recover', $token),
        ]);
    }

    public function respond(): never
    {
        abort(403, 'Utiliza tu enlace personal.');
    }

    public function redirectGuest(int $invitation, string $code): RedirectResponse
    {
        [$meetup, $guest] = MeetupPersonalLink::findByShortCode($invitation, $code);

        return redirect()->to(MeetupPersonalLink::url($meetup, $guest));
    }

    public function showForGuest(Request $request, string $token, int $invitation, string $credential): Response
    {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        $params = ['token' => $token, 'invitation' => $invitation, 'credential' => $credential];
        $user = $request->user();
        $player = $user ? app(GroupStatisticsService::class)->authorizedPlayer($user) : null;
        $canReturnToGroup = $player !== null
            && $player->id === $guest->player_id
            && $player->created_by === $meetup->created_by;

        return Inertia::render('meetups/public', [
            'meetup' => [
                'name' => $meetup->name,
                'starts_on' => $meetup->starts_on->toDateString(),
                'first_game_time' => $meetup->first_game_time,
                'has_second_game' => $meetup->has_second_game,
                'second_game_time' => $meetup->second_game_time,
                'has_dinner' => $meetup->has_dinner,
                'dinner_time' => $meetup->dinner_time,
                'description' => $meetup->description,
                'status' => $meetup->status,
                'accepting_responses' => $meetup->acceptsResponses(),
                'response_deadline' => $meetup->response_deadline_at
                    ?->setTimezone($meetup->timezone)->format('d/m/Y H:i'),
            ],
            'ownResponse' => $guest->only([
                'id', 'display_name', 'color', 'first_game', 'second_game', 'dinner', 'comment',
            ]),
            'hasResponded' => $guest->hasResponded(),
            'responseUrl' => route('meetups.public.guest.respond', $params),
            'calendarUrl' => $meetup->status !== 'cancelled'
                ? route('meetups.public.guest.calendar', $params) : null,
            'googleCalendarUrl' => $meetup->status !== 'cancelled'
                ? MeetupCalendar::googleUrl($meetup) : null,
            'personalLink' => MeetupPersonalLink::url($meetup, $guest),
            'groupReturnUrl' => $canReturnToGroup ? route('group.activity', [], false) : null,
        ]);
    }

    public function respondForGuest(Request $request, string $token, int $invitation, string $credential, MeetupResponseService $service): RedirectResponse
    {
        [$meetup, $guest] = MeetupPersonalLink::find($token, $invitation, $credential);
        // The form cannot select or override a participant.
        $request->validate(['invitation_id' => ['prohibited']]);
        $url = MeetupPersonalLink::url($meetup, $guest);

        try {
            $service->respond($meetup, $guest->id, $credential, $request->only([
                'first_game', 'second_game', 'dinner', 'comment',
            ]));
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() === 409) {
                return redirect()->to($url)->with('error', 'La partida ya no admite respuestas.');
            }
            throw $exception;
        }

        return redirect()->to($url)->with('success', 'Tu respuesta está guardada.');
    }

    // Compatibility for personal links issued before this change (#respuesta=...).
    // The shared URL itself is not a credential.
    public function recover(Request $request, string $token): RedirectResponse
    {
        $meetup = $this->findMeetup($token);
        $validated = $request->validate([
            'credential' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        $guest = $meetup->invitations()
            ->where('response_token_hash', hash('sha256', $validated['credential']))->first();

        if (!$guest) {
            throw ValidationException::withMessages(['credential' => 'El enlace personal no es válido.']);
        }

        return redirect()->to(MeetupPersonalLink::url($meetup, $guest));
    }
}
