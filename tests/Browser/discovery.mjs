import assert from 'node:assert/strict';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    await login(page, 'clover@example.test');
    await page.getByRole('button', { name: 'Más', exact: true }).click();
    await page
        .getByRole('link', { name: 'Descubrir juegos', exact: true })
        .click();
    await page
        .getByRole('heading', { name: 'BGG Óptimo', exact: true })
        .waitFor();
    assert.equal(
        await page
            .getByRole('heading', { name: 'BGG Recomendado', exact: true })
            .count(),
        0,
    );

    // Los filtros van plegados tras un resumen de lo aplicado.
    await page.getByText(/^7 jugadores · Óptimos · /).waitFor();
    await page.getByRole('button', { name: /^Filtros/ }).click();
    await page
        .getByRole('button', { name: 'Recomendados', exact: true })
        .click();
    await page.getByText(/^7 jugadores · Recomendados · /).waitFor();
    await page
        .getByRole('heading', { name: 'BGG Recomendado', exact: true })
        .waitFor();
    await page
        .getByRole('button', { name: 'Guardar BGG Óptimo en futuras compras' })
        .click();
    await page
        .getByRole('button', { name: 'Editar futura compra de BGG Óptimo' })
        .waitFor();
    await page.getByRole('link', { name: /^Futuras compras/ }).click();
    await page.waitForURL((url) => url.searchParams.get('tab') === 'saved');
    await page
        .getByRole('heading', { name: 'BGG Óptimo', exact: true })
        .waitFor();
    await page
        .getByRole('button', { name: 'Editar futura compra de BGG Óptimo' })
        .click();
    await page.getByLabel('Notas personales').fill('Para jugar a siete');
    await page.getByLabel('Precio objetivo (€)').fill('49.90');
    await page.getByRole('button', { name: 'Guardar', exact: true }).click();
    await page.getByLabel('Notas personales').waitFor({ state: 'hidden' });
    await page.reload();
    await page
        .getByRole('button', { name: 'Editar futura compra de BGG Óptimo' })
        .click();
    assert.equal(
        await page.getByLabel('Notas personales').inputValue(),
        'Para jugar a siete',
    );
    await page
        .getByRole('button', { name: 'Quitar de futuras compras' })
        .click();
    await page.getByText('No hay compras que coincidan').waitFor();
    assert.equal(new URL(page.url()).searchParams.get('tab'), 'saved');

    const guest = await browser.newContext({ ...mobile, baseURL });
    const friend = await newPage(guest, errors);
    await login(friend, 'favoritos@example.test');
    await friend.getByRole('button', { name: 'Más', exact: true }).click();
    assert.equal(
        await friend
            .getByRole('link', { name: 'Descubrir juegos', exact: true })
            .count(),
        0,
    );
    // Consultar con el cliente HTTP evita que el 403 esperado genere un error de consola.
    assert.equal((await guest.request.get('/discover')).status(), 403);
});
