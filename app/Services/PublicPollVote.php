<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\PollParticipant;
use App\Notifications\PollVoteReceived;
use App\Support\PushIcon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Guarda el voto de un participante en una votación pública.
 *
 * Se usa tanto desde el enlace de voto clásico como desde el enlace personal
 * de una sesión. Debe llamarse dentro de una transacción con la votación
 * bloqueada (lockForUpdate) para sustituir el voto de forma atómica.
 */
class PublicPollVote
{
    public function __construct(private PollDeadlineSettler $deadline) {}

    public function record(
        Request $request,
        Poll $poll,
        PollParticipant $participant,
        string $participantUrl
    ): RedirectResponse {
        if ($poll->status !== 'open') {
            return redirect($participantUrl)->withErrors([
                'vote' => 'La votación ya no está abierta.',
            ]);
        }

        // El plazo vale al minuto, sin esperar al proceso programado: si ya
        // había votos se cierra; si no, sigue abierta y este voto cuenta.
        if ($this->deadline->settle($poll) === 'closed') {
            return redirect($participantUrl)->withErrors([
                'vote' => 'El plazo para votar ya ha terminado.',
            ]);
        }

        $candidateIds = $poll->candidates()->pluck('id');

        if ($candidateIds->isEmpty()) {
            return redirect($participantUrl)->withErrors([
                'vote' => 'La votación no tiene juegos candidatos.',
            ]);
        }

        $validated = $request->validate([
            'original_vote' => [$request->headers->has('X-Inertia') ? 'present' : 'sometimes', 'array:1,2,3'],
            'original_vote.*' => ['integer', 'min:1'],
            'first_candidate_id' => ['required', 'integer'],
            'second_candidate_id' => ['nullable', 'integer'],
            'third_candidate_id' => ['nullable', 'integer'],
            'single_choice' => ['sometimes', 'boolean'],
            'ranking_slots' => ['sometimes', 'integer', 'between:1,3'],
        ]);

        if (
            isset($validated['single_choice']) &&
            (bool) $validated['single_choice'] !== $poll->single_choice
        ) {
            return redirect($participantUrl)->withErrors([
                'vote' => 'Ha cambiado el modo de votación. Revisa y confirma de nuevo.',
            ]);
        }

        $requiredCount = $poll->requiredVoteCount($candidateIds->count());

        if (
            isset($validated['ranking_slots']) &&
            (int) $validated['ranking_slots'] !== $requiredCount
        ) {
            return redirect($participantUrl)->withErrors([
                'vote' => 'Ha cambiado el número de preferencias. Revisa tu voto.',
            ]);
        }

        $fields = [
            1 => 'first_candidate_id',
            2 => 'second_candidate_id',
            3 => 'third_candidate_id',
        ];

        $selected = [];

        for ($position = 1; $position <= $requiredCount; $position++) {
            $field = $fields[$position];

            if (empty($validated[$field])) {
                return redirect($participantUrl)->withErrors([
                    $field => 'Debes seleccionar esta preferencia.',
                ]);
            }

            $candidateId = (int) $validated[$field];

            abort_unless($candidateIds->contains($candidateId), 422);

            if (in_array($candidateId, $selected, true)) {
                return redirect($participantUrl)->withErrors([
                    $field => $position === 2
                        ? 'La primera y segunda opción deben ser distintas.'
                        : 'No puedes elegir dos veces el mismo juego.',
                ]);
            }

            $selected[] = $candidateId;
        }

        if (isset($validated['original_vote'])) {
            $saved = $participant->votes()->orderBy('position')
                ->pluck('poll_candidate_id', 'position')->map(fn ($id) => (int) $id)->all();
            $original = array_map('intval', $validated['original_vote']);
            ksort($original);

            if ($saved === array_combine(range(1, count($selected)), $selected)) {
                return redirect($participantUrl)->with('success', 'Voto guardado correctamente.');
            }

            if ($saved !== $original) {
                return redirect($participantUrl)->withErrors([
                    'original_vote' => 'El voto ha cambiado desde que abriste la página. Tu edición no se ha guardado.',
                ]);
            }
        }

        $mailOrganizer = (bool) config('mail.poll_vote_notifications');
        $notifyOrganizer = ($mailOrganizer || GuestPushSender::userHasDevices((int) $poll->created_by))
            && $participant->votes()->whereBetween('position', [1, $requiredCount])->count() < $requiredCount;

        // Sustituye el voto anterior de forma atómica.
        $participant->votes()->delete();

        foreach ($selected as $index => $candidateId) {
            $participant->votes()->create([
                'poll_id' => $poll->id,
                'poll_candidate_id' => $candidateId,
                'position' => $index + 1,
            ]);
        }

        $completed = $notifyOrganizer ? $poll->participants()->withCompletedVote($requiredCount)->count() : 0;
        $total = $notifyOrganizer ? $poll->participants()->count() : 0;

        // El voto del propio organizador solo avisa si completa la votación.
        if ($notifyOrganizer && (! MeetupResponseService::isOrganizerSelf($poll->created_by, $participant->player_id) || $completed === $total)) {
            $notification = new PollVoteReceived(
                $poll->id,
                $poll->name,
                $participant->display_name,
                $completed,
                $poll->participants()->count(),
            );

            $push = [
                'title' => $completed === $total
                    ? 'Ya han votado todos: '.$poll->name
                    : $participant->display_name.' ha votado',
                'body' => $poll->name.' · '.$completed.' de '.$total.' votos',
                'url' => route('polls.show', $poll->id),
                'tag' => 'poll-vote-'.$poll->id,
                // Con todos los votos el aviso es de la votación, no de una persona.
                'icon' => $completed === $total
                    ? PushIcon::LOGO
                    : PushIcon::forPlayer($participant->player_id, $participant->display_name, $poll->created_by),
            ];

            DB::afterCommit(fn () => rescue(fn () => AccountNotifier::send(
                $poll->creator,
                $push,
                $mailOrganizer ? $notification : null,
            )));
        }

        return redirect($participantUrl)->with('success', 'Voto guardado correctamente.');
    }
}
