import test from 'node:test';
import assert from 'node:assert/strict';
import { playResultText } from '../../resources/js/lib/meetup-next-step.ts';

void test('el resumen de una partida distingue competitivas y cooperativas', () => {
    const play = (winners, team_result = null) => ({
        game: 'Azul',
        winners,
        team_result,
    });

    assert.equal(playResultText(play(['Alejandro'])), 'ganó Alejandro');
    assert.equal(
        playResultText(play(['Alejandro', 'Miki'])),
        'ganaron Alejandro y Miki',
    );
    assert.equal(playResultText(play([], 'won')), 'ganasteis todos');
    assert.equal(playResultText(play([], 'lost')), 'ganó el juego');
    assert.equal(playResultText(play([])), null);
});
