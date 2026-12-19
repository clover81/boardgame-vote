import assert from 'node:assert/strict';
import test from 'node:test';

import {
    filterVoteCandidates,
    myChoiceLabel,
    preferencePointsLabel,
    resultUnit,
    savedCandidate,
    sessionWinnerCandidateId,
    sortSessionCandidates,
    storedVote,
    voteButtonLabel,
    voteOptionLabel,
} from '../../resources/js/lib/vote-page.ts';

const candidate = (id, name, expansion = null) => ({
    id,
    game: { id: id * 10, name },
    expansion,
});
const candidates = [
    candidate(1, 'Wingspan'),
    candidate(2, 'Azul', { id: 5, name: 'Pabellón de verano' }),
    candidate(3, 'Árbol'),
    candidate(4, 'azul'),
];

await test('busca sin tildes ni mayúsculas y ordena por nombre', () => {
    const names = (list) => list.map((item) => item.id);
    assert.deepEqual(
        names(filterVoteCandidates(candidates, '', 'name')),
        [3, 2, 4, 1],
    );
    assert.deepEqual(
        names(filterVoteCandidates(candidates, '', 'name_desc')),
        [1, 2, 4, 3],
    );
    assert.deepEqual(
        names(filterVoteCandidates(candidates, 'ARBOL', 'name')),
        [3],
    );
    assert.deepEqual(
        names(filterVoteCandidates(candidates, 'zzz', 'name')),
        [],
    );
});

await test('la opción elegida lleva su expansión', () => {
    assert.equal(voteOptionLabel(candidates, 2), 'Azul + Pabellón de verano');
    assert.equal(voteOptionLabel(candidates, 1), 'Wingspan');
    assert.equal(voteOptionLabel(candidates, null), null);
});

await test('puntos por preferencia y unidad del resultado', () => {
    const ranked = { ranking_slots: 3, single_choice: false };
    assert.equal(preferencePointsLabel(ranked, 1), '3 puntos');
    assert.equal(preferencePointsLabel(ranked, 3), '1 punto');
    assert.equal(
        preferencePointsLabel({ ranking_slots: null, single_choice: false }, 1),
        '2 puntos',
    );
    assert.equal(
        preferencePointsLabel({ ranking_slots: null, single_choice: true }, 1),
        '1 punto',
    );
    assert.equal(
        resultUnit({ ranking_slots: 1, single_choice: false }, 2),
        'votos',
    );
    assert.equal(resultUnit(ranked, 1), 'punto');
});

await test('voto guardado por posición', () => {
    const votes = [
        { position: 2, candidate_id: 7 },
        { position: 1, candidate_id: 9 },
    ];
    assert.deepEqual(storedVote(votes), { 1: 9, 2: 7 });
    assert.equal(savedCandidate(votes, 1), 9);
    assert.equal(savedCandidate(votes, 3), null);
});

await test('el botón dice qué falta por elegir', () => {
    const base = {
        processing: false,
        canSubmit: false,
        needsSecondChoice: true,
        needsThirdChoice: true,
        first: null,
        second: null,
        third: null,
    };
    assert.equal(
        voteButtonLabel({ ...base, processing: true }),
        'Guardando...',
    );
    assert.equal(voteButtonLabel(base), 'Elige tu 1.ª opción');
    assert.equal(voteButtonLabel({ ...base, first: 1 }), 'Elige tu 2.ª opción');
    assert.equal(
        voteButtonLabel({ ...base, first: 1, second: 2 }),
        'Elige tu 3.ª opción',
    );
    assert.equal(
        voteButtonLabel({ ...base, canSubmit: true }),
        'Confirmar votos',
    );
    assert.equal(
        voteButtonLabel({
            ...base,
            needsSecondChoice: false,
            needsThirdChoice: false,
        }),
        'Elige un juego',
    );
});

await test('el ganador sale de los resultados o del desempate', () => {
    const results = [
        { candidate_id: 1, rank: 2, is_winner: false },
        { candidate_id: 3, rank: 1, is_winner: true },
    ];
    const poll = { status: 'closed', tie_break_outcome: null, candidates };
    assert.equal(
        sessionWinnerCandidateId({ ...poll, status: 'open' }, results),
        null,
    );
    assert.equal(sessionWinnerCandidateId(poll, results), 3);
    assert.equal(
        sessionWinnerCandidateId(
            { ...poll, tie_break_outcome: { winner: { game_id: 20 } } },
            results.map((result) => ({ ...result, is_winner: false })),
        ),
        2,
    );
});

await test('al cerrar, el ganador y la clasificación van primero', () => {
    const results = [
        { candidate_id: 1, rank: 1 },
        { candidate_id: 4, rank: 2 },
    ];
    const ids = (poll, winner) =>
        sortSessionCandidates({ ...poll, candidates }, results, winner).map(
            (item) => item.id,
        );
    assert.deepEqual(ids({ status: 'open' }, null), [3, 2, 4, 1]);
    assert.deepEqual(ids({ status: 'closed' }, 2), [2, 1, 4, 3]);
});

await test('etiqueta de lo que votó cada persona', () => {
    const votes = [
        { position: 1, candidate_id: 1 },
        { position: 3, candidate_id: 2 },
    ];
    assert.equal(myChoiceLabel(votes, 1, true), 'Tu primera opción');
    assert.equal(myChoiceLabel(votes, 1, false), '✓ Tu voto');
    assert.equal(myChoiceLabel(votes, 2, true), 'Tu tercera opción');
    assert.equal(myChoiceLabel(votes, 3, true), null);
});
