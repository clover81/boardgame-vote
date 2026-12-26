import test from 'node:test';
import assert from 'node:assert/strict';
import {
    catalogExternalUrl,
    catalogFilterChips,
    catalogGameModes,
    catalogResultsCount,
    catalogResultsHeading,
    catalogSearchIndex,
    catalogSearchTerms,
    catalogTutorialUrl,
    filterCatalogGames,
    parseCatalogFilters,
    searchCatalogGames,
    sortCatalogGames,
} from '../../resources/js/lib/catalog-filters.ts';

const game = (id, name, extra = {}) => ({
    id,
    name,
    min_playtime: null,
    max_playtime: null,
    complexity: null,
    game_mode: null,
    game_modes: [],
    max_players: 4,
    short_description: null,
    ideal_player_counts: [],
    collections: [],
    ...extra,
});

const games = [
    game(1, 'Azul', {
        max_playtime: 45,
        complexity: '1.80',
        ideal_player_counts: [2, 3],
        collections: [{ id: 1, name: 'Casa' }],
        game_modes: ['competitive'],
        short_description: 'Decora el palacio real.',
    }),
    game(2, 'Pandemic', {
        max_playtime: 60,
        complexity: '2.40',
        ideal_player_counts: [4],
        collections: [{ id: 2, name: 'Club' }],
        game_mode: 'cooperative',
    }),
    game(3, 'Root', { complexity: '3.70', ideal_player_counts: [4] }),
    game(4, 'Ébano', { max_players: 1, max_playtime: 20 }),
];
const names = (list) => list.map((item) => item.name);
const none = {
    playerCount: '',
    collectionId: '',
    durationLimit: '',
    difficulty: '',
    selectedGameMode: '',
};

await test('Sin modalidad guardada, solitario o sin clasificar', () => {
    assert.deepEqual(catalogGameModes(games[0]), ['competitive']);
    assert.deepEqual(catalogGameModes(games[1]), ['cooperative']);
    assert.deepEqual(catalogGameModes(games[2]), ['unclassified']);
    assert.deepEqual(catalogGameModes(games[3]), ['solo']);
});

await test('Sin filtros devuelve la misma lista', () => {
    assert.equal(filterCatalogGames(games, none), games);
});

await test('Filtra por jugadores, colección, duración, dificultad y tipo', () => {
    const only = (filters) =>
        names(filterCatalogGames(games, { ...none, ...filters }));

    assert.deepEqual(only({ playerCount: 4 }), ['Pandemic', 'Root']);
    assert.deepEqual(only({ collectionId: 2 }), ['Pandemic']);
    assert.deepEqual(only({ durationLimit: 45 }), ['Azul', 'Ébano']);
    assert.deepEqual(only({ difficulty: 'light' }), ['Azul']);
    assert.deepEqual(only({ difficulty: 'medium' }), ['Pandemic']);
    assert.deepEqual(only({ difficulty: 'heavy' }), ['Root']);
    assert.deepEqual(only({ selectedGameMode: 'solo' }), ['Ébano']);
});

await test('Busca en el título y al inicio de las palabras del resumen', () => {
    const index = catalogSearchIndex(games);
    const find = (text) =>
        names(searchCatalogGames(games, catalogSearchTerms(text), index));

    assert.deepEqual(find(''), names(games));
    assert.deepEqual(find('pala'), ['Azul']);
    assert.deepEqual(find('alacio'), []);
    assert.deepEqual(find('ebano'), ['Ébano']);
    assert.deepEqual(find('an'), ['Pandemic', 'Ébano']);
});

await test('Si algún título coincide, no se mezclan juegos que solo lo nombran en el resumen', () => {
    const list = [
        game(1, 'El Señor de los Anillos: El destino de la Comunidad'),
        game(2, 'La Comunidad del Anillo'),
        game(3, 'Alquimistas', {
            short_description: 'Deduce la fórmula y comunica tus hallazgos.',
        }),
        game(4, 'Rolling Ranch', {
            short_description: 'Rellena la hoja con un dado común a todos.',
        }),
        game(5, 'Dixit', {
            short_description: 'Cuenta historias con imágenes.',
        }),
    ];
    const index = catalogSearchIndex(list);
    const find = (text) =>
        names(searchCatalogGames(list, catalogSearchTerms(text), index));

    // Un título empieza por lo buscado: solo ese.
    assert.deepEqual(find('La comu'), ['La Comunidad del Anillo']);
    // Ninguno empieza, pero hay títulos con todas las palabras: solo títulos.
    assert.deepEqual(find('comunidad anillo'), [
        'El Señor de los Anillos: El destino de la Comunidad',
        'La Comunidad del Anillo',
    ]);
    // Ningún título coincide: también el resumen.
    assert.deepEqual(find('formula hallazgos'), ['Alquimistas']);
    assert.deepEqual(find('dado comun'), ['Rolling Ranch']);
    assert.deepEqual(find('historias'), ['Dixit']);
});

