import test from 'node:test';
import assert from 'node:assert/strict';
import {
    backLabel,
    fromDashboard,
    meetupBackPath,
    resolveMeetupBack,
    withMeetupOrigin,
    forgetMeetupOrigin,
    isDocumentEntry,
    noteAppNavigation,
    playerBackPath,
    playerEditBackPath,
    playerPageWithFullOrigin,
    playerPageWithOrigin,
    MEETUP_ORIGIN_TTL,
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
    assert.equal(backLabel('/group'), 'Volver al grupo');
    assert.equal(backLabel('/groupies'), 'Volver');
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

const memoryStorage = () => {
    const store = new Map();

    return {
        store,
        getItem: (key) => store.get(key) ?? null,
        setItem: (key, value) => store.set(key, String(value)),
        removeItem: (key) => store.delete(key),
    };
};

void test('La ficha recuerda su origen solo al volver desde dentro de la sesión', () => {
    const storage = memoryStorage();
    const resolve = (pageUrl, documentEntry = false, extra = {}) =>
        resolveMeetupBack({
            meetupId: 7,
            userId: 1,
            pageUrl,
            documentEntry,
            storage,
            now: 1_000,
            ...extra,
        });
    const fromPolls = `/meetups/7?back=${encodeURIComponent('/polls?status=open')}`;

    // Llega desde Votaciones con filtros: manda la dirección.
    assert.deepEqual(resolve(fromPolls), {
        path: '/polls?status=open',
        carryInUrl: false,
    });
    // Edita la sesión y vuelve sin el origen: se recupera y se pide ponerlo
    // en la dirección (recargar o atrás/adelante ya no dependen de nada más).
    assert.deepEqual(resolve('/meetups/7#asistencia'), {
        path: '/polls?status=open',
        carryInUrl: true,
    });
    // Otra cuenta en el mismo navegador no lo hereda.
    assert.equal(resolve('/meetups/7', false, { userId: 2 }).path, '/meetups');
    // Otra sesión tampoco.
    assert.equal(
        resolveMeetupBack({
            meetupId: 8,
            userId: 1,
            pageUrl: '/meetups/8',
            documentEntry: false,
            storage,
            now: 1_000,
        }).path,
        '/meetups',
    );

    // Una entrada nueva (dirección escrita, aviso, marcador o recarga sin
    // origen) vuelve a Sesiones y olvida el origen antiguo…
    assert.deepEqual(resolve('/meetups/7', true), {
        path: '/meetups',
        carryInUrl: false,
    });
    // …también para los regresos que vengan después.
    assert.equal(resolve('/meetups/7').path, '/meetups');

    // Un back explícito no válido no recupera un origen anterior válido.
    resolve(fromPolls);
    for (const back of ['https://evil.example', '/admin', '/polls/3']) {
        assert.deepEqual(
            resolve(`/meetups/7?back=${encodeURIComponent(back)}`),
            { path: '/meetups', carryInUrl: false },
            back,
        );
        resolve(fromPolls);
    }
    assert.equal(resolve('/meetups/7?back=%2Fadmin').path, '/meetups');
    assert.equal(resolve('/meetups/7').path, '/meetups');

    // Un origen guardado caduca, y uno manipulado no se usa.
    resolve(fromPolls);
    assert.equal(
        resolve('/meetups/7', false, { now: 1_000 + MEETUP_ORIGIN_TTL }).path,
        '/meetups',
    );
    storage.setItem(
        'meetup-origin:1:7',
        JSON.stringify({ path: 'https://evil.example', at: 1_000 }),
    );
    assert.equal(resolve('/meetups/7').path, '/meetups');
    storage.setItem('meetup-origin:1:7', '{roto');
    assert.equal(resolve('/meetups/7').path, '/meetups');
});

void test('Si el almacenamiento falla, la dirección sigue mandando', () => {
    const broken = {
        getItem: () => {
            throw new Error('lleno');
        },
        setItem: () => {
            throw new Error('lleno');
        },
        removeItem: () => {
            throw new Error('lleno');
        },
    };
    const resolve = (pageUrl, documentEntry = false) =>
        resolveMeetupBack({
            meetupId: 7,
            userId: 1,
            pageUrl,
            documentEntry,
            storage: broken,
            now: 1_000,
        });

    assert.deepEqual(
        resolve(`/meetups/7?back=${encodeURIComponent('/polls?status=open')}`),
        { path: '/polls?status=open', carryInUrl: false },
    );
    assert.deepEqual(resolve('/meetups/7?from=dashboard', true), {
        path: '/dashboard',
        carryInUrl: false,
    });
    assert.equal(resolve('/meetups/7?back=%2Fadmin').path, '/meetups');
    assert.equal(resolve('/meetups/7', true).path, '/meetups');
    assert.equal(resolve('/meetups/7').path, '/meetups');
});

void test('Solo la primera página de la pestaña es una entrada nueva', () => {
    assert.equal(isDocumentEntry(), true);
    noteAppNavigation();
    assert.equal(isDocumentEntry(), false);
});

void test('Abrirla desde Sesiones olvida el origen de esa cuenta', () => {
    const storage = memoryStorage();
    globalThis.sessionStorage = storage;
    const resolve = (pageUrl) =>
        resolveMeetupBack({
            meetupId: 7,
            userId: 1,
            pageUrl,
            documentEntry: false,
            now: 1_000,
        });

    resolve('/meetups/7?from=dashboard');
    assert.equal(resolve('/meetups/7').path, '/dashboard');
    forgetMeetupOrigin(1, 7);
    assert.equal(resolve('/meetups/7').path, '/meetups');

    delete globalThis.sessionStorage;
});

void test('El origen recuperado se pone en la dirección sin perder el ancla', () => {
    assert.equal(
        withMeetupOrigin('/meetups/7#asistencia', '/polls?status=open'),
        '/meetups/7?back=%2Fpolls%3Fstatus%3Dopen#asistencia',
    );
    assert.equal(
        withMeetupOrigin('/meetups/7?from=dashboard&focus=x', '/dashboard'),
        '/meetups/7?focus=x&back=%2Fdashboard',
    );
    assert.equal(
        meetupBackPath(withMeetupOrigin('/meetups/7', '/polls?status=open')),
        '/polls?status=open',
    );
});

void test('Entre jugadores se vuelve a la ficha anterior, con un nivel de origen', () => {
    // Entrada directa o desde el listado: al listado.
    assert.equal(playerBackPath('/players/7', 7), '/players');
    // «Suele jugar con» desde la ficha de 3: vuelve a 3…
    const fromThree = `/players/7?back=${encodeURIComponent('/players/3')}`;
    assert.equal(playerBackPath(fromThree, 7), '/players/3');
    // …y la ficha que se abra desde 7 vuelve a 7 recordando que venía de 3.
    assert.equal(
        playerPageWithOrigin(fromThree, 7),
        '/players/7?back=%2Fplayers%2F3',
    );
    const fromSeven = `/players/9?back=${encodeURIComponent(
        playerPageWithOrigin(fromThree, 7),
    )}`;
    assert.equal(
        playerBackPath(fromSeven, 9),
        '/players/7?back=%2Fplayers%2F3',
    );
    // Solo un nivel: desde 9 ya no se arrastra el 3.
    assert.equal(
        playerPageWithOrigin(fromSeven, 9),
        '/players/9?back=%2Fplayers%2F7',
    );
    assert.equal(playerPageWithOrigin('/players/7', 7), '/players/7');

    // Destinos que no son otra ficha de jugador: al listado.
    for (const back of [
        'https://example.test/players/3',
        '/players/7',
        '/players/3/edit',
        '/players/3?back=https%3A%2F%2Fexample.test',
        '/games/3',
    ]) {
        assert.equal(
            playerBackPath(`/players/7?back=${encodeURIComponent(back)}`, 7),
            '/players',
            back,
        );
    }
});

void test('La edición de un jugador vuelve a su ficha con su origen', () => {
    const page = '/players/7?back=%2Fplayers%2F3';
    assert.equal(
        playerEditBackPath(
            `/players/7/edit?back=${encodeURIComponent(page)}`,
            7,
        ),
        page,
    );
    assert.equal(
        playerEditBackPath('/players/7/edit?back=%2Fplayers%2F7', 7),
        '/players/7',
    );
    // La ficha de otro jugador o nada: al listado.
    assert.equal(
        playerEditBackPath('/players/7/edit?back=%2Fplayers%2F3', 7),
        '/players',
    );
    assert.equal(playerEditBackPath('/players/7/edit', 7), '/players');
    assert.equal(
        backLabel('/players/7?back=%2Fplayers%2F3'),
        'Volver al jugador',
    );
});

void test('Editar y guardar una ficha conserva los dos niveles de vuelta', () => {
    // Jugadores → A(3) → B(7) → C(9), con los enlaces reales de cada ficha.
    const pageA = '/players/3';
    const pageB = `/players/7?back=${encodeURIComponent(playerPageWithOrigin(pageA, 3))}`;
    const pageC = `/players/9?back=${encodeURIComponent(playerPageWithOrigin(pageB, 7))}`;
    assert.equal(playerBackPath(pageC, 9), '/players/7?back=%2Fplayers%2F3');

    // Editar C: cancelar o guardar vuelven a C con todo su origen.
    const edit = `/players/9/edit?back=${encodeURIComponent(
        playerPageWithFullOrigin(pageC, 9),
    )}`;
    const backToC = playerEditBackPath(edit, 9);
    assert.equal(
        backToC,
        `/players/9?back=${encodeURIComponent('/players/7?back=%2Fplayers%2F3')}`,
    );

    // C (también al recargar) → B → A → Jugadores.
    const toB = playerBackPath(backToC, 9);
    assert.equal(toB, '/players/7?back=%2Fplayers%2F3');
    assert.equal(playerBackPath(toB, 7), '/players/3');
    assert.equal(playerBackPath('/players/3', 3), '/players');

    // Saltar de C a otro jugador sigue recortando a un nivel.
    assert.equal(
        playerPageWithOrigin(backToC, 9),
        '/players/9?back=%2Fplayers%2F7',
    );

    // Un origen manipulado en la edición vuelve solo a la propia ficha.
    assert.equal(
        playerEditBackPath(
            `/players/9/edit?back=${encodeURIComponent('/players/9?back=https%3A%2F%2Fevil.test')}`,
            9,
        ),
        '/players/9',
    );
});
