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

async function answer(path, mark, { first = false, reduced = false } = {}) {
    const context = await browser.newContext({
        ...mobile,
        baseURL,
        reducedMotion: reduced ? 'reduce' : 'no-preference',
    });
    const page = await newPage(context, errors);
    await page.goto(path);
    await page.locator('[data-availability-editor]').waitFor();
    await mark(page);
    const save = page.locator('[data-save]');
    await save.click();
    await page.getByRole('status').filter({ hasText: 'Guardado.' }).waitFor();
    assert.match(await save.innerText(), /Guardado/);
    // La primera respuesta se celebra; cambiarla después, no.
    const party = page.locator('[data-celebration]');
    if (first) {
        await party.getByText(/¡Hecho!.*Te avisaremos/).waitFor();
        // Con «reducir movimiento», solo el mensaje: ningún meeple salta.
        assert.equal(await party.locator('.av-hop').count(), reduced ? 0 : 6);
    } else {
        assert.equal(await party.count(), 0);
    }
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
    const anaPage = await answer(
        links.Ana,
        async (guest) => {
            await firstDay(guest).click();
            await guest
                .getByRole('button', { name: 'Todo el horario' })
                .click();
        },
        { first: true },
    );
    // Los invitados solo ven números: ningún otro nombre.
    assert.doesNotMatch(anaPage, /Bea|Carlos/);

    // Bea, de 19:00 a 22:00 con «Otra hora…».
    await answer(
        links.Bea,
        async (guest) => {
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
            await guest
                .getByRole('button', { name: 'Aplicar a 1 día' })
                .click();
        },
        { first: true },
    );

    // Carlos no puede ningún día: respondido, no pendiente.
    await answer(
        links.Carlos,
        async (guest) => {
            await guest.locator('[data-none]').click();
        },
        { first: true, reduced: true },
    );

    // El invitado ve la mejor fecha con siluetas, sin nombres.
    {
        const context = await browser.newContext({ ...mobile, baseURL });
        const guest = await newPage(context, errors);
        await guest.goto(links.Ana);
        const best = guest.locator('[data-best-option]');
        await best.waitFor();
        assert.equal(await best.locator('.av-meeple').count(), 4);
        assert.equal(await best.locator('[title]').count(), 0);
        assert.equal(await best.locator('[data-initial]').count(), 0);
        assert.equal(await best.locator('[data-best-names]').count(), 0);
        assert.doesNotMatch(await best.innerText(), /Bea|Carlos/);
        assert.equal(await best.locator('[data-state="no"]').count(), 1);
        assert.equal(await best.locator('[data-state="pending"]').count(), 1);
        const date = await guest
            .locator('[data-heat-calendar] button[aria-pressed="false"]')
            .first()
            .getAttribute('data-date');
        const otherDay = guest.locator(
            `[data-heat-calendar] button[data-date="${date}"]`,
        );
        const guestDetail = guest.locator('[data-guest-day-detail]');
        const before = await guestDetail.innerText();
        await otherDay.click();
        assert.equal(await otherDay.getAttribute('aria-pressed'), 'true');
        assert.notEqual(await guestDetail.innerText(), before);
        assert.doesNotMatch(await guestDetail.innerText(), /Bea|Carlos|Ana/);
        await guestDetail.locator('[data-aggregate-hours]').waitFor();
        await context.close();
    }

    // El organizador marca la suya en su panel.
    await page.goto(`/availability/${pollId}`);
    await page.locator('[data-pending-self] [data-edit-self]').click();
    await firstDay(page).click();
    await page.getByRole('button', { name: 'Todo el horario' }).click();
    await page.locator('[data-save]').click();
    await page.getByRole('status').filter({ hasText: 'Guardado.' }).waitFor();

    await page.reload();
    const main = await page.locator('main').innerText();
    assert.match(main, /¡Han respondido todos!/);
    assert.match(main, /4\/4/);
    await page
        .getByRole('button', { name: 'Enlace nuevo para Carlos' })
        .click();
    await page
        .getByRole('dialog')
        .getByText(/El enlace anterior de Carlos/)
        .waitFor();
    await page.getByRole('button', { name: 'Volver', exact: true }).click();

    // Las acciones de gestión quedan plegadas tras «Gestionar».
    assert.equal(
        await page.getByRole('button', { name: 'Cerrar respuestas' }).count(),
        0,
    );
    await page.locator('[data-manage]').click();
    await page.getByRole('button', { name: 'Cerrar respuestas' }).waitFor();
    await page.locator('[data-manage]').click();

    // La mejor fecha: meeples con nombre para el organizador, y WhatsApp
    // con números, nunca nombres.
    const best = page.locator('[data-best-option]');
    assert.match(await best.innerText(), /19:00–22:00/);
    assert.ok((await best.locator('.av-meeple[title]').count()) >= 1);
    // En el móvil no hay «title»: iniciales en cada meeple y nombres a la vista.
    const initials = await best.locator('[data-initial]').allInnerTexts();
    assert.equal(initials.length, 4);
    assert.ok(
        initials.every((initial) => /^\p{Lu}\p{Ll}?\p{Lu}?$/u.test(initial)),
    );
    assert.match(
        await best.locator('[data-best-names]').innerText(),
        /Pueden .*Ana/,
    );
    // Sin título repetido bajo «Mejores opciones».
    assert.doesNotMatch(await best.innerText(), /La mejor fecha/i);
    const share = decodeURIComponent(
        (await page.locator('[data-share-best]').getAttribute('href')).replace(
            'https://wa.me/?text=',
            '',
        ),
    );
    assert.match(share, /19:00–22:00\. Podemos \d de 4/);
    assert.doesNotMatch(share, /Ana|Bea|Carlos/);

    // La mini franja de horas bajo los días con gente.
    assert.ok((await page.locator('[data-strip]').count()) >= 1);
    // Cada franja resalta su hora punta.
    assert.ok(
        (await page.locator('[data-strip] [data-peak="true"]').count()) >=
            (await page.locator('[data-strip]').count()),
    );

    // En las otras opciones, tocar los meeples despliega quién es quién.
    const other = page.locator('[data-option]').first();
    if (await other.count()) {
        await other.locator('[data-meeples-toggle]').click();
        await other.getByRole('button', { name: 'Ocultar quién' }).waitFor();
        await other.locator('[data-meeples-toggle]').click();
    }
    assert.match(main, /19:00–22:00/);
    assert.equal(
        await page.locator('[data-guest] [data-state="no"]').count(),
        1,
        'Carlos aparece como «no puede», no como pendiente',
    );

    // Resumen antes de crear la sesión, y la sesión en borrador.
    await page.locator('[data-convert-best]').click();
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
    await page.locator('[data-convert-best]').click();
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
