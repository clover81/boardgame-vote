// «Avisar de un problema»: desde el menú del móvil, el aviso lleva la
// página desde la que se abrió; el administrador lo ve en Ajustes y lo
// marca como resuelto.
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
    await friend.getByRole('button', { name: 'Más' }).click();
    await friend.locator('[data-test="sidebar-menu-button"]').click();
    await friend
        .getByRole('menuitem', { name: 'Avisar de un problema' })
        .click();
    await friend.waitForURL(
        (url) =>
            url.pathname === '/settings/problema' &&
            url.searchParams.get('desde') === '/plays',
    );
    await friend.getByText('/plays', { exact: true }).waitFor();
    const send = friend.getByRole('button', { name: 'Enviar aviso' });
    assert.equal(await send.isDisabled(), true, 'vacío no se envía');
    const message = 'Al filtrar por juego no aparece nada';
    await friend.getByLabel('¿Qué ha pasado?').fill(message);
    await send.click();
    await friend.getByRole('status').getByText('Recibido').waitFor();
    assert.equal(await friend.getByLabel('¿Qué ha pasado?').inputValue(), '');
    // Quien no administra no ve la lista de avisos.
    assert.equal(await friend.locator('[data-problem-reports]').count(), 0);
    console.log('Aviso enviado desde el menú, con la página de origen');

    const admin = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(admin, 'clover@example.test');
    await admin.goto('/settings/problema');
    const report = admin
        .locator('[data-problem-report]')
        .filter({ hasText: message });
    await report.waitFor();
    assert.equal(await report.getAttribute('data-resolved'), 'false');
    await report.getByRole('link', { name: '/plays' }).waitFor();
    await report.getByRole('button', { name: 'Marcar como resuelto' }).click();
    await report
        .getByRole('button', { name: 'Marcar como pendiente' })
        .waitFor();
    assert.equal(await report.getAttribute('data-resolved'), 'true');
    await admin
        .locator('[data-problem-reports]')
        .getByText('No hay avisos pendientes.')
        .waitFor();
    await admin.screenshot({
        path: process.env.SHOT ?? '/dev/null',
        fullPage: true,
    });
    console.log('El administrador lo ve y lo marca como resuelto');
});
