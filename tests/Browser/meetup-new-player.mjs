// Cuenta nueva, sin jugadores: se empieza una sesión, se añaden jugadores
// desde el propio formulario y no se pierde nada de lo escrito. Incluye
// cancelar, un fallo de conexión con reintento sin duplicados, varios
// jugadores seguidos, añadir otro al editar la sesión y dos formularios en
// dos pestañas que añaden jugadores a la vez, con las respuestas cruzadas.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const { email } = JSON.parse(
    execFileSync('php', ['tests/Browser/meetup-new-player-seed.php'], {
        encoding: 'utf8',
    }),
);

const browser = await launch();
const errors = [];

const dialog = (page) => page.getByRole('dialog', { name: 'Añadir jugador' });
const playersPost = (url) => url.pathname === '/players';
const guest = (page, name) => page.getByRole('button', { name, exact: true });
// Un atajo de fecha que nunca es «Hoy»: el sábado (en Madrid) «Sábado» se
// funde con «Hoy» y desaparece, así que ese día se usa «Domingo».
const madridWeekday = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Europe/Madrid',
    weekday: 'short',
}).format(new Date());
const weekendDay = madridWeekday === 'Sat' ? /^Domingo/ : /^Sábado/;
const weekend = (page) => page.getByRole('button', { name: weekendDay });

async function addPlayer(page, opener, name) {
    await page.getByRole('button', { name: opener }).click();
    await dialog(page).getByLabel('Nombre').fill(name);
    await dialog(page).getByRole('button', { name: 'Guardar jugador' }).click();
    await dialog(page).waitFor({ state: 'hidden' });
    assert.equal(await guest(page, name).getAttribute('aria-pressed'), 'true');
}

// Jugadores con ese nombre, del primero al último, y a quiénes invita la sesión.
const check = (meetupPath, name) =>
    JSON.parse(
        execFileSync(
            'php',
            [
                'tests/Browser/meetup-new-player-seed.php',
                'check',
                email,
                meetupPath.split('/').pop(),
                name,
            ],
            { encoding: 'utf8' },
        ),
    );

async function assertDraftKept(page) {
    assert.equal(new URL(page.url()).pathname, '/meetups/create');
    assert.equal(
        await page.getByLabel('Nombre de la sesión').inputValue(),
        'Mi primera sesión',
    );
    assert.equal(await weekend(page).getAttribute('aria-pressed'), 'true');
    assert.equal(
        await page
            .getByRole('checkbox', { name: 'Segunda partida' })
            .isChecked(),
        false,
    );
    assert.equal(
        await page
            .getByRole('textbox', { name: 'Información para tus amigos' })
            .inputValue(),
        'En casa de Olga, a las seis.',
    );
}

