import test from 'node:test';
import assert from 'node:assert/strict';
import {
    backLabel,
    fromDashboard,
    meetupBackPath,
    rememberedMeetupBackPath,
    forgetMeetupOrigin,
} from '../../resources/js/lib/back-link.ts';

void test('Cada destino tiene siempre el mismo nombre', () => {
    assert.equal(backLabel('/dashboard'), 'Volver al inicio');
    assert.equal(backLabel('/meetups'), 'Volver a sesiones');
    assert.equal(
        backLabel('/meetups/4?focus=preparar-juegos#preparar-juegos'),
        'Volver a la sesión',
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

void test('La ficha de una sesión vuelve a donde se abrió, solo a destinos internos', () => {
    assert.equal(meetupBackPath('/meetups/4'), '/meetups');
    assert.equal(meetupBackPath('/meetups/4?from=dashboard'), '/dashboard');
    assert.equal(
        meetupBackPath(
            `/meetups/4?back=${encodeURIComponent('/polls?status=open&search=rey')}`,
        ),
        '/polls?status=open&search=rey',
    );
    assert.equal(meetupBackPath('/meetups/4?back=%2Fpolls'), '/polls');
    assert.equal(
        meetupBackPath('/meetups/4?back=%2Fgroup%2Factivity'),
        '/group/activity',
    );
    assert.equal(backLabel('/group/activity'), 'Volver al grupo');
    // Nada de otros sitios ni de rutas que no sean listados conocidos.
    for (const back of [
        'https://evil.example/polls',
        '//evil.example',
        '/polls/3',
        '/pollsx',
        '/admin',
        'javascript:alert(1)',
    ]) {
        assert.equal(
            meetupBackPath(`/meetups/4?back=${encodeURIComponent(back)}`),
            '/meetups',
            back,
        );
    }
});

void test('La ficha recuerda su origen al ir y volver dentro de la sesión', () => {
    const store = new Map();
    globalThis.sessionStorage = {
        getItem: (key) => store.get(key) ?? null,
        setItem: (key, value) => store.set(key, String(value)),
        removeItem: (key) => store.delete(key),
    };

    // Llega desde Votaciones con filtros…
    const fromPolls = `/meetups/7?back=${encodeURIComponent('/polls?status=open')}`;
    assert.equal(rememberedMeetupBackPath(7, fromPolls), '/polls?status=open');
    // …edita la sesión y vuelve sin el origen en la dirección.
    assert.equal(
        rememberedMeetupBackPath(7, '/meetups/7#asistencia'),
        '/polls?status=open',
    );
    // Otra sesión no hereda ese origen.
    assert.equal(rememberedMeetupBackPath(8, '/meetups/8'), '/meetups');
    // Abierta desde Sesiones, vuelve a Sesiones.
    forgetMeetupOrigin(7);
    assert.equal(rememberedMeetupBackPath(7, '/meetups/7'), '/meetups');
    // Un valor guardado que no sea un destino conocido no se usa.
    store.set('meetup-origin:9', 'https://evil.example');
    assert.equal(rememberedMeetupBackPath(9, '/meetups/9'), '/meetups');

    delete globalThis.sessionStorage;
});
