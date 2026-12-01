<?php

namespace App\Http\Controllers;

use App\Models\Meetup;
use App\Services\MeetupResponseService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
        return Meetup::query()
            ->where('public_token', $token)
            ->where('status', '!=', 'draft')
            ->firstOrFail();
    }

    private function sessionKey(Meetup $meetup): string
    {
        return 'meetup_response_tokens.'.$meetup->id;
    }

    private function claimedInvitationKey(Meetup $meetup): string
    {
        return 'meetup_claimed_invitations.'.$meetup->id;
    }

    private function credential(Request $request, Meetup $meetup): ?string
    {
        $token = $request->session()->get($this->sessionKey($meetup));

        return is_string($token)
            && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1
                ? $token
                : null;
    }

    public function show(Request $request, string $token): Response
    {
        $meetup = $this->findMeetup($token);

        $accepting = $meetup->acceptsResponses();
        $credential = $this->credential($request, $meetup);

        $claimedId = $request->session()->get($this->claimedInvitationKey($meetup));

        if ($accepting && !$credential && $claimedId === null) {
            $credential = bin2hex(random_bytes(32));

            $request->session()->put(
                $this->sessionKey($meetup),
                $credential
            );
        }

        $ownResponse = $credential
            ? $meetup->invitations()
                ->where('response_token_hash', hash('sha256', $credential))
                ->first()
            : null;

        // Una credencial revocada no vuelve a ser una invitación sin reclamar.
        if ($ownResponse) {
            $request->session()->put(
                $this->claimedInvitationKey($meetup),
                $ownResponse->id
            );
        }

        $accessRevoked = $claimedId !== null && $ownResponse === null;

        $publicUrl = route('meetups.public.show', $token);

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
                'accepting_responses' => $accepting,
                'response_deadline' => $meetup->response_deadline_at
                    ?->setTimezone($meetup->timezone)
                    ->format('d/m/Y H:i'),
            ],

            // Nombres y colores, nunca respuestas de terceros.
            'accessRevoked' => $accessRevoked,
            'guests' => $accepting && !$ownResponse && !$accessRevoked
                ? $meetup->invitations()
                    ->orderBy('display_name')
                    ->get(['id', 'display_name', 'color'])
                : [],

            'ownResponse' => $ownResponse?->only([
                'id',
                'display_name',
                'color',
                'first_game',
                'second_game',
                'dinner',
                'comment',
            ]),

            'responseUrl' => route('meetups.public.respond', $token),
            'calendarUrl' => $meetup->status !== 'cancelled'
                ? route('meetups.public.calendar', $token)
                : null,
            'recoverUrl' => route('meetups.public.recover', $token),

            // El fragmento no se envía en las peticiones HTTP.
            'personalLink' => $ownResponse
                ? $publicUrl.'#respuesta='.$credential
                : null,
        ]);
    }

    public function respond(
        Request $request,
        string $token,
        MeetupResponseService $service
    ): RedirectResponse {
        $meetup = $this->findMeetup($token);

        $validated = $request->validate([
            'invitation_id' => ['required', 'integer', 'min:1'],
        ]);

        $credential = $this->credential($request, $meetup);

        if (!$credential) {
            throw ValidationException::withMessages([
                'invitation_id' =>
                    'Tu sesión ha caducado. Vuelve a abrir la invitación.',
            ]);
        }

        $claimedId = $request->session()->get($this->claimedInvitationKey($meetup));

        if ($claimedId !== null && (int) $claimedId !== (int) $validated['invitation_id']) {
            throw ValidationException::withMessages([
                'invitation_id' => 'Esta sesión ya pertenece a otro invitado. Utiliza tu enlace personal.',
            ]);
        }

        try {
            $result = $service->respond(
                $meetup,
                (int) $validated['invitation_id'],
                $credential,
                $request->only([
                    'first_game',
                    'second_game',
                    'dinner',
                    'comment',
                ])
            );
        } catch (ModelNotFoundException $exception) {
            throw ValidationException::withMessages([
                'invitation_id' => 'La invitación ya no está disponible. Revisa los invitados o contacta con el organizador.',
            ]);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() === 403) {
                throw ValidationException::withMessages([
                    'invitation_id' =>
                        'No puedes modificar esta respuesta desde aquí. '
                        .'Utiliza tu enlace personal o contacta con el organizador.',
                ]);
            }

            if ($exception->getStatusCode() === 409) {
                return redirect()
                    ->route('meetups.public.show', $token)
                    ->with('error', 'La partida ya no admite respuestas.');
            }

            throw $exception;
        }

        $request->session()->put(
            $this->claimedInvitationKey($meetup),
            $result['invitation']->id
        );

        return redirect()
            ->route('meetups.public.show', $token)
            ->with('success', 'Tu respuesta está guardada.');
    }

    public function recover(
        Request $request,
        string $token
    ): RedirectResponse {
        $meetup = $this->findMeetup($token);

        $validated = $request->validate([
            'credential' => [
                'required',
                'string',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
        ]);

        $credential = $validated['credential'];

        $invitation = $meetup->invitations()
            ->where('response_token_hash', hash('sha256', $credential))
            ->first(['id']);

        if (!$invitation) {
            throw ValidationException::withMessages([
                'credential' => 'El enlace personal no es válido.',
            ]);
        }

        $request->session()->put([
            $this->sessionKey($meetup) => $credential,
            $this->claimedInvitationKey($meetup) => $invitation->id,
        ]);

        return redirect()
            ->route('meetups.public.show', $token);
    }
}
