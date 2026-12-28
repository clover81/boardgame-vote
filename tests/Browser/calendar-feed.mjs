// «Sesiones en tu calendario»: desde Sesiones se crea el enlace personal,
// se ofrece Google Calendar y webcal, y el enlace sirve el calendario con
// las sesiones; al cambiarlo, el anterior deja de funcionar.
import assert from 'node:assert/strict';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    await login(page, 'clover@example.test');
    await page.goto('/meetups');
    await page.locator('[data-calendar-feed-link]').click();
    await page.waitForURL((url) => url.pathname === '/settings/calendario');

    const panel = page.locator('[data-calendar-feed]');
    assert.equal(await panel.getAttribute('data-active'), 'false');
    await page
        .getByRole('button', { name: 'Crear mi enlace de calendario' })
        .click();
    await page.locator('[data-calendar-feed][data-active="true"]').waitFor();

    const google = page.getByRole('link', { name: 'Añadir a Google Calendar' });
    const googleHref = await google.getAttribute('href');
    assert.match(
        googleHref ?? '',
        /^https:\/\/calendar\.google\.com\/calendar\/r\?cid=webcal%3A%2F%2F/,
    );
    const webcal = await page
        .getByRole('link', { name: 'iPhone, Mac u Outlook' })
        .getAttribute('href');
    assert.match(
        webcal ?? '',
        /^webcal:\/\/.+\/calendario\/[A-Za-z0-9]{40}\.ics$/,
    );

    const feed = webcal.replace(/^webcal:\/\//, 'http://');
    const response = await context.request.get(feed);
    assert.equal(response.status(), 200);
    assert.match(response.headers()['content-type'], /^text\/calendar/);
    assert.match(await response.text(), /^BEGIN:VCALENDAR/);
    console.log('Enlace creado desde Sesiones y calendario servido');
    if (process.env.SHOT) {
        await page.screenshot({ path: process.env.SHOT, fullPage: true });
    }

    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: 'Cambiar el enlace' }).click();
    await page.waitForFunction(
        (old) =>
            document
                .querySelector('a[href^="webcal://"]')
                ?.getAttribute('href') !== old,
        webcal,
    );
    assert.equal((await context.request.get(feed)).status(), 404);
    console.log('Al cambiarlo, el anterior deja de funcionar');
});
