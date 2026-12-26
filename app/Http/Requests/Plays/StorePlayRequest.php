<?php

namespace App\Http\Requests\Plays;

use App\Support\PlayScores;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePlayRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'submission_key' => ['nullable', 'uuid'],

            'game_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'game_ids.*' => [
                'integer',
                'distinct',
                'exists:games,id',
            ],

            'expansion_ids' => [
                'nullable',
                'array',
            ],

            'expansion_ids.*' => [
                'nullable',
                'integer',
                'exists:expansions,id',
            ],

            'played_at' => [
                'required',
                'date',
            ],

            'player_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'player_ids.*' => [
                'integer',
                'distinct',
                'exists:players,id',
            ],

            'team_results' => ['sometimes', 'array'],
            'team_results.*' => ['nullable', 'in:won,lost'],
            'winner_player_ids' => ['sometimes', 'array'],
            'winner_player_ids.*' => ['array'],
            'winner_player_ids.*.*' => [
                'integer',
                'exists:players,id',
            ],

            // Puntuaciones opcionales por juego: de cada participante o,
            // en cooperativos, del equipo.
            'scores' => ['sometimes', 'array'],
            'scores.*' => ['array'],
            'scores.*.*' => PlayScores::rules(),
            'team_scores' => ['sometimes', 'array'],
            'team_scores.*' => PlayScores::rules(),

            'notes' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'poll_id' => [
                'nullable',
                'integer',
                'exists:polls,id',
            ],

            'meetup_id' => [
                'nullable',
                'integer',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return PlayScores::messages(['scores.*.*', 'team_scores.*']);
    }
}
