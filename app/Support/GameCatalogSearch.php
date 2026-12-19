<?php

namespace App\Support;

use App\Models\Game;
use Illuminate\Database\Eloquent\Builder;

/**
 * Búsqueda por texto del listado de juegos. Ignora la puntuación y los
 * guiones, prioriza los títulos que empiezan por lo buscado y, si ningún
 * título coincide, busca también en la descripción.
 */
final class GameCatalogSearch
{
    /**
     * @param  Builder<Game>  $query
     */
    public static function apply(Builder $query, string $search): void
    {
        $replacements = [
            "'" => '', '‘' => '', '’' => '',
            ',' => ' ', ':' => ' ', '.' => ' ', '!' => ' ', '?' => ' ',
            '-' => ' ', '‐' => ' ', '‑' => ' ', '‒' => ' ',
            '–' => ' ', '—' => ' ', '−' => ' ',
        ];
        $terms = preg_split(
            '/\s+|(?<=\p{N})(?=\p{L})|(?<=\p{L})(?=\p{N})/u',
            strtr($search, $replacements),
            -1,
            PREG_SPLIT_NO_EMPTY,
        );

        if ($terms === false || $terms === []) {
            return;
        }

        $bindings = [];
        foreach ($replacements as $original => $replacement) {
            $bindings[] = $original;
            $bindings[] = $replacement;
        }

        $normalizedColumn = fn (bool $useDescription) => str_repeat('REPLACE(', count($replacements) + 2)
            .($useDescription ? 'games.short_description' : 'games.name')
            .str_repeat(', ?, ?)', count($replacements))
            .", '  ', ' '), '  ', ' ')";

        $name = $normalizedColumn(false);
        $description = $normalizedColumn(true);

        // Priorizar los títulos que comienzan por la búsqueda.
        $prefix = implode(' ', $terms).'%';
        if ((clone $query)->whereRaw("$name LIKE ?", [...$bindings, $prefix])->exists()) {
            $query->whereRaw("$name LIKE ?", [...$bindings, $prefix]);

            return;
        }

        $titleQuery = clone $query;
        foreach ($terms as $term) {
            $titleQuery->whereRaw("$name LIKE ?", [...$bindings, "%$term%"]);
        }

        if ($titleQuery->exists()) {
            foreach ($terms as $term) {
                $query->whereRaw("$name LIKE ?", [...$bindings, "%$term%"]);
            }

            return;
        }

        // Buscar también en la descripción si ningún título coincide.
        foreach ($terms as $term) {
            $pattern = "%$term%";
            $query->where(fn ($part) => $part
                ->whereRaw("$name LIKE ?", [...$bindings, $pattern])
                ->orWhereRaw("$description LIKE ?", [...$bindings, $pattern]));
        }
    }
}
