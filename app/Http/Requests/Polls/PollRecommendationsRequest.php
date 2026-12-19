<?php

namespace App\Http\Requests\Polls;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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

                Rule::exists(
                    'players',
                    'id'
                )->where(
                    fn ($query) => $query->where(
                        'is_active',
                        true
                    )
                        ->where('created_by', $this->user()?->id)
                ),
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
}
