<?php

namespace App\Http\Requests\Polls;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

class PollRecommendationsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'player_ids' => [
                'required',
                'array',
                'min:2',
            ],

            'player_ids.*' => [
                'integer',
                'distinct',
            ],

            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],

            'collection_ids.*' => [
                'integer',
                'distinct',
            ],
        ];
    }

    /**
     * Jugadores activos del organizador, comprobados en una sola consulta
     * (y no una por jugador).
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $ids = $this->input('player_ids');
                if ($validator->errors()->isNotEmpty() || ! is_array($ids)) {
                    return;
                }

                $valid = DB::table('players')
                    ->where('created_by', $this->user()?->id)
                    ->where('is_active', true)
                    ->whereIntegerInRaw('id', array_map('intval', $ids))
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id)
                    ->flip();

                foreach (array_values($ids) as $index => $id) {
                    if (! $valid->has((int) $id)) {
                        $validator->errors()->add("player_ids.{$index}", 'El jugador seleccionado no es válido.');
                    }
                }
            },
        ];
    }
}