await run(browser, errors, async () => {
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(page, email);
    await page.goto('/meetups/create');

    // Lo que se escribe antes de tener jugadores.
    await page.getByLabel('Nombre de la sesión').fill('Mi primera sesión');
    await weekend(page).click();
    await page.getByRole('checkbox', { name: 'Segunda partida' }).uncheck();
    await page.locator('[aria-controls="meetup-more-options"]').click();
    await page
        .getByRole('textbox', { name: 'Información para tus amigos' })
        .fill('En casa de Olga, a las seis.');
    await page.getByText('Todavía no tienes jugadores habituales.').waitFor();

    // Cancelar no guarda nada y la siguiente vez el diálogo sale vacío.
    await page.getByRole('button', { name: 'Añadir jugador' }).click();
    await dialog(page).getByLabel('Nombre').fill('Temporal');
    await dialog(page).getByRole('button', { name: 'Cancelar' }).click();
    await dialog(page).waitFor({ state: 'hidden' });
    await page.getByRole('button', { name: 'Añadir jugador' }).click();
    assert.equal(await dialog(page).getByLabel('Nombre').inputValue(), '');

    // El servidor guarda a Ana, pero la respuesta se pierde: el reintento
    // usa la misma clave y no la duplica.
    let dropped = false;
    await page.route(playersPost, async (route) => {
        if (dropped || route.request().method() !== 'POST') {
            return route.fallback();
        }
        dropped = true;
        await route.fetch();
        await route.abort('internetdisconnected');
    });
    await dialog(page).getByLabel('Nombre').fill('Ana');
    await dialog(page).getByRole('button', { name: 'Guardar jugador' }).click();
    await dialog(page)
        .getByText(/No se ha podido confirmar si se guardó/)
        .waitFor();

    // Mientras tanto, otra pestaña añade a otra Ana.
    const tab = await page.context().newPage();
    await tab.goto('/players/create');
    await tab.getByLabel('Nombre').fill('Ana');
    await tab.getByRole('button', { name: 'Guardar jugador' }).click();
    await tab.waitForURL((url) => url.pathname === '/players');
    await tab.close();

    await dialog(page).getByRole('button', { name: 'Guardar jugador' }).click();
    await dialog(page).waitFor({ state: 'hidden' });
    // El corte provocado deja su aviso en la consola: es el esperado.
    const offline = errors.filter((error) =>
        error.includes('ERR_INTERNET_DISCONNECTED'),
    );
    assert.equal(offline.length, 1);
    errors.splice(errors.indexOf(offline[0]), 1);
    assert.equal(dropped, true);
    // Hay dos Ana y solo una queda invitada: la de este formulario, que
    // se comprueba en la base al crear la sesión.
    await guest(page, 'Ana').nth(1).waitFor();
    assert.equal(await guest(page, 'Ana').count(), 2);
    const pressedAnas = async () =>
        (
            await guest(page, 'Ana').evaluateAll((buttons) =>
                buttons.map((button) => button.getAttribute('aria-pressed')),
            )
        ).filter((pressed) => pressed === 'true').length;
    assert.equal(await pressedAnas(), 1);
    await assertDraftKept(page);

    // Se guarda a Bea y la conexión se corta justo después, antes de recargar
    // la lista: aparece igualmente, en su sitio, y queda invitada.
    let cut = false;
    await page.route(playersPost, async (route) => {
        if (cut || route.request().method() !== 'POST') return route.fallback();
        cut = true;
        const response = await route.fetch();
        await page.context().setOffline(true);
        await route.fulfill({ response });
    });
    await page.getByRole('button', { name: 'Añadir otro jugador' }).click();
    await dialog(page).getByLabel('Nombre').fill('Bea');
    await dialog(page).getByRole('button', { name: 'Guardar jugador' }).click();
    await dialog(page).waitFor({ state: 'hidden' });
    assert.equal(cut, true);
    assert.equal(await guest(page, 'Bea').getAttribute('aria-pressed'), 'true');
    // Por orden de nombre: después de las dos Ana.
    assert.deepEqual(
        await page
            .getByRole('button', { name: /^(Ana|Bea)$/ })
            .allTextContents()
            .then((names) => names.map((name) => name.replace('✓', '').trim())),
        ['Ana', 'Ana', 'Bea'],
    );
    await page.context().setOffline(false);
    await page.unroute(playersPost);
    // La recarga de la lista, que falla sin conexión, deja su aviso: es el
    // esperado.
    for (const error of errors.filter((text) =>
        /ERR_INTERNET_DISCONNECTED|^Network error \(.*\/meetups\/create\)$/.test(
            text,
        ),
    )) {
        errors.splice(errors.indexOf(error), 1);
    }

    // Varios seguidos: cada uno queda invitado.
    await addPlayer(page, 'Añadir otro jugador', 'Carlos');
    await assertDraftKept(page);
    assert.equal(await pressedAnas(), 1);

    // Quitar a Carlos antes de crear: la selección manual se respeta.
    await guest(page, 'Carlos').click();
    await page.getByRole('button', { name: 'Crear sesión' }).click();
    await page.waitForURL(/\/meetups\/\d+$/);
    const meetup = new URL(page.url()).pathname;
    const { players: anas, invited } = check(meetup, 'Ana');
    assert.equal(anas.length, 2);
    assert.equal(invited.includes(anas[0]), true);
    assert.equal(invited.includes(anas[1]), false);
    await page.getByRole('heading', { name: 'Mi primera sesión' }).waitFor();
    const main = page.locator('main');
    for (const name of ['Ana', 'Bea']) {
        await main.getByText(name, { exact: true }).first().waitFor();
    }
    assert.equal(await main.getByText('Carlos', { exact: true }).count(), 0);

    // Desde Editar sesión también se vuelve al mismo formulario.
    await page.goto(`${meetup}/edit`);
    await page
        .getByLabel('Nombre de la sesión')
        .fill('Mi primera sesión (editada)');
    await addPlayer(page, 'Añadir otro jugador', 'Dani');
    assert.equal(new URL(page.url()).pathname, `${meetup}/edit`);
    assert.equal(
        await page.getByLabel('Nombre de la sesión').inputValue(),
        'Mi primera sesión (editada)',
    );
    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await page.waitForURL((url) => url.pathname === meetup);
    await main.getByText('Dani', { exact: true }).first().waitFor();

    // Dos formularios en dos pestañas añaden a la vez a una «Eva» cada uno.
    // La respuesta del primero llega después de que el segundo termine:
    // cada formulario invita a su Eva, nunca a la del otro.
    await page.goto(`${meetup}/edit`);
    const other = await page.context().newPage();
    other.on('pageerror', (error) => errors.push(error.message));
    await other.goto('/meetups/create');
    await other.getByLabel('Nombre de la sesión').fill('Otra sesión');
    await weekend(other).click();

    let serverDone;
    const firstSaved = new Promise((resolve) => (serverDone = resolve));
    let release;
    const released = new Promise((resolve) => (release = resolve));
    await page.route(playersPost, async (route) => {
        if (route.request().method() !== 'POST') return route.fallback();
        const response = await route.fetch();
        serverDone();
        await released;
        await route.fulfill({ response });
    });

    await page.getByRole('button', { name: 'Añadir otro jugador' }).click();
    await dialog(page).getByLabel('Nombre').fill('Eva');
    await dialog(page).getByRole('button', { name: 'Guardar jugador' }).click();
    await firstSaved;

    await other.getByRole('button', { name: 'Añadir otro jugador' }).click();
    await dialog(other).getByLabel('Nombre').fill('Eva');
    await dialog(other)
        .getByRole('button', { name: 'Guardar jugador' })
        .click();
    await dialog(other).waitFor({ state: 'hidden' });
    release();
    await dialog(page).waitFor({ state: 'hidden' });
    await page.unroute(playersPost);

    for (const tab of [page, other]) {
        await guest(tab, 'Eva').nth(1).waitFor();
        const pressed = await guest(tab, 'Eva').evaluateAll((buttons) =>
            buttons.map((button) => button.getAttribute('aria-pressed')),
        );
        assert.deepEqual(pressed.filter((value) => value === 'true').length, 1);
    }

    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await page.waitForURL((url) => url.pathname === meetup);
    await other.getByRole('button', { name: 'Crear sesión' }).click();
    await other.waitForURL(/\/meetups\/\d+$/);
    const otherMeetup = new URL(other.url()).pathname;

    const edited = check(meetup, 'Eva');
    const created = check(otherMeetup, 'Eva');
    assert.equal(edited.players.length, 2);
    assert.equal(edited.invited.includes(edited.players[0]), true);
    assert.equal(edited.invited.includes(edited.players[1]), false);
    assert.equal(created.invited.includes(created.players[1]), true);
    assert.equal(created.invited.includes(created.players[0]), false);
    await other.close();
});

await browser.close();
