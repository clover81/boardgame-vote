import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

export const baseURL = process.env.APP_URL;
// Las claves de acceso exigen un dominio: con una IP el navegador las rechaza.
assert.equal(baseURL, 'http://localhost:8137');

/** Datos que deja la siembra: enlaces de invitado, ids y contraseña. */
export const seed = JSON.parse(readFileSync(process.env.BROWSER_SEED, 'utf8'));
export const password = process.env.BROWSER_PASSWORD;

/** En CI, Chrome; en local, el binario que indique BROWSER_EXECUTABLE. */
export function launch() {
    return chromium.launch(
        process.env.BROWSER_EXECUTABLE
            ? { executablePath: process.env.BROWSER_EXECUTABLE }
            : { channel: 'chrome' },
    );
}

/** Móvil Android de gama media, donde se usa sobre todo la app. */
export const mobile = {
    viewport: { width: 360, height: 780 },
    isMobile: true,
    hasTouch: true,
    locale: 'es-ES',
    timezoneId: 'Europe/Madrid',
    reducedMotion: 'reduce',
};

/**
 * Página que solo habla con la app y apunta errores de JavaScript, de
 * consola y respuestas del servidor con fallo.
 */
export async function newPage(context, errors) {
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.type() === 'error') {
            errors.push(message.text());
        }
    });
    page.on('response', (response) => {
        if (response.status() >= 500) {
            errors.push(`${response.status()} ${response.url()}`);
        }
    });
    await page.route('**/*', (route) =>
        new URL(route.request().url()).origin === baseURL
            ? route.continue()
            : route.abort(),
    );
    return page;
}

export async function login(page, email) {
    await page.goto('/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await page
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'));
}

/** Ejecuta la prueba y, si falla, muestra el final de cada página abierta. */
export async function run(browser, errors, test) {
    try {
        await test();
        assert.deepEqual(errors, []);
    } catch (error) {
        for (const context of browser.contexts()) {
            for (const page of context.pages()) {
                console.error(page.url());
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
}
