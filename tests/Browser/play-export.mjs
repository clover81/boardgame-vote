// «Descargar historial»: desde Partidas jugadas en el móvil se descarga un
// CSV con la cabecera y una fila por jugador y partida. Prepara sus propias
// partidas, así pasa sola o dentro de la batería.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const seeded = JSON.parse(
    execFileSync('php', ['tests/Browser/play-export-seed.php'], {
        encoding: 'utf8',
    }),
);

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
    const rowsOf = (id) => lines.filter((line) => line.startsWith(`${id};`));
    // Competitiva: ganadora, puntos (también el cero) y sin datos de equipo.
    assert.deepEqual(rowsOf(seeded.competitive), [
        `${seeded.competitive};21/12/2026;"Historial competitivo";;;Ana;Sí;12,5;;;`,
        `${seeded.competitive};21/12/2026;"Historial competitivo";;;Bea;No;0;;;`,
    ]);
    // Cooperativa con cero puntos y sin resultado: sin derrotas individuales.
    assert.deepEqual(rowsOf(seeded.cooperative), [
        `${seeded.cooperative};22/12/2026;"Historial cooperativo";;;Ana;;;;0;`,
        `${seeded.cooperative};22/12/2026;"Historial cooperativo";;;Bea;;;;0;`,
    ]);
    // La página sigue ahí: la descarga no navega.
    assert.equal(new URL(page.url()).pathname, '/plays');
    console.log(`Historial descargado (${lines.length - 1} filas)`);
});
