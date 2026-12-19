<?php

namespace App\Http\Requests\Games;

use App\Support\GameFormRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreGameRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...GameFormRules::catalog($this->filled('min_playtime')),
            'collection_ids' => [
                'required',
                'array',
                'min:1',
            ],
            'collection_ids.*' => [
                'integer',
                'distinct',
            ],
            'bgg_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'bgg_expansion_ids' => [
                'nullable',
                'array',
            ],
            'bgg_expansion_ids.*' => [
                'integer',
                'distinct',
                'min:1',
            ],
        ];
    }
}
