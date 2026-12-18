import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';

const baseURL = process.env.APP_URL;
assert.equal(baseURL, 'http://127.0.0.1:8137');
const browser = await chromium.launch({ channel: 'chrome' });
const errors = [];

async function newPage(permissions = []) {
    const page = await browser.newPage({ baseURL, permissions });
    page.setDefaultTimeout(10000);
    page.on('pageerror', (error) => errors.push(error.message));
    await page.route('**/*', (route) =>
        new URL(route.request().url()).origin === baseURL
            ? route.continue()
            : route.abort(),
    );
    return page;
}

const button = (page, name) =>
    page.getByRole('button', { name, exact: typeof name === 'string' });

async function vote(owner, player, game) {
    await button(owner, 'Copiar enlace de ' + player).click();
    await button(owner, 'Copiado: enlace de ' + player).waitFor();
    const url = await owner.evaluate(() => navigator.clipboard.readText());
    assert.equal(new URL(url).origin, baseURL);
    assert.match(new URL(url).pathname, /^\/vota\/[a-zA-Z0-9]+$/);
    const guest = await newPage();
    await guest.goto(url);
    await button(guest, new RegExp('Mi voto para ' + game)).click();
    await button(guest, /^Confirmar (mi )?voto\b/).click();
    await guest.getByText('¡Voto guardado!', { exact: true }).waitFor();
    await guest.close();
    console.log(player, 'ha votado a', game);
}

async function round(owner, choice) {
    await button(owner, 'Abrir votación').click();
    await vote(owner, 'Ana', 'Azul');
    await vote(owner, 'Bea', choice);
    await owner.reload();
    await button(owner, 'Cerrar votación').click();
    await button(owner.getByRole('dialog'), 'Cerrar votación').click();
}

async function run() {
    const owner = await newPage(['clipboard-read', 'clipboard-write']);
    await owner.goto('/polls/create');
    await owner.locator('#email').fill('clover@example.test');
    await owner.locator('#password').fill(process.env.BROWSER_PASSWORD);
    await owner.locator('button[type="submit"]').click();
    await owner.waitForURL((url) => !url.pathname.startsWith('/login'));
    if (new URL(owner.url()).pathname !== '/polls/create') {
        await owner.goto('/polls/create');
    }
    await owner.locator('#poll-name').fill('Sesión de prueba');
    for (const player of ['Ana', 'Bea']) {
        await button(owner, player).click();
    }
    for (const game of ['Azul', 'Cascadia']) {
        await owner.getByRole('checkbox', { name: new RegExp(game) }).check();
    }
    await owner.locator('#poll-ranking-slots').selectOption('1');
    await button(owner, 'Crear votación').click();
    await owner.waitForURL(/\/polls\/\d+/);
    const original = owner.url();
    await round(owner, 'Cascadia');
    await button(owner, 'Crear votación de desempate').click();
    await owner.waitForURL(
        (url) => url.pathname !== new URL(original).pathname,
    );
    await round(owner, 'Azul');
    await owner
        .getByRole('link', {
            name: 'Volver a la votación original para registrar la partida',
        })
        .click();
    await owner.getByText('Ganador definitivo tras desempate').waitFor();
    await owner
        .getByRole('link', { name: 'Registrar partida', exact: true })
        .click();
    const notes = 'Partida tras desempate';
    await owner.locator('#play-notes').fill(notes);
    await button(owner, 'Registrar partida').click();
    await owner.waitForURL(
        (url) => url.pathname === new URL(original).pathname,
    );
    await owner.goto('/plays');
    const card = owner.getByRole('article');
    await card.getByText('Ver notas de la partida').click();
    assert.equal(await card.count(), 1);
    for (const text of ['Azul', 'Ana', 'Bea', notes]) {
        await card.getByText(text, { exact: true }).waitFor();
    }
    assert.deepEqual(errors, []);
    console.log('Partida de Azul verificada en el historial');
}

try {
    await run();
} catch (error) {
    for (const context of browser.contexts()) {
        for (const page of context.pages()) {
            console.error(
                (await page.locator('body').innerText()).slice(-1400),
            );
        }
    }
    console.error(errors);
    throw error;
} finally {
    await browser.close();
}
