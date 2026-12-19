import test from 'node:test';
import assert from 'node:assert/strict';
import {
    collectionIdsIncludingGames,
    gamesInCollections,
    idealGamesFor,
    maximumRankingSlots,
    otherCompatibleGamesFor,
    pollReadinessIssues,
    rankingDescription,
    suggestedRankingSlots,
} from '../../resources/js/lib/poll-create-rules.ts';

await test('Propone más preferencias con más candidatos y jugadores', () => {
    assert.equal(suggestedRankingSlots(2, 6), 1);
    assert.equal(suggestedRankingSlots(4, 6), 2);
    assert.equal(suggestedRankingSlots(5, 4), 2);
    assert.equal(suggestedRankingSlots(5, 5), 3);
    assert.equal(suggestedRankingSlots(6, 4), 3);
    assert.equal(suggestedRankingSlots(6, 3), 2);
});

await test('Nunca más preferencias que candidatos menos uno, hasta tres', () => {
    assert.equal(maximumRankingSlots(0), 1);
    assert.equal(maximumRankingSlots(2), 1);
    assert.equal(maximumRankingSlots(3), 2);
    assert.equal(maximumRankingSlots(9), 3);
    assert.equal(rankingDescription(1), 'Una preferencia: 1 punto.');
    assert.equal(rankingDescription(2), 'Dos preferencias: 2 y 1 puntos.');
    assert.equal(rankingDescription(3), 'Tres preferencias: 3, 2 y 1 puntos.');
});

const game = (id, collections, min, max, ideal) => ({
    id,
    collection_ids: collections,
    min_players: min,
    max_players: max,
    ideal_player_counts: ideal,
});
const ids = (list) => list.map((item) => item.id);

await test('Separa los juegos ideales de los otros compatibles', () => {
    const games = [
        game(1, [1], 2, 4, [3]),
        game(2, [1, 2], 1, 5, [4]),
        game(3, [2], 2, 2, [2]),
        game(4, [3], 2, 6, [3]),
    ];
    const available = gamesInCollections(games, [1, 2]);

    assert.deepEqual(ids(available), [1, 2, 3]);
    assert.deepEqual(gamesInCollections(games, []), []);
    assert.deepEqual(ids(idealGamesFor(available, 3)), [1]);
    assert.deepEqual(ids(otherCompatibleGamesFor(available, 3)), [2]);
    assert.deepEqual(ids(idealGamesFor(available, 2)), [3]);
    assert.deepEqual(ids(otherCompatibleGamesFor(available, 2)), [1, 2]);
    assert.deepEqual(idealGamesFor(available, 0), []);
    assert.deepEqual(otherCompatibleGamesFor(available, 0), []);
});

await test('Explica qué falta para crear la votación', () => {
    const ready = {
        name: 'Partida',
        collectionCount: 1,
        playerCount: 3,
        candidateCount: 2,
        unavailableCount: 0,
    };
    const keys = (state) =>
        pollReadinessIssues({ ...ready, ...state }).map((issue) => issue.key);

    assert.deepEqual(keys({}), []);
    assert.deepEqual(keys({ name: '  ' }), ['name']);
    assert.deepEqual(keys({ collectionCount: 0, candidateCount: 0 }), [
        'collections',
    ]);
    assert.deepEqual(keys({ playerCount: 1, candidateCount: 0 }), ['players']);
    assert.deepEqual(keys({ candidateCount: 0 }), ['candidates']);
    assert.deepEqual(keys({ unavailableCount: 1 }), ['incompatible']);
    assert.equal(
        pollReadinessIssues({ ...ready, candidateCount: 0 })[0].href,
        '#poll-candidates',
    );
});

await test('Añade la primera colección de cada juego que falte', () => {
    const collections = [{ id: 1 }, { id: 2 }, { id: 3 }];
    const games = [
        { collection_ids: [1] },
        { collection_ids: [3, 2] },
        { collection_ids: [9] },
    ];

    assert.deepEqual(
        collectionIdsIncludingGames([1], games, collections),
        [1, 2],
    );
    assert.deepEqual(collectionIdsIncludingGames([], [], collections), []);
});
