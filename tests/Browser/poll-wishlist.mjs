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
    const firstCardNames = async () =>
        page
            .getByRole('article')
            .evaluateAll((cards) =>
                cards.map((el) =>
                    el
                        .querySelector('input[type="checkbox"]')
                        ?.closest('label')
                        ?.textContent?.trim(),
                ),
            );

    // Ana y Bea comparten su lista; Amigo del catálogo no.
    for (const name of ['Ana', 'Bea', 'Amigo del catálogo']) {
        await player(name).click();
    }
    await hint.waitFor();
    assert.match(
        await hint.innerText(),
        /2 juegos están en las listas «Me apetece jugar» que comparten 2 participantes/,
    );
    await chip('Azul').waitFor();
    assert.match(await chip('Azul').innerText(), /2 de 2 listas/);
    assert.match(await chip('Cascadia').innerText(), /1 de 2 listas/);
    // La lista privada no cuenta ni se revela.
    assert.equal(await chip('Dixit').count(), 0);
    assert.equal(await chip('Zendo').count(), 0);
    // Las propuestas de la sesión son otra cosa y ningún juego se marca solo.
    assert.equal(await page.getByText('Propuesto por').count(), 0);
    assert.equal(
        await page.locator('article input[type="checkbox"]:checked').count(),
        0,
    );
    console.log('Coincidencias: solo listas compartidas, sin marcar nada');

    // Ordenar por interesados.
    await hint.getByRole('button', { name: 'Ordenar por interesados' }).click();
    const ordered = await firstCardNames();
    assert.ok(
        ordered[0].includes('Azul') && ordered[1].includes('Cascadia'),
        ordered.join(' | '),
    );
    assert.equal(
        await page.locator('#poll-filter-sort').inputValue(),
        'wishlist',
    );
    console.log('Orden por interesados');

    // Cambiar participantes: sin Ana, Azul queda con 1 y Cascadia sin nadie.
    await player('Ana').click();
    await page.waitForFunction(() =>
        [...document.querySelectorAll('[data-wishlist-interest]')].some((el) =>
            /1 de 1 lista/.test(el.textContent ?? ''),
        ),
    );
    assert.match(await chip('Azul').innerText(), /1 de 1 lista/);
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
