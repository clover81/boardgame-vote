// Sin conexión: un envío avisa de que no se ha podido confirmar el guardado
// (nunca de que no se ha guardado) y no se reenvía solo; los formularios
// con su propio aviso no reciben otro; navegar avisa de que no se ha podido
// abrir la página; y en páginas sin avisos flotantes (acceso) sale la franja.
import assert from 'node:assert/strict';
import {
    baseURL,
    launch,
    login,
    mobile,
    newPage,
    password,
    run,
    seed,
} from './browser.mjs';

const browser = await launch();
const errors = [];
const SAVE =
    'No hemos podido confirmar el guardado. Comprueba tu conexión antes de volver a intentarlo.';
const PAGE =
    'No se ha podido abrir la página. Comprueba tu conexión e inténtalo de nuevo.';
const SERVER =
    'No hemos podido contactar con el servidor. Comprueba tu conexión e inténtalo de nuevo.';

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    const posts = [];
    page.on('request', (request) => {
        if (request.method() !== 'GET')
            posts.push(new URL(request.url()).pathname);
    });

    await login(page, 'clover@example.test');

    // 1. Envío sin conexión: un único aviso, prudente, y sin reenvío.
    await page.goto('/players/create');
    await page.locator('main input').first().fill('Sin conexión');
    await context.setOffline(true);
    posts.length = 0;
    await page.getByRole('button', { name: 'Guardar jugador' }).click();
    await page.getByText(SAVE).waitFor();
    assert.equal(await page.getByText(SAVE).count(), 1);
    assert.equal(await page.getByText(/No se ha guardado/).count(), 0);
    assert.equal(new URL(page.url()).pathname, '/players/create');
    await context.setOffline(false);
    await page.waitForTimeout(1500);
    assert.deepEqual(posts, ['/players']);

    // 2. Un formulario con su propio aviso no recibe el común.
    await page.goto(`/games/${seed.game}/edit`);
    await context.setOffline(true);
    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await page
        .getByText('Comprueba tu conexión. Antes de volver a intentarlo')
        .waitFor();
    await page.waitForTimeout(500);
    assert.equal(await page.getByText(SAVE).count(), 0);

    // 3. Navegar sin conexión: se queda en la página y avisa.
    await page.getByRole('link', { name: 'Partidas', exact: true }).click();
    await page.getByText(PAGE).waitFor();
    assert.match(new URL(page.url()).pathname, /\/games\/\d+\/edit$/);
    await context.setOffline(false);

    // 4. Acceso (sin avisos flotantes): franja propia, que se puede cerrar.
    await page.context().clearCookies();
    await page.goto('/login');
    await page.locator('#email').fill('clover@example.test');
    await page.locator('#password').fill(password);
    await context.setOffline(true);
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    const banner = page.getByRole('alert').filter({ hasText: SERVER });
    await banner.waitFor();
    await banner.getByRole('button', { name: 'Cerrar' }).click();
    await banner.waitFor({ state: 'detached' });
    await context.setOffline(false);

    // Chrome apunta en la consola cada petición sin conexión; son esperadas.
    const offline = errors.filter((error) =>
        error.includes('ERR_INTERNET_DISCONNECTED'),
    );
    errors.splice(
        0,
        errors.length,
        ...errors.filter((error) => !offline.includes(error)),
    );
    assert.ok(offline.length >= 1);
});
