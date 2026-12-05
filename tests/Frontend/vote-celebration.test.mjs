import test from 'node:test';
import assert from 'node:assert/strict';
import { voteCelebrationKey } from '../../resources/js/lib/vote-celebration.ts';

void test('El enlace común y los enlaces personales guardan claves distintas en una misma votación', () => {
    assert.equal(
        voteCelebrationKey(42, null),
        'boardgame-vote:confetti:42:shared',
    );
    assert.equal(voteCelebrationKey(42, 7), 'boardgame-vote:confetti:42:7');
    assert.equal(voteCelebrationKey(42, 9), 'boardgame-vote:confetti:42:9');
});

void test('El mismo participante tiene una clave independiente para cada votación', () => {
    assert.notEqual(voteCelebrationKey(42, 7), voteCelebrationKey(43, 7));
    assert.notEqual(voteCelebrationKey(42, null), voteCelebrationKey(43, null));
});
