<?php

namespace App\Http\Requests\Games;

use App\Support\GameFormRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGameRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...GameFormRules::catalog($this->filled('min_playtime')),
            // Sin colecciones, el formulario avisa de que se creará «Mi
            // colección» y lo indica con first_collection.
            'first_collection' => ['sometimes', 'boolean'],
            'collection_ids' => [
                Rule::requiredIf(fn (): bool => ! $this->boolean('first_collection')),
                'array',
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
