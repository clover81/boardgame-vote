import test from 'node:test';
import assert from 'node:assert/strict';
import { backLabel, fromDashboard } from '../../resources/js/lib/back-link.ts';

void test('Cada destino tiene siempre el mismo nombre', () => {
    assert.equal(backLabel('/dashboard'), 'Volver al inicio');
    assert.equal(backLabel('/meetups'), 'Volver a quedadas');
    assert.equal(
        backLabel('/meetups/4?focus=preparar-juegos#preparar-juegos'),
        'Volver a la quedada',
    );
    assert.equal(backLabel('/polls?status=closed'), 'Volver a votaciones');
    assert.equal(backLabel('/polls/3?from=history'), 'Volver a la votación');
    assert.equal(backLabel('/games?collection_id=1'), 'Volver a la colección');
    assert.equal(backLabel('/games/3'), 'Volver al juego');
    assert.equal(backLabel('/plays'), 'Volver a partidas jugadas');
    assert.equal(backLabel('/players/3'), 'Volver al jugador');
    assert.equal(backLabel('/players'), 'Volver a jugadores');
    assert.equal(backLabel('/statistics'), 'Volver a estadísticas');
});

void test('Acepta direcciones completas con dominio', () => {
    assert.equal(
        backLabel('https://clover.example/polls/3?from=history'),
        'Volver a la votación',
    );
});

void test('Un destino desconocido no inventa un nombre', () => {
    assert.equal(backLabel('/otra-cosa'), 'Volver');
    assert.equal(backLabel('/gamesx'), 'Volver');
});

void test('Reconoce las fichas abiertas desde Inicio', () => {
    assert.equal(fromDashboard('/meetups/1?from=dashboard'), true);
    assert.equal(fromDashboard('/meetups/1?from=meetup'), false);
    assert.equal(fromDashboard('/meetups/1'), false);
});
