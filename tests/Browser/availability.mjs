// «Buscar fecha entre todos», de principio a fin en un móvil: el
// organizador crea la consulta desde Sesiones, tres invitados responden
// cada uno en su navegador (puede, otra hora, ninguno), el organizador
// marca la suya, ve la mejor opción y la convierte en una sesión en
// borrador, sin que los invitados vean nombres ajenos. Si alguien cambia
// con el resumen abierto, no se crea nada hasta revisarlo de nuevo.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const seedScript = 'tests/Browser/availability-seed.php';
const ids = JSON.parse(execFileSync('php', [seedScript], { encoding: 'utf8' }));

const browser = await launch();
const errors = [];

async function answer(path, mark) {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    await page.goto(path);
    await page.locator('[data-availability-editor]').waitFor();
    await mark(page);
    const save = page.locator('[data-save]');
    await save.click();
    await page.getByRole('status').filter({ hasText: 'Guardado.' }).waitFor();
    assert.match(await save.innerText(), /Guardado/);
    const text = await page.locator('body').innerText();
    await context.close();
    return text;
}

const firstDay = (page) =>
    page.locator('button[data-day]:not([disabled])').first();

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    await login(page, ids.email);

    // Desde el formulario de sesión: alternativa visible y sin barra
    // de guardado que tape campos mientras faltan invitados.
    await page.goto('/meetups/create');
    assert.equal(
        await page
            .locator('[data-meetup-submit]')
            .evaluate((element) => getComputedStyle(element).position),
        'static',
    );
    await page.locator('[data-availability-create]').click();
    await page.waitForURL('**/availability/create');
    const sessionsTab = page.locator('.app-bottom-nav a[href="/meetups"]');
    assert.equal(await sessionsTab.getAttribute('aria-current'), 'page');
    assert.equal(
        await page
            .locator('.app-bottom-nav button')
            .getAttribute('data-active'),
        null,
    );

    // Desde Sesiones, el botón secundario bajo «Nueva sesión de juegos».
    await page.goto('/meetups');
    await page.locator('[data-availability-create]').first().click();
    await page.waitForURL('**/availability/create');

    await page.getByLabel('Nombre').fill('Sábado de juegos');
    await page.getByRole('button', { name: 'Mes siguiente' }).click();
    await page.getByRole('button', { name: /^Viernes y sábados de/ }).click();
    await page.getByRole('button', { name: /^Tarde y noche/ }).click();
    await page.getByRole('button', { name: 'Seleccionar todos' }).click();
    await page
        .getByRole('button', { name: /^Crear y compartir con 3 personas/ })
        .click();
    await page.waitForURL(/\/availability\/\d+$/);
    assert.equal(await sessionsTab.getAttribute('aria-current'), 'page');
    const pollId = Number(new URL(page.url()).pathname.split('/').pop());

    // En Inicio, con su sello propio, distinta de las sesiones con fecha.
    await page.goto('/dashboard');
    const card = page.locator(`[data-organizing-poll="${pollId}"]`);
    await card.waitFor();
    assert.match(await card.innerText(), /Falta la tuya/i);
    assert.match(await card.innerText(), /0 de 4 han respondido/);

    const links = JSON.parse(
        execFileSync('php', [seedScript, 'links', String(pollId)], {
            encoding: 'utf8',
        }),
    );

    // Ana puede todo el horario del primer día.
    const anaPage = await answer(links.Ana, async (guest) => {
        await firstDay(guest).click();
        await guest.getByRole('button', { name: 'Todo el horario' }).click();
    });
    // Los invitados solo ven números: ningún otro nombre.
    assert.doesNotMatch(anaPage, /Bea|Carlos/);

    // Bea, de 19:00 a 22:00 con «Otra hora…».
    await answer(links.Bea, async (guest) => {
        await firstDay(guest).click();
        await guest.getByRole('button', { name: 'Otra hora…' }).click();
        await guest
            .locator('[data-availability-editor]')
            .getByRole('combobox', { name: 'Desde' })
            .selectOption('19:00');
        await guest
            .locator('[data-availability-editor]')
            .getByRole('combobox', { name: 'Hasta' })
            .selectOption('22:00');
        await guest.getByRole('button', { name: 'Aplicar a 1 día' }).click();
    });

    // Carlos no puede ningún día: respondido, no pendiente.
    await answer(links.Carlos, async (guest) => {
        await guest.locator('[data-none]').click();
    });

    // El organizador marca la suya en su panel.
    await page.goto(`/availability/${pollId}`);
    await page.locator('[data-edit-self]').click();
    await firstDay(page).click();
    await page.getByRole('button', { name: 'Todo el horario' }).click();
    await page.locator('[data-save]').click();
    await page.getByRole('status').filter({ hasText: 'Guardado.' }).waitFor();

    await page.reload();
    const main = await page.locator('main').innerText();
    assert.match(main, /4 de 4 han respondido/);
    assert.match(main, /19:00–22:00/);
    assert.equal(
        await page.locator('[data-guest] [data-state="no"]').count(),
        1,
        'Carlos aparece como «no puede», no como pendiente',
    );

    // Resumen antes de crear la sesión, y la sesión en borrador.
    await page
        .getByRole('link', { name: 'Crear sesión con esta opción' })
        .first()
        .click();
    await page.waitForURL(/\/convert/);
    const summary = await page.locator('main').innerText();
    assert.match(summary, /19:00/);
    assert.match(summary, /Podían/i);

    // Con el resumen abierto, Bea cambia: ya no puede ningún día. Crear con
    // lo revisado no debe colar otra opción: vuelve a la consulta y avisa.
    await answer(links.Bea, async (guest) => {
        await guest.locator('[data-none]').click();
    });
    await page.locator('[data-convert]').click();
    await page.waitForURL(new RegExp(`/availability/${pollId}$`));
    await page
        .getByText(/La disponibilidad ha cambiado/)
        .first()
        .waitFor();

    // Con lo actual, sí.
    await page
        .getByRole('link', { name: 'Crear sesión con esta opción' })
        .first()
        .click();
    await page.waitForURL(/\/convert/);
    await page.locator('[data-convert]').click();
    await page.waitForURL(/\/meetups\/\d+$/);
    await page.locator('[data-from-availability]').waitFor();

    // Ya no está pendiente en Inicio.
    await page.goto('/dashboard');
    assert.equal(
        await page.locator(`[data-organizing-poll="${pollId}"]`).count(),
        0,
    );

    // Y desde Sesiones se llega a su historial.
    await page.goto('/meetups');
    await page.locator('[data-availability-all]').first().click();
    await page.waitForURL(/\/availability$/);
    assert.equal(await sessionsTab.getAttribute('aria-current'), 'page');
    await page
        .locator(`[data-history-poll="${pollId}"][data-status="converted"]`)
        .waitFor();

    await context.close();
});

await browser.close();