await test('Ordena por relevancia, nombre, duración y dificultad', () => {
    const index = catalogSearchIndex(games);
    const sort = (by, text = '') =>
        names(sortCatalogGames(games, by, catalogSearchTerms(text), index));

    assert.deepEqual(sort('name'), ['Azul', 'Ébano', 'Pandemic', 'Root']);
    assert.deepEqual(sort('name_desc'), ['Root', 'Pandemic', 'Ébano', 'Azul']);
    assert.deepEqual(sort('duration_asc'), [
        'Ébano',
        'Azul',
        'Pandemic',
        'Root',
    ]);
    assert.deepEqual(sort('duration_desc'), [
        'Pandemic',
        'Azul',
        'Ébano',
        'Root',
    ]);
    assert.deepEqual(sort('difficulty_asc'), [
        'Azul',
        'Pandemic',
        'Root',
        'Ébano',
    ]);
    assert.deepEqual(sort('difficulty_desc'), [
        'Root',
        'Pandemic',
        'Azul',
        'Ébano',
    ]);
    // «Root» empieza por el término y va antes que los que solo lo contienen.
    assert.deepEqual(sort('name', 'ro'), ['Root', 'Azul', 'Ébano', 'Pandemic']);
});

await test('Describe los filtros aplicados', () => {
    const chips = catalogFilterChips(
        {
            search: '  azul ',
            playerCount: 1,
            collectionId: 2,
            durationLimit: 60,
            difficulty: 'heavy',
            selectedGameMode: 'semi_cooperative',
        },
        [{ id: 2, name: 'Club' }],
    );

    assert.deepEqual(
        chips.map((chip) => chip.label),
        [
            'Buscar: azul',
            'Ideal: 1 jugador',
            'Colección: Club',
            'Hasta 60 min',
            'Dificultad: Exigente',
            'Semicooperativo',
        ],
    );
    assert.deepEqual(catalogFilterChips({ ...none, search: '  ' }, []), []);
});

await test('Solo restaura filtros con valores existentes', () => {
    const options = {
        playerOptions: [2, 3, 4],
        collections: [{ id: 2, name: 'Club' }],
        gameModes: ['cooperative'],
    };

    assert.deepEqual(
        parseCatalogFilters(
            {
                search: 'az',
                playerCount: '3',
                collectionId: '2',
                durationLimit: '90',
                difficulty: 'medium',
                selectedGameMode: 'cooperative',
                sortBy: 'duration_desc',
            },
            options,
        ),
        {
            search: 'az',
            playerCount: 3,
            collectionId: 2,
            durationLimit: 90,
            difficulty: 'medium',
            selectedGameMode: 'cooperative',
            sortBy: 'duration_desc',
        },
    );
    assert.deepEqual(
        parseCatalogFilters(
            {
                search: 3,
                playerCount: '99',
                collectionId: '7',
                durationLimit: '45',
                difficulty: 'x',
                selectedGameMode: 'solo',
                sortBy: 'evil',
            },
            options,
        ),
        { ...none, search: '', sortBy: 'name' },
    );
});

await test('Solo enlaza direcciones http y https', () => {
    assert.equal(
        catalogExternalUrl('https://bgg.example/x'),
        'https://bgg.example/x',
    );
    assert.equal(catalogExternalUrl('javascript:alert(1)'), undefined);
    assert.equal(catalogExternalUrl('no es una url'), undefined);
    assert.equal(catalogExternalUrl(null), undefined);
    assert.equal(
        catalogTutorialUrl({
            name: 'Azul',
            youtube_url: 'https://yt.example/v',
        }),
        'https://yt.example/v',
    );
    assert.equal(
        catalogTutorialUrl({ name: 'Azul', youtube_url: 'ftp://x' }),
        'https://www.youtube.com/results?search_query=tutorial%20juego%20de%20mesa%20Azul%20espa%C3%B1ol',
    );
});

await test('cabecera y contador según la vista del catálogo', () => {
    assert.equal(catalogResultsHeading(false, false), 'Todos los juegos');
    assert.equal(catalogResultsHeading(false, true), 'Resultados filtrados');
    assert.equal(catalogResultsHeading(true, false), 'Me apetece jugar');
    assert.equal(
        catalogResultsHeading(true, true),
        'Me apetece jugar, filtrados',
    );

    const count = (visible, wishlistOnly, saved = 3) =>
        catalogResultsCount({ visible, total: 12, saved, wishlistOnly });
    assert.equal(count(12, false), '12 de 12 juegos');
    assert.equal(count(3, true), '3 juegos en tu lista');
    assert.equal(count(1, true, 1), '1 juego en tu lista');
    assert.equal(count(1, true), '1 de 3 en tu lista');
    assert.equal(count(0, true), '0 de 3 en tu lista');
});
