// Cuenta recién creada, sin colecciones: Nueva votación ofrece añadir el
// primer juego, el formulario avisa de que se creará «Mi colección» y al
// guardarlo se crea. Lo mismo al añadir un juego que ya está en el catálogo.
// Prepara sus propias cuentas, así pasa sola o dentro de la batería.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const seeded = JSON.parse(
    execFileSync('php', ['tests/Browser/first-collection-seed.php'], {
        encoding: 'utf8',
    }),
);

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    // Primer juego escrito a mano, llegando desde Nueva votación.
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(page, seeded.manual);
    await page.goto('/polls/create');

    const noGames = page.locator('[data-poll-no-games]');
    await noGames.getByText('Todavía no tienes juegos para votar.').waitFor();
    await page
        .locator('[data-poll-few-players]')
        .getByText('Todavía no tienes jugadores habituales.')
        .waitFor();
    assert.equal(
        await page.locator('[data-poll-few-players] a').getAttribute('href'),
        '/players/create',
    );
    await noGames.getByRole('link', { name: 'Añadir el primer juego' }).click();
    await page.waitForURL('**/games/create');

    await page
        .locator('[data-first-collection]')
        .getByText('Lo guardaremos en «Mi colección»')
        .waitFor();
    await page.getByLabel('Nombre', { exact: true }).fill('Mi primer juego');
    await page.getByRole('button', { name: 'Guardar juego' }).click();
    await page.waitForURL((url) => url.pathname === '/games');
    await page.getByText('Juego añadido correctamente.').waitFor();
    await page.getByText('Mi primer juego').first().waitFor();

    // El segundo juego ya usa la colección creada, marcada de serie.
    await page.goto('/games/create');
    const collection = page.getByRole('checkbox', { name: /Mi colección/ });
    await collection.waitFor({ state: 'attached' });
    assert.equal(await collection.isChecked(), true);
    assert.equal(await page.locator('[data-first-collection]').count(), 0);

    await page.goto('/polls/create');
    await page.getByText('Elige las colecciones').waitFor();
    assert.equal(await page.locator('[data-poll-no-games]').count(), 0);
    await page.context().close();

    // Juego de BGG que ya está en el catálogo de otra cuenta.
    const other = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(other, seeded.catalog);
    const { id, name, bggId } = seeded.catalogGame;
    // BGG no es accesible desde las pruebas: solo se simula su respuesta.
    await other.route(`**/games/import/bgg?url=${bggId}`, (route) =>
        route.fulfill({
            json: {
                game: { bgg_id: bggId, name },
                existing_game: {
                    id,
                    name,
                    image_url: null,
                    bgg_id: bggId,
                    collection_ids: [],
                    collections: [],
                },
            },
        }),
    );
    await other.goto('/games/create');
    await other.getByPlaceholder('URL o ID de BGG').fill(String(bggId));
    await other.getByRole('button', { name: 'Importar' }).click();
    await other.getByText('✓ YA ESTÁ EN EL CATÁLOGO').waitFor();
    await other
        .locator('[data-first-collection]')
        .getByText(/la crearemos al añadir el juego/)
        .waitFor();
    assert.equal(
        await other
            .getByText('ya está incluido en todas tus colecciones')
            .count(),
        0,
    );
    // Un doble toque solo envía una vez.
    const attachPosts = [];
    other.on('request', (request) => {
        if (
            request.method() === 'POST' &&
            request.url().includes('/collections/attach')
        ) {
            attachPosts.push(request.url());
        }
    });
    await other
        .getByRole('button', { name: 'Añadir a «Mi colección»' })
        .dblclick();
    await other.waitForURL((url) => url.pathname === `/games/${id}`);
    await other.getByText('Juego añadido a «Mi colección».').waitFor();
    assert.equal(attachPosts.length, 1);
});

await browser.close();
