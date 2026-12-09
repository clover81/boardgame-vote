<?php

namespace App\Http\Controllers;

use App\Models\Poll;
use App\Services\MeetupGuestNotifier;
use App\Support\PollDecision;
use App\Support\PollReturn;
use App\Support\PollTieBreakOutcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PollTieBreakController extends Controller
{
    public function store(Poll $poll): RedirectResponse
    {
        $userId = (int) request()->user()->id;

        abort_unless((int) $poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $userId) {
            $original = Poll::query()
                ->where('created_by', $userId)
                ->lockForUpdate()
                ->findOrFail($poll->id);

            // Una segunda pulsación no crea otra ronda.
            if ($existing = $original->tieBreakPoll()->first()) {
                return redirect()->route('polls.show', ['poll' => $existing, ...PollReturn::query(request()->query('back'))]);
            }

            if ($original->status !== 'closed' ||
                $original->tie_break_for_poll_id !== null) {
                return back()->withErrors([
                    'poll' => 'Esta votación no permite crear un desempate.',
                ]);
            }

            $original->load('candidates');
            $counts = PollDecision::voteCounts($original->candidates->modelKeys());
            $tied = PollDecision::leadingCandidates($original, $counts);

            if ($tied->isEmpty()) {
                return back()->withErrors([
                    'poll' => 'No hay votos suficientes para desempatar.',
                ]);
            }

            if ($tied->count() < 2) {
                return back()->withErrors([
                    'poll' => 'La votación ya tiene un ganador único.',
                ]);
            }

            $original->load(['participants', 'gameCollections']);

            do {
                $token = Str::upper(Str::random(10));
            } while (Poll::where('token', $token)->exists());

            $round = Poll::create([
                'created_by' => $userId,
                'name' => Str::limit('Desempate · '.$original->name, 255, ''),
                'token' => $token,
                'status' => 'draft',
                'ranking_slots' => 1,
                'single_choice' => true,
                'tie_break_for_poll_id' => $original->id,
            ]);

            foreach ($original->participants as $participant) {
                $round->participants()->create([
                    'player_id' => $participant->player_id,
                    'display_name' => $participant->display_name,
                ]);
            }

            foreach ($tied as $candidate) {
                $round->candidates()->create([
                    'game_id' => $candidate->game_id,
                    'expansion_id' => $candidate->expansion_id,
                    'note' => $candidate->note,
                ]);
            }

            $round->gameCollections()->sync(
                $original->gameCollections->pluck('id')->all()
            );

            return redirect()
                ->route('polls.show', ['poll' => $round, ...PollReturn::query(request()->query('back'))])
                ->with('success', 'Desempate preparado correctamente.');
        });
    }

    public function draw(Poll $poll): RedirectResponse
    {
        $userId = (int) request()->user()->id;

        abort_unless((int) $poll->created_by === $userId, 403);

        return DB::transaction(function () use ($poll, $userId): RedirectResponse {
            $original = Poll::query()
                ->whereKey($poll->id)
                ->where('created_by', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $original->status !== 'closed'
                || $original->tie_break_for_poll_id !== null
            ) {
                return back()->withErrors([
                    'poll' => 'No se puede sortear el ganador de esta votación.',
                ]);
            }

            $round = $original->tieBreakPoll()
                ->lockForUpdate()
                ->first();

            if ($round === null || $round->status !== 'closed') {
                return back()->withErrors([
                    'poll' => 'La ronda de desempate todavía no ha terminado.',
                ]);
            }

            // El sorteo es irreversible desde la interfaz.
            if ($original->tie_break_draw_winner_game_id !== null) {
                return redirect()->route('polls.show', ['poll' => $original, ...PollReturn::query(request()->query('back'))])
                    ->with('success', 'El sorteo ya estaba registrado.');
            }

            $finalists = PollTieBreakOutcome::firstChoiceLeaders($round);
            if ($finalists->count() < 2) {
                return back()->withErrors([
                    'poll' => 'No existe un empate absoluto que requiera sorteo.',
                ]);
            }

            $chosen = $finalists->get(
                random_int(0, $finalists->count() - 1)
            );

            $original->update([
                'tie_break_draw_winner_game_id' => $chosen['game_id'],
                'tie_break_drawn_at' => now(),
            ]);
            rescue(fn () => app(MeetupGuestNotifier::class)->pollDecided($original));

            return redirect()->route('polls.show', ['poll' => $original, ...PollReturn::query(request()->query('back'))])
                ->with('success', 'Sorteo realizado y ganador registrado.');
        });
    }
}
