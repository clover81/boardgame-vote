<?php

namespace App\Support;

use App\Services\BggGameNumbers;
use SimpleXMLElement;

/**
 * @phpstan-type VoteRow array{players: int, best_votes: int, recommended_votes: int, not_recommended_votes: int}
 * @phpstan-type GameRow array{name: string, year: int|null, rank: int|null, rating: float|null, ratings_count: int|null, min_players: int|null, max_players: int|null, min_playtime: int|null, max_playtime: int|null, complexity: float|null, thumbnail_url: string|null, categories: string, mechanisms: string}
 */
final class BggDiscoveryData
{
    /** @return array{game: GameRow, votes: list<VoteRow>}|null */
    public static function parse(SimpleXMLElement $item): ?array
    {
        if ((string) $item['type'] !== 'boardgame') {
            return null;
        }

        $name = '';
        foreach ($item->name as $node) {
            if ((string) $node['type'] === 'primary') {
                $name = trim((string) $node['value']);
                break;
            }
        }

        if ($name === '') {
            return null;
        }

        $min = self::integer((string) ($item->minplayers['value'] ?? ''), 1, 255);
        $max = self::integer((string) ($item->maxplayers['value'] ?? ''), 1, 255);
        if ($min === null || $max === null || $min > $max) {
            $min = $max = null;
        }

        $stats = $item->statistics->ratings ?? null;
        if ($stats === null) {
            return null;
        }
        $rank = null;
        foreach ($stats->ranks->rank ?? [] as $node) {
            if ((string) $node['name'] === 'boardgame') {
                $rank = self::integer((string) $node['value'], 1);
                break;
            }
        }

        $categories = [];
        $mechanisms = [];
        foreach ($item->link as $link) {
            if ((string) $link['type'] === 'boardgamecategory') {
                $categories[] = (string) $link['value'];
            }
            if ((string) $link['type'] === 'boardgamemechanic') {
                $mechanisms[] = (string) $link['value'];
            }
        }

        $votes = [];
        foreach ($item->poll as $poll) {
            if ((string) $poll['name'] !== 'suggested_numplayers') {
                continue;
            }

            foreach ($poll->results as $result) {
                $players = self::integer((string) $result['numplayers'], 1, 255);
                if ($players === null || $min === null || $players < $min || $players > $max) {
                    continue;
                }

                $counts = ['Best' => 0, 'Recommended' => 0, 'Not Recommended' => 0];
                foreach ($result->result as $vote) {
                    $label = (string) $vote['value'];
                    if (array_key_exists($label, $counts)) {
                        $counts[$label] = self::integer((string) $vote['numvotes'], 0) ?? 0;
                    }
                }

                $votes[$players] = [
                    'players' => $players,
                    'best_votes' => $counts['Best'],
                    'recommended_votes' => $counts['Recommended'],
                    'not_recommended_votes' => $counts['Not Recommended'],
                ];
            }
            break;
        }

        $thumbnail = trim((string) $item->thumbnail);
        if (! str_starts_with($thumbnail, 'https://') || strlen($thumbnail) > 2048) {
            $thumbnail = null;
        }

        return [
            'game' => [
                'name' => mb_substr($name, 0, 255),
                'year' => self::integer((string) ($item->yearpublished['value'] ?? ''), -5000, 3000),
                'rank' => $rank,
                'rating' => self::rating((string) ($stats->average['value'] ?? '')),
                'ratings_count' => self::integer((string) ($stats->usersrated['value'] ?? ''), 0),
                'min_players' => $min,
                'max_players' => $max,
                ...BggGameNumbers::playtimeRange((string) ($item->minplaytime['value'] ?? ''), (string) ($item->maxplaytime['value'] ?? '')),
                'complexity' => BggGameNumbers::complexity((string) ($stats->averageweight['value'] ?? '')),
                'thumbnail_url' => $thumbnail,
                'categories' => implode(' · ', $categories),
                'mechanisms' => implode(' · ', $mechanisms),
            ],
            'votes' => array_values($votes),
        ];
    }

    public static function integer(string $value, int $min, int $max = 2147483647): ?int
    {
        $number = filter_var(trim($value), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $number === false ? null : $number;
    }

    public static function rating(string $value): ?float
    {
        return is_numeric($value) && (float) $value >= 1 && (float) $value <= 10
            ? round((float) $value, 2)
            : null;
    }
}
