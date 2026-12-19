<?php

namespace App\Http\Requests\Polls;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePollRequest extends FormRequest
{
    /**
     * Quién puede usar cada colección, jugador y juego lo comprueba
     * CreatePoll, que conoce al usuario y el contexto de la quedada.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'single_choice' => ['sometimes', 'boolean'],
            'ranking_slots' => ['nullable', 'integer', 'between:1,3'],
            'create_second_game' => ['sometimes', 'boolean'],
            'submission_key' => ['nullable', 'uuid'],
            'meetup_id' => [
                'nullable', 'required_with:meetup_slot',
                'integer', 'min:1',
            ],
            'meetup_slot' => [
                'nullable', 'required_with:meetup_id',
                'integer', 'in:1,2',
            ],
            'parent_poll_id' => [
                'nullable', 'integer', 'exists:polls,id',
            ],

            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'collection_ids.*' => [
                'integer',
                'distinct',
                'exists:game_collections,id',
            ],

            'player_ids' => [
                'required',
                'array',
                'min:2',
            ],

            'player_ids.*' => [
                'integer',
                'distinct',
                'exists:players,id',
            ],

            'candidate_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'candidate_ids.*' => [
                'integer',
                'distinct',
                'exists:games,id',
            ],

            'candidate_notes' => [
                'nullable',
                'array',
            ],

            'candidate_notes.*' => [
                'nullable',
                'string',
                'max:1000',
            ],

            'candidate_expansion_ids' => [
                'nullable',
                'array',
            ],

            'candidate_expansion_ids.*' => [
                'nullable',
                'integer',
                'exists:expansions,id',
            ],
        ];
    }
}
