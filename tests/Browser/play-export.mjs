// «Descargar historial»: desde Partidas jugadas en el móvil se descarga un
// CSV con la cabecera y una fila por jugador y partida.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL, acceptDownloads: true }),
        errors,
    );
    await login(page, 'clover@example.test');
    await page.goto('/plays');

    const button = page.getByRole('link', { name: 'Descargar historial' });
    await button.waitFor();
    if (process.env.SHOT) {
        await page.screenshot({ path: process.env.SHOT });
    }

    const [download] = await Promise.all([
        page.waitForEvent('download'),
        button.click(),
    ]);
    assert.match(
        download.suggestedFilename(),
        /^clover-partidas-\d{4}-\d{2}-\d{2}\.csv$/,
    );

    const csv = await readFile(await download.path(), 'utf8');
    const lines = csv
        .replace(/^\uFEFF/, '')
        .trim()
        .split(/\r?\n/);
    assert.equal(
        lines[0],
        'Partida;Fecha;Juego;Expansión;Sesión;Jugador;Ganó;Puntuación;"Resultado del equipo";"Puntuación del equipo";Notas',
    );
    assert.ok(lines.length > 1, 'con las partidas registradas');
    // La página sigue ahí: la descarga no navega.
    assert.equal(new URL(page.url()).pathname, '/plays');
    console.log(`Historial descargado (${lines.length - 1} filas)`);
});
