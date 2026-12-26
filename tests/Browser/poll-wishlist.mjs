// Coincidencias de «Me apetece jugar» al preparar una votación: cuántos
// participantes con lista compartida tienen cada juego, orden por
// interesados y nada nuevo cuando no hay listas compartidas.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

execFileSync('php', ['tests/Browser/poll-wishlist-seed.php'], {
    encoding: 'utf8',
});

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(page, 'clover@example.test');
    await page.goto('/polls/create');

    const player = (name) =>
        page.getByRole('button', { name: new RegExp(`^\\s*${name}`) });
    const card = (name) =>
        page.getByRole('article').filter({
            has: page.getByRole('checkbox', { name: new RegExp(name) }),
        });
    const chip = (name) => card(name).locator('[data-wishlist-interest]');
    const hint = page.locator('[data-wishlist-hint]');
    const cardNames = () =>
        page
            .getByRole('article')
            .evaluateAll((cards) =>
                cards.map((el) =>
                    ['Azul', 'Cascadia', 'Dixit', 'Zendo'].find((name) =>
                        el.textContent?.includes(name),
                    ),
                ),
            );
    const otherToggle = page.getByRole('button', {
        name: /otros juegos/i,
    });
    const waitChip = (name, text) =>
        page.waitForFunction(
            ([name, text]) =>
                [...document.querySelectorAll('article')].some(
                    (el) =>
                        el.textContent?.includes(name) &&
                        el
                            .querySelector('[data-wishlist-interest]')
                            ?.textContent?.replace(/\s+/g, ' ')
                            .includes(text),
                ),
            [name, text],
        );

    // Ana y Bea comparten su lista; Amigo del catálogo no.
    for (const name of ['Ana', 'Bea', 'Amigo del catálogo']) {
        await player(name).click();
    }
    await hint.waitFor();
    assert.match(
        await hint.innerText(),
        /2 juegos están en las listas «Me apetece jugar» de este grupo: las que comparten 2 participantes/,
    );
    // Con 3 jugadores, Dixit es ideal y las coincidencias están en
    // «Otros compatibles», plegado.
    assert.equal(await otherToggle.getAttribute('aria-expanded'), 'false');
    assert.equal(await chip('Azul').count(), 0);

    // Ordenar por interesados despliega «Otros compatibles», que sigue aparte.
    await hint.getByRole('button', { name: 'Ordenar por interesados' }).click();
    assert.equal(await otherToggle.getAttribute('aria-expanded'), 'true');
    assert.equal(
        await page.locator('#poll-filter-sort').inputValue(),
        'wishlist',
    );
    await chip('Azul').waitFor();
    assert.match(await chip('Azul').innerText(), /2 de 2 listas/);
    assert.match(await chip('Cascadia').innerText(), /1 de 2 listas/);
    assert.deepEqual(await cardNames(), ['Dixit', 'Azul', 'Cascadia', 'Zendo']);
    // La lista privada no cuenta ni se revela.
    assert.equal(await chip('Dixit').count(), 0);
    assert.equal(await chip('Zendo').count(), 0);
    // Las propuestas de la sesión son otra cosa y ningún juego se marca solo.
    assert.equal(await page.getByText('Propuesto por').count(), 0);
    assert.equal(
        await page.locator('article input[type="checkbox"]:checked').count(),
        0,
    );
    console.log('Coincidencias compatibles, orden y otros desplegados');

    // El organizador marcado con «¿Eres tú?» suma su lista al participar.
    // Mientras llega la consulta nueva, las cifras anteriores no se ven.
    await page.route('**/polls/wishlist-matches*', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 600));
        await route.continue();
    });
    await player('Organizador').click();
    await hint.getByText('Actualizando coincidencias…').waitFor();
    assert.equal(await page.locator('[data-wishlist-interest]').count(), 0);
    assert.equal(
        await page.locator('#poll-filter-sort').inputValue(),
        'wishlist',
    );
    await waitChip('Cascadia', '2 de 3 listas');
    await page.unroute('**/polls/wishlist-matches*');
    // Su lista cuenta aunque no la comparta, y los textos lo dicen.
    assert.match(
        await hint.innerText(),
        /la tuya y las que comparten 2 participantes/,
    );
    assert.match(
        await chip('Cascadia').getAttribute('title'),
        /2 de 3 listas «Me apetece jugar» \(la tuya y las que comparten 2 participantes\)/,
    );
    assert.match(await chip('Azul').innerText(), /2 de 3 listas/);
    assert.equal(
        await page.locator('#poll-filter-sort').inputValue(),
        'wishlist',
    );
    await player('Organizador').click();
    await waitChip('Cascadia', '1 de 2 listas');
    console.log('La lista del organizador cuenta solo si participa');

    // Cambiar participantes: sin Ana, Azul queda con 1 y Cascadia sin nadie.
    await player('Ana').click();
    await waitChip('Azul', '1 de 1 lista');
    assert.equal(await chip('Cascadia').count(), 0);

    // Sin nadie que comparta: todo como antes y el orden vuelve a nombre.
    await player('Bea').click();
    await player('Invitada de prueba').click();
    await hint.waitFor({ state: 'detached' });
    assert.equal(await page.locator('[data-wishlist-interest]').count(), 0);
    await page.waitForFunction(
        () => document.querySelector('#poll-filter-sort')?.value === 'name',
    );
    assert.equal(
        await page
            .locator('#poll-filter-sort option[value="wishlist"]')
            .count(),
        0,
    );
    console.log('Cambiar participantes actualiza y, sin listas, nada cambia');
});
