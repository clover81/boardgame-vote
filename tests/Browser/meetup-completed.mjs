// Sesiones pasadas: el listado y la ficha dicen lo mismo, «Completada» solo
// con todos los turnos jugados (sin votación, basta con una partida), y el
// paso «Partida» de una sesión a medias no lleva tick ni se anuncia como
// completada, ni al organizador ni al invitado.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const ids = JSON.parse(
    execFileSync('php', ['tests/Browser/meetup-completed-seed.php'], {
        encoding: 'utf8',
    }),
);

const browser = await launch();
const errors = [];

const card = (page, name) =>
    page.getByRole('link').filter({ hasText: name }).first();
const playStep = (page) =>
    page
        .getByRole('navigation', { name: 'Fases de la sesión' })
        .locator('[data-step-status]')
        .last();

async function assertPlayStep(page, status, label) {
    const step = playStep(page);
    assert.equal(await step.getAttribute('data-step-status'), status);
    assert.equal(await step.getAttribute('aria-label'), label);
    // El tick (lucide «check») solo cuando la sesión está completada.
    assert.equal(
        await step.locator('svg.lucide-check').count(),
        status === 'done' ? 1 : 0,
    );
}

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    await login(page, ids.email);

    await page.goto('/meetups');
    const listed = {
        'Sesión completada': ['Completada', '2 partidas registradas'],
        'Sesión a medias': [
            'Registro incompleto',
            '1 partida registrada · 1 de 2 turnos',
        ],
        'Sesión sin votación': ['Completada', '1 partida registrada'],
    };
    for (const [name, [label, plays]] of Object.entries(listed)) {
        const text = await card(page, name).innerText();
        assert.match(text, new RegExp(label), name);
        assert.match(text, new RegExp(plays.replace('·', '.')), name);
    }

    // Ficha completada: cabecera, resumen y tick.
    await page.goto(`/meetups/${ids.done}`);
    await page.getByRole('heading', { name: 'Resumen de la sesión' }).waitFor();
    assert.match(await page.locator('main').innerText(), /Completada/);
    await assertPlayStep(page, 'done', 'Partida: completada');

    // Ficha a medias: lo mismo que el listado, sin tick ni «completada».
    await page.goto(`/meetups/${ids.half}`);
    await page.getByRole('heading', { name: 'Siguiente paso' }).waitFor();
    const half = await page.locator('main').innerText();
    assert.match(half, /Registro incompleto/);
    assert.doesNotMatch(half, /Sesión completada/);
    await assertPlayStep(
        page,
        'partial',
        'Partida: registrada en parte, falta algún turno',
    );

    // Sin votación, una partida de dos previstas: completada.
    await page.goto(`/meetups/${ids.free}`);
    await page.getByRole('heading', { name: 'Resumen de la sesión' }).waitFor();
    await assertPlayStep(page, 'done', 'Partida: completada');

    // El invitado ve lo mismo en su enlace personal.
    const guest = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await guest.goto(ids.halfGuest);
    await assertPlayStep(
        guest,
        'partial',
        'Partida: registrada en parte, falta algún turno',
    );
    await guest.goto(ids.doneGuest);
    await assertPlayStep(guest, 'done', 'Partida: completada');
});
