import test from 'node:test';
import assert from 'node:assert/strict';
import {
    bggCompletedSyncText,
    bggImportErrorItems,
    bggPanelNeedsAttention,
    bggPreviewDoneText,
    bggSyncErrorText,
    bggSyncLocalTime,
    collectionSyncInProgress,
    explainBggError,
    explainBggItemError,
    minutesUntil,
} from '../../resources/js/lib/bgg-sync.ts';

const collection = (fields = {}) => ({
    id: 1,
    name: 'BGG',
    bgg_username: 'u',
    bgg_sync_status: 'idle',
    bgg_sync_report: null,
    ...fields,
});

await test('una colección sincroniza mientras está en cola o en curso', () => {
    assert.equal(
        collectionSyncInProgress(collection({ bgg_sync_status: 'pending' })),
        true,
    );
    assert.equal(
        collectionSyncInProgress(collection({ bgg_sync_status: 'running' })),
        true,
    );
    assert.equal(
        collectionSyncInProgress(collection({ bgg_sync_status: 'completed' })),
        false,
    );
});

await test('explica los errores generales de BGG', () => {
    assert.equal(explainBggError(''), '');
    assert.match(
        explainBggError('Error BGG HTTP 429.'),
        /esperar unos 15 minutos/,
    );
    assert.match(
        explainBggError('BGG respondió HTTP 202'),
        /todavía está preparando/,
    );
    assert.match(explainBggError('HTTP 403'), /rechazado la autorización/);
    assert.match(
        explainBggError('cURL timed out'),
        /No se ha podido completar la conexión/,
    );
    assert.match(
        explainBggError('Error importando juegos BGG: 12'),
        /importación se ha interrumpido/,
    );
    assert.equal(explainBggError('Otro mensaje'), 'Otro mensaje');
});

await test('explica los errores de cada elemento', () => {
    assert.equal(
        explainBggItemError(undefined),
        'No se ha especificado el motivo.',
    );
    assert.match(
        explainBggItemError('HTTP 503 Service Unavailable'),
        /error temporal del servidor/,
    );
    assert.match(
        explainBggItemError('HTTP 429 Too Many Requests'),
        /limitado temporalmente/,
    );
    assert.equal(
        explainBggItemError('El juego no tiene nombre'),
        'El juego no tiene nombre',
    );
    assert.match(explainBggItemError('raro'), /revisar los registros/);
});

await test('solo una importación fallida lista sus errores, con su categoría', () => {
    const report = {
        games_errors: [{ bgg_id: 1, error: 'x' }],
        expansions_errors: [{ bgg_id: 2, error: 'y' }],
    };
    assert.deepEqual(bggImportErrorItems(undefined), []);
    assert.deepEqual(
        bggImportErrorItems(
            collection({
                bgg_sync_status: 'completed',
                bgg_sync_report: report,
            }),
        ),
        [],
    );
    assert.deepEqual(
        bggImportErrorItems(
            collection({ bgg_sync_status: 'failed', bgg_sync_report: report }),
        ).map((item) => `${item.category}:${item.bgg_id}`),
        ['Juego:1', 'Expansión:2'],
    );
});

await test('con errores por elemento, el error de importación remite al detalle', () => {
    const message = 'Error importando juegos BGG: 12';
    assert.match(bggSyncErrorText(message, 2), /Consulta el detalle/);
    assert.match(
        bggSyncErrorText(message, 0),
        /importación se ha interrumpido/,
    );
    assert.match(
        bggSyncErrorText('Error importando juegos BGG: HTTP 429', 2),
        /15 minutos/,
    );
});

await test('los minutos de espera se redondean hacia arriba y no son negativos', () => {
    const now = 1_000_000_000;
    assert.equal(minutesUntil(null, now), 0);
    assert.equal(minutesUntil(now / 1000 + 61, now), 2);
    assert.equal(minutesUntil(now / 1000 - 10, now), 0);
});

await test('la última sincronización se muestra en hora local', () => {
    assert.equal(bggSyncLocalTime(null), null);
    assert.equal(bggSyncLocalTime('no es fecha'), null);
    assert.equal(typeof bggSyncLocalTime('2026-12-01 18:30:00'), 'string');
});

await test('el panel se abre solo si hay algo que atender', () => {
    assert.equal(bggPanelNeedsAttention('idle'), false);
    assert.equal(bggPanelNeedsAttention('completed'), false);
    assert.equal(bggPanelNeedsAttention('completed', 0, 1), true);
    assert.equal(bggPanelNeedsAttention('running'), true);
    assert.equal(bggPanelNeedsAttention('failed'), true);
    assert.equal(bggPanelNeedsAttention(undefined), false);
});

await test('textos al terminar una consulta o una sincronización', () => {
    assert.match(bggPreviewDoneText(true, '10:00:00'), /caché/);
    assert.match(bggPreviewDoneText(false, '10:00:00'), /obtenidos de BGG/);
    assert.equal(
        bggPreviewDoneText(undefined, '10:00:00'),
        'Consulta completada a las 10:00:00.',
    );
    assert.match(bggCompletedSyncText(2), /2 expansiones pendientes/);
    assert.match(bggCompletedSyncText(0), /No se ha retirado ningún elemento/);
});
