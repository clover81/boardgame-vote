// Puntuaciones opcionales al registrar y editar una partida: plegadas por
// defecto, admiten coma, cero y negativos, no pasan de un juego a otro, se
// quitan con el participante y vuelven al juego original al editar.
import assert from 'node:assert/strict';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(page, 'clover@example.test');
    await page.goto('/plays/create?back=%2Fplays');

    const gameCard = (name) =>
        page
            .locator('label')
            .filter({ hasText: name })
            .filter({ has: page.locator('input[data-game-id]') })
            .first();
    const participant = (name) =>
        page
            .locator('label')
            .filter({ has: page.locator('input[type="checkbox"]') })
            .filter({ hasText: new RegExp(`^\\s*${name}\\s*✓?\\s*$`) })
            .first();
    const scores = page.locator('[data-play-scores]');
    const toggle = scores.getByRole('button', { name: /Puntuación/ });
    const scoreOf = (name) => scores.getByLabel(name, { exact: true });

    await gameCard('Azul').click();
    for (const name of ['Ana', 'Bea']) await participant(name).click();

    // Plegadas: registrar sin puntos sigue igual.
    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
    await scoreOf('Ana').fill('42,5');
    await scoreOf('Bea').fill('3');
    await scores
        .getByRole('button', { name: 'Cambiar el signo de los puntos de Bea' })
        .click();
    assert.equal(await scoreOf('Bea').inputValue(), '-3');
    await toggle.getByText('2 de 2 con puntos').waitFor();

    // Un valor no válido se señala y no se envía.
    await scoreOf('Ana').fill('1,234');
    await scores
        .getByText('Escribe un número con hasta 2 decimales.')
        .waitFor();
    await page.getByRole('button', { name: 'Registrar partida' }).click();
    await page.waitForFunction(() =>
        document.activeElement?.matches('[aria-invalid="true"]'),
    );
    assert.match(page.url(), /\/plays\/create/);
    console.log('Puntos con coma, signo y aviso de valor no válido');

    // Cambiar de juego limpia los puntos.
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await gameCard('Cascadia').click();
    await toggle.getByText('Sin puntuaciones').waitFor();
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await gameCard('Azul').click();
    await toggle.getByText('Sin puntuaciones').waitFor();

    // Quitar a un participante quita su puntuación.
    await toggle.click();
    await scoreOf('Ana').fill('0');
    await scoreOf('Bea').fill('7');
    await participant('Bea').click();
    await participant('Bea').click();
    assert.equal(await scoreOf('Bea').inputValue(), '');
    assert.equal(await scoreOf('Ana').inputValue(), '0');
    console.log('Cambio de juego y participante quitado limpian sus puntos');

    // Se guarda: el cero se ve; Bea, sin puntos, no muestra nada.
    await page.getByRole('button', { name: 'Registrar partida' }).click();
    await page.waitForURL((url) => url.pathname === '/plays');
    const card = page.locator('article').filter({ hasText: 'Azul' }).first();
    await card.waitFor();
    assert.equal(await card.locator('[data-play-score]').count(), 1);
    assert.match(
        await card.locator('[data-play-score]').innerText(),
        /^0\s*puntos$/,
    );
    console.log('Historial: el cero se muestra y sin puntos no hay nada');

    // Editar: vienen abiertas; cambiar de juego las vacía y volver al
    // original las recupera.
    const edit = await card.locator('a[href$="/edit"]').getAttribute('href');
    await page.goto(edit);
    await page.waitForSelector('[data-play-scores]');
    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(await scoreOf('Ana').inputValue(), '0');
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await page
        .locator('label')
        .filter({ has: page.locator('input[type="radio"][data-game-id]') })
        .filter({ hasText: 'Cascadia' })
        .first()
        .click();
    await toggle.getByText('Sin puntuaciones').waitFor();
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await page
        .locator('label')
        .filter({ has: page.locator('input[type="radio"][data-game-id]') })
        .filter({ hasText: 'Azul' })
        .first()
        .click();
    await toggle.getByText('1 de 2 con puntos').waitFor();
    assert.equal(await scoreOf('Ana').inputValue(), '0');
    await scoreOf('Ana').fill('-12,25');
    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await page.waitForURL((url) => url.pathname === '/plays');
    await page
        .locator('article')
        .filter({ hasText: 'Azul' })
        .first()
        .locator('[data-play-score]')
        .getByText('-12,25')
        .waitFor();
    console.log('Edición: vuelve al juego original con sus puntos y guarda');
});
