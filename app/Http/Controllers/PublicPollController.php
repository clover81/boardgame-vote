<?php

namespace App\Http\Controllers;

use App\Models\Poll;
use App\Models\PollParticipant;
use App\Services\PublicPollVote;
use App\Support\MeetupJourney;
use App\Support\PublicPollPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

class PublicPollController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | MOSTRAR VOTACIÓN PÚBLICA
    |--------------------------------------------------------------------------
    */

    public function redirectParticipant(string $voteToken): RedirectResponse
    {
        $participant = PollParticipant::query()
            ->where('vote_token', $voteToken)
            ->with('poll:id,token')
            ->firstOrFail();

        abort_unless($participant->poll !== null && hash_equals($participant->vote_token, $voteToken), 404);

        return redirect()->route('vote.participant.show', [
            'token' => $participant->poll->token,
            'voteToken' => $participant->vote_token,
        ]);
    }

    public function showForParticipant(
        string $token,
        string $voteToken
    ): Response|RedirectResponse {
        $poll = Poll::where('token', $token)->firstOrFail();

        $participant = $poll->participants()
            ->where('vote_token', $voteToken)
            ->firstOrFail();

        // Las votaciones de una quedada se viven desde el enlace personal de
        // la quedada: el enlace antiguo lleva a la misma fase de ese recorrido.
        $journeyUrl = MeetupJourney::urlForPollParticipant($poll, $participant);
        if ($journeyUrl !== null) {
            return redirect()->to($journeyUrl);
        }

        return PublicPollPage::forParticipant($poll, $participant);
    }

    public function showSharedResults(string $token): Response
    {
        $poll = Poll::query()->where('token', $token)->where('status', 'closed')->firstOrFail();

        return PublicPollPage::sharedResults($poll);
    }

    public function voteForParticipant(
        Request $request,
        string $token,
        string $voteToken,
        PublicPollVote $votes
    ): RedirectResponse {
        return DB::transaction(function () use ($request, $token, $voteToken, $votes): RedirectResponse {
            $poll = Poll::where('token', $token)->lockForUpdate()->firstOrFail();

            $participant = $poll->participants()
                ->where('vote_token', $voteToken)
                ->firstOrFail();

            $participantUrl = MeetupJourney::urlForPollParticipant($poll, $participant)
                ?? route('vote.participant.show', [
                    'token' => $token,
                    'voteToken' => $voteToken,
                ]);

            return $votes->record($request, $poll, $participant, $participantUrl);
        });
    }
}
