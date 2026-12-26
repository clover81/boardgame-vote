// Cambio de cuenta entre pestañas: un formulario abierto con una cuenta no
// guarda en la otra, la página se recarga con la cuenta actual y avisa. Lo
// mismo desde una página restaurada con atrás/adelante, y una navegación
// normal se recarga entera en lugar de mezclar cuentas. Y eliminar una
// cuenta con historial se bloquea con un aviso, sin cerrar la sesión.
import assert from 'node:assert/strict';
import {
    baseURL,
    launch,
    login,
    mobile,
    newPage,
    password,
    run,
} from './browser.mjs';

const browser = await launch();
const errors = [];
const owner = 'clover@example.test';
const friend = 'favoritos@example.test';

/** Cuenta con la que se pintó la página en su última carga completa. */
const loadedAccount = (page) =>
    page.evaluate(
        () =>
            JSON.parse(document.querySelector('script[data-page]').textContent)
                .props.auth.user?.email ?? null,
    );

/** Cerrar sesión «en otra pestaña»: comparte las cookies del contexto. */
async function logoutElsewhere(page) {
    const cookies = await page.context().cookies(baseURL);
    const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');
    const response = await page.request.post('/logout', {
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf.value) },
        maxRedirects: 0,
    });
    assert.equal(response.status(), 302);
}

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const tab = await newPage(context, errors);
    const other = await newPage(context, errors);
    const conflicts = [];
    tab.on('response', (response) => {
        if (response.status() === 409) {
            const url = new URL(response.url());
            conflicts.push(`${response.request().method()} ${url.pathname}`);
        }
    });

    // 1. Formulario abierto con la cuenta del organizador.
    await login(tab, owner);
    await tab.goto('/players/create');
    await tab.locator('main input').first().fill('Pestaña antigua');

    // 2. En otra pestaña se sale y se entra con la cuenta del amigo.
    await logoutElsewhere(other);
    await login(other, friend);

    // 3. Guardar en la primera: no se guarda, se recarga y se avisa.
    await Promise.all([
        tab.waitForEvent('load'),
        tab.getByRole('button', { name: 'Guardar jugador' }).click(),
    ]);
    await tab.getByText('Has cambiado de cuenta en otra pestaña').waitFor();
    assert.equal(new URL(tab.url()).pathname, '/players/create');
    assert.equal(await loadedAccount(tab), friend);
    assert.deepEqual(conflicts, ['POST /players']);

    // Ninguna de las dos cuentas tiene el jugador.
    await tab.goto('/players');
    assert.equal(await tab.getByText('Pestaña antigua').count(), 0);

    // 4. Con la misma cuenta, navegar y guardar no provoca conflictos.
    await tab.getByRole('link', { name: 'Añadir jugador' }).first().click();
    await tab.waitForURL('**/players/create');
    await tab.getByRole('link', { name: '← Volver a jugadores' }).click();
    await tab.waitForURL('**/players');
    assert.deepEqual(conflicts, ['POST /players']);

    // 5. Adelante (igual con atrás): el historial guarda la ficha pintada
    // para el amigo. Con el organizador ya dentro en la otra pestaña, enviar
    // desde esa página restaurada tampoco guarda.
    await logoutElsewhere(other);
    await login(other, owner);
    await tab.goForward();
    await tab.waitForURL('**/players/create');
    await tab.locator('main input').first().fill('Desde el historial');
    await Promise.all([
        tab.waitForEvent('load'),
        tab.getByRole('button', { name: 'Guardar jugador' }).click(),
    ]);
    await tab.getByText('Has cambiado de cuenta en otra pestaña').waitFor();
    assert.equal(await loadedAccount(tab), owner);

    // 6. Ya con la cuenta correcta, guardar funciona.
    await tab.locator('main input').first().fill('Pestaña al día');
    await tab.getByRole('button', { name: 'Guardar jugador' }).click();
    await tab.waitForURL('**/players');
    await tab.getByText('Pestaña al día').first().waitFor();
    assert.equal(await tab.getByText('Desde el historial').count(), 0);

    // 7. Navegar con otra cuenta en otra pestaña recarga la página entera,
    // sin aviso, en lugar de pintar datos de otra cuenta en esta.
    await logoutElsewhere(other);
    await login(other, friend);
    await Promise.all([
        tab.waitForEvent('load'),
        tab.getByRole('link', { name: 'Partidas', exact: true }).click(),
    ]);
    assert.equal(new URL(tab.url()).pathname, '/plays');
    assert.equal(await loadedAccount(tab), friend);
    assert.deepEqual(conflicts, [
        'POST /players',
        'POST /players',
        'GET /plays',
    ]);

    // 8. Eliminar una cuenta con historial: no se borra, se explica qué se
    // perdería y la sesión sigue abierta.
    await logoutElsewhere(other);
    await login(tab, owner);
    await tab.goto('/settings/profile');
    await tab.getByText('Otras opciones').click();
    await tab.locator('[data-test="delete-user-button"]').click();
    await tab.locator('#password').fill(password);
    await tab.locator('[data-test="confirm-delete-user-button"]').click();
    const blocked = tab.locator('[data-test="delete-user-blocked"]');
    await blocked.waitFor();
    assert.match(
        await blocked.innerText(),
        /^Por ahora no se puede eliminar una cuenta con historial.*Tu cuenta sigue intacta y con la sesión abierta\.$/s,
    );
    if (process.env.BROWSER_SHOTS) {
        await tab.screenshot({
            path: `${process.env.BROWSER_SHOTS}/eliminar-cuenta.png`,
        });
    }
    await tab.keyboard.press('Escape');
    await tab.goto('/players');
    assert.equal(new URL(tab.url()).pathname, '/players');
    assert.equal(await loadedAccount(tab), owner);

    // Chrome apunta cada 409 en la consola; son los conflictos esperados.
    const expected = errors.filter((error) => error.includes('409 (Conflict)'));
    assert.equal(expected.length, conflicts.length);
    errors.splice(
        0,
        errors.length,
        ...errors.filter((error) => !expected.includes(error)),
    );
});
