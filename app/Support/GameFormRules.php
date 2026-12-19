<?php

namespace App\Support;

/**
 * Reglas de los campos de la ficha comunes a crear y editar un juego.
 */
final class GameFormRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function catalog(bool $minPlaytimeFilled): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            'image_url' => ['nullable', 'url'],

            'min_players' => ['required', 'integer', 'min:1', 'max:255'],
            'max_players' => ['required', 'integer', 'min:1', 'max:255', 'gte:min_players'],

            'min_playtime' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'max_playtime' => [
                'nullable', 'integer', 'min:1', 'max:65535',
                ...($minPlaytimeFilled ? ['gte:min_playtime'] : []),
            ],

            'complexity' => ['nullable', 'numeric', 'between:1,5'],

            'game_modes' => [
                'present',
                'array',
                'max:3',
            ],

            'game_modes.*' => [
                'string',
                'in:competitive,cooperative,semi_cooperative',
                'distinct',
            ],

            'short_description' => ['nullable', 'string'],
            'additional_information' => ['nullable', 'string'],

            'bgg_url' => ['nullable', 'url'],
            'youtube_url' => ['nullable', 'url'],

            'ideal_player_counts' => ['present', 'array'],
            'ideal_player_counts.*' => [
                'required',
                'integer',
                'min:1',
                'max:20',
                'gte:min_players',
                'lte:max_players',
                'distinct',
            ],
        ];
    }
}
