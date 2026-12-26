import test from 'node:test';
import assert from 'node:assert/strict';
import {
    formatScore,
    hasAnyScore,
    hasInvalidScores,
    keepParticipantScores,
    parseScore,
    SCORE_RANGE_MESSAGE,
    scoreInput,
    scoreProblem,
    scoreServerError,
    scoreInputs,
    scoresPayload,
    toggleScoreSign,
} from '../../resources/js/lib/play-scores.ts';

void test('Vacío es «sin puntuación», distinto de cero', () => {
    assert.equal(parseScore(''), null);
    assert.equal(parseScore('   '), null);
    assert.equal(parseScore('0'), '0');
    assert.equal(parseScore('0,0'), '0.0');
});

void test('Admite negativos, decimales con coma o punto y signos tipográficos', () => {
    assert.equal(parseScore('-12,5'), '-12.5');
    assert.equal(parseScore('3.25'), '3.25');
    assert.equal(parseScore('−4'), '-4');
    assert.equal(parseScore('+7'), '7');
    assert.equal(parseScore(' 1 000 '), '1000');
});

void test('Rechaza texto, más de dos decimales y números enormes', () => {
    for (const text of ['diez', '1,234', '1.2.3', '123456789', '-', '--3']) {
        assert.equal(parseScore(text), undefined, text);
    }
});

void test('El botón ± cambia el signo', () => {
    assert.equal(toggleScoreSign('5'), '-5');
    assert.equal(toggleScoreSign('-5'), '5');
    assert.equal(toggleScoreSign(''), '-');
});

void test('Solo se envían las puntuaciones con valor de quien participa', () => {
    const scores = { 1: '10', 2: '', 3: '-2,5', 4: '0' };
    assert.deepEqual(scoresPayload(scores, [1, 2, 3]), { 1: '10', 3: '-2.5' });
    assert.deepEqual(scoresPayload(scores, [4]), { 4: '0' });
});

void test('Quitar a un participante quita su puntuación', () => {
    assert.deepEqual(keepParticipantScores({ 1: '3', 2: '4' }, [2]), {
        2: '4',
    });
});

void test('Detecta campos no válidos solo entre los participantes', () => {
    assert.equal(hasInvalidScores({ 1: 'x' }, [2]), false);
    assert.equal(hasInvalidScores({ 1: 'x' }, [1]), true);
    assert.equal(hasInvalidScores({}, [], '1,999'), true);
    assert.equal(hasInvalidScores({}, [], ''), false);
});

void test('Puntuaciones guardadas al formulario y a texto', () => {
    assert.deepEqual(scoreInputs({ 1: 7.5, 2: 0, 3: -1 }), {
        1: '7,5',
        2: '0',
        3: '-1',
    });
    assert.equal(scoreInput(null), '');
    assert.equal(formatScore(-12.5), '-12,5');
    assert.equal(formatScore(1234), '1234');
    assert.equal(hasAnyScore({ 1: ' ' }, ''), false);
    assert.equal(hasAnyScore({ 1: '0' }), true);
});

void test('each invalid score says what is wrong, including the range', () => {
    assert.equal(scoreProblem(''), null);
    assert.equal(scoreProblem('-12,5'), null);
    assert.equal(scoreProblem('099999999'), null);
    assert.equal(
        scoreProblem('diez'),
        'Escribe solo un número, por ejemplo 12 o 7,5.',
    );
    assert.equal(scoreProblem('1,234'), 'Usa como mucho 2 decimales.');
    assert.equal(scoreProblem('100000000'), SCORE_RANGE_MESSAGE);
    assert.equal(scoreProblem('-123456789,5'), SCORE_RANGE_MESSAGE);
});

void test('server errors are found for the right scores block', () => {
    const errors = {
        notes: 'Nota',
        'scores.7.3': 'La puntuación admite como mucho 2 decimales.',
        'team_scores.9': 'Fuera de rango',
    };
    assert.equal(
        scoreServerError(errors, ['scores.7', 'team_scores.7']),
        'La puntuación admite como mucho 2 decimales.',
    );
    assert.equal(
        scoreServerError(errors, ['scores.9', 'team_scores.9']),
        'Fuera de rango',
    );
    assert.equal(
        scoreServerError(errors, ['scores.70', 'team_scores.70']),
        undefined,
    );
    assert.equal(
        scoreServerError({ scores: 'General' }, ['scores']),
        'General',
    );
});
