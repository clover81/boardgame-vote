// «Estado de la app»: solo el administrador lo ve en su menú del móvil. En
// las pruebas no corren las tareas programadas, así que sale el aviso de
// que están paradas, y «Volver a comprobar» recarga los datos.
import assert from 'node:assert/strict';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const friend = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(friend, 'favoritos@example.test');
    await friend.goto('/plays');
    await friend.getByRole('button', { name: 'Más', exact: true }).click();
    await friend.locator('[data-test="sidebar-menu-button"]').click();
    await friend.getByRole('menuitem', { name: 'Ajustes' }).waitFor();
    assert.equal(
        await friend
            .getByRole('menuitem', { name: 'Estado de la app' })
            .count(),
        0,
        'quien no administra no ve la entrada',
    );
    console.log('Quien no administra no ve «Estado de la app»');

    const admin = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(admin, 'clover@example.test');
    await admin.goto('/plays');
    await admin.getByRole('button', { name: 'Más', exact: true }).click();
    await admin.locator('[data-test="sidebar-menu-button"]').click();
    await admin.getByRole('menuitem', { name: 'Estado de la app' }).click();
    await admin.waitForURL((url) => url.pathname === '/settings/estado');

    const scheduler = admin.locator('[data-status-check="scheduler"]');
    await scheduler.waitFor();
    assert.equal(await scheduler.getAttribute('data-state'), 'error');
    await scheduler.getByText('Sin señal todavía').waitFor();
    assert.equal(
        await admin.locator('[data-status-check]').count(),
        6,
        'seis comprobaciones',
    );

    const checkedAt = admin.getByText('Comprobado el', { exact: false });
    await checkedAt.waitFor();
    const reload = admin.waitForResponse(
        (response) =>
            response.url().includes('/settings/estado') &&
            response.request().headers()['x-inertia-partial-data'] === 'status',
    );
    await admin.getByRole('button', { name: 'Volver a comprobar' }).click();
    assert.equal((await reload).status(), 200);
    console.log('El administrador ve el estado y lo vuelve a comprobar');
    if (process.env.SHOT) {
        await admin.screenshot({ path: process.env.SHOT, fullPage: true });
    }
});
