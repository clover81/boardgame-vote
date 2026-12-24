// Fundido al cambiar de pantalla: solo al navegar, nunca al filtrar ni con
// «reducir movimiento». También, lo plegable: el calendario del invitado en
// un botón y «Más opciones» al crear una sesión.
import assert from 'node:assert/strict';
import {
    baseURL,
    launch,
    login,
    mobile,
    newPage,
    run,
    seed,
} from './browser.mjs';

const browser = await launch();
const errors = [];

// Cuenta las transiciones que pide la app sin cambiar cómo se hacen.
const countTransitions = () => {
    window.__transitions = 0;
    const original = document.startViewTransition.bind(document);
    document.startViewTransition = (callback) => {
        window.__transitions++;
        return original(callback);
    };
};
const transitions = (page) => page.evaluate(() => window.__transitions);
const tab = (page, name) =>
    page
        .getByRole('navigation', { name: 'Navegación principal' })
        .getByRole('link', { name, exact: true });

await run(browser, errors, async () => {
    const moving = await browser.newContext({
        ...mobile,
        reducedMotion: 'no-preference',
        baseURL,
    });
    const page = await newPage(moving, errors);
    await login(page, 'clover@example.test');
    await page.goto('/dashboard');
    await page.waitForLoadState('networkidle');
    await page.evaluate(countTransitions);

    await tab(page, 'Colección').click();
    await page.waitForURL(/\/games/);
    await page.locator('#game-search').waitFor();
    assert.equal(await transitions(page), 1);

    // Buscar recarga solo la lista: sin fundido.
    await page.locator('#game-search').fill('zz');
    await page.waitForURL(/q=zz/);
    await page.waitForLoadState('networkidle');
    assert.equal(await transitions(page), 1);

    const still = await browser.newContext({ ...mobile, baseURL });
    const calm = await newPage(still, errors);
    await login(calm, 'clover@example.test');
    await calm.goto('/dashboard');
    await calm.waitForLoadState('networkidle');
    await calm.evaluate(countTransitions);
    await tab(calm, 'Partidas').click();
    await calm.waitForURL(/\/plays/);
    await calm.getByRole('heading', { level: 1 }).waitFor();
    assert.equal(await transitions(calm), 0);

    const guest = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await guest.goto(seed.guestLinks.Ana);
    const google = guest.getByRole('link', {
        name: 'Añadir a Google Calendar',
    });
    const others = guest.getByRole('link', {
        name: 'Descargar para otros calendarios',
    });
    await guest.getByRole('button', { name: 'Añadir al calendario' }).click();
    await google.waitFor();
    assert.equal(await others.isVisible(), true);
    await guest.getByRole('button', { name: 'Añadir al calendario' }).click();
    await google.waitFor({ state: 'hidden' });

    // «Más opciones» de una sesión nueva: plegado y con los campos dentro.
    await calm.goto('/meetups/create');
    const info = calm.getByRole('textbox', {
        name: 'Información para tus amigos',
    });
    assert.equal(await info.isVisible(), false);
    await calm.getByRole('button', { name: /Más opciones/ }).click();
    await info.waitFor();
    assert.equal(
        await calm
            .getByLabel('Avisarme cuando respondan (en el móvil o por correo)')
            .isChecked(),
        true,
    );
});
