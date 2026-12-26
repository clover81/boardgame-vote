// Catálogos con muchos juegos (300): las fichas se pintan por tramos, pero
// al terminar están todas; volver de una ficha deja la lista en el mismo
// punto; la búsqueda sigue funcionando; y el fondo del menú lateral y el
// hueco de la barra inferior (antes con :has()) se mantienen.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

execFileSync('php', ['tests/Browser/catalog-perf-seed.php', '300'], {
    stdio: 'inherit',
});

const browser = await launch();
const errors = [];

// Todas las fichas pintadas y ningún hueco pendiente.
const complete = (page, selector, count) =>
    page.waitForFunction(
        ([selector, count]) =>
            document.querySelectorAll(selector).length === count &&
            !document.querySelector(
                '[aria-hidden="true"].min-h-40, [aria-hidden="true"].min-h-96',
            ),
        [selector, count],
        { timeout: 30000 },
    );

// Abre la ficha 200, vuelve atrás y comprueba que sigue en el mismo sitio
// de la pantalla.
async function backToSamePlace(page, linkPrefix, showUrl) {
    const link = page.locator(`[id^=${linkPrefix}]`).nth(200);
    const id = await link.getAttribute('id');
    await link.scrollIntoViewIfNeeded();
    await page.waitForTimeout(500);
    const top = await link.evaluate((el) => el.getBoundingClientRect().top);
    await link.click();
    await page.waitForURL(showUrl);
    await page.goBack();
    await page.waitForFunction((id) => {
        const box = document.getElementById(id)?.getBoundingClientRect();
        return box && box.top > 0 && box.bottom < innerHeight;
    }, id);
    await page.waitForTimeout(800);
    const after = await page.evaluate(
        (id) => document.getElementById(id).getBoundingClientRect().top,
        id,
    );
    assert.ok(
        Math.abs(after - top) <= 1,
        `${id}: estaba a ${top}px y vuelve a ${after}px`,
    );
}

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    await login(page, 'catalogo300@example.test');

    // Mis juegos: la primera ficha enseguida, todas al terminar.
    await page.goto('/games');
    await page.locator('#games-results article').first().waitFor();
    await complete(page, '#games-results article', 300);
    // Los huecos y las fichas por pintar no se anuncian al lector.
    assert.equal(
        await page.locator('#games-results > :not(article)').count(),
        0,
    );
    // Hueco de la barra inferior (antes html:has(.app-bottom-nav)).
    assert.equal(
        await page.evaluate(() =>
            getComputedStyle(document.documentElement)
                .getPropertyValue('--bottom-nav-offset')
                .trim(),
        ),
        'calc(4rem + 0px)',
    );
    await backToSamePlace(page, 'private-game-card-link-', /\/games\/\d+/);
    await complete(page, '#games-results article', 300);

    // La búsqueda filtra y la lista vuelve entera al borrarla.
    await page.locator('#game-search').fill('Azul');
    await page.waitForFunction(
        () => document.querySelectorAll('#games-results article').length < 300,
    );
    const found = page.locator('#games-results article');
    // textContent: las fichas lejos de la pantalla no están maquetadas.
    for (const name of await found.locator('h2').allTextContents()) {
        assert.match(name, /Azul/);
    }
    // Al borrarla, las fichas que se habían quitado vuelven por tramos, no
    // todas en la misma tarea (con 900 juegos, segundos con el móvil
    // bloqueado).
    await page.evaluate(() => {
        window.__mounts = [];
        new MutationObserver(() =>
            window.__mounts.push(
                document.querySelectorAll('#games-results article').length,
            ),
        ).observe(document.getElementById('games-results'), {
            childList: true,
        });
    });
    await page.locator('#game-search').fill('');
    await complete(page, '#games-results article', 300);
    const mounts = await page.evaluate(() => window.__mounts);
    assert.ok(
        mounts.filter((count) => count > 0)[0] < 100,
        `fichas al primer pintado: ${mounts.slice(0, 5)}`,
    );

    // Al saltar a mitad de la lista mientras se pinta (barra de
    // desplazamiento, tecla Fin), las fichas a la vista salen antes que las
    // anteriores: no se queda mirando huecos vacíos.
    const cdp = await context.newCDPSession(page);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
    for (const [path, prefix] of [
        ['/games', 'private-game-card-link-'],
        ['/catalog/catalogo-300', 'catalog-card-link-'],
    ]) {
        await page.goto(path, { waitUntil: 'commit' });
        await page.locator(`[id^=${prefix}]`).first().waitFor();
        const jump = await page.evaluate(async () => {
            const holes = () =>
                document.querySelectorAll(
                    '[aria-hidden="true"].min-h-40, [aria-hidden="true"].min-h-96',
                );
            scrollTo(0, document.documentElement.scrollHeight / 2);
            const start = performance.now();
            while (
                [...holes()].some((hole) => {
                    const box = hole.getBoundingClientRect();
                    return box.bottom > 0 && box.top < innerHeight;
                })
            ) {
                await new Promise((resolve) => requestAnimationFrame(resolve));
            }
            // Huecos que quedan por encima de la pantalla.
            return {
                ms: performance.now() - start,
                above: [...holes()].filter(
                    (hole) => hole.getBoundingClientRect().bottom <= 0,
                ).length,
            };
        });
        assert.ok(
            jump.above > 0,
            `${path}: se pintó toda la lista anterior antes que lo visible (${Math.round(jump.ms)} ms)`,
        );
    }
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });

    // Catálogo compartido: sin barra inferior ni su hueco.
    await page.goto('/catalog/catalogo-300');
    await complete(page, 'main article', 300);
    assert.equal(
        await page.evaluate(() =>
            document.documentElement.classList.contains('has-app-bottom-nav'),
        ),
        false,
    );
    await backToSamePlace(
        page,
        'catalog-card-link-',
        /\/catalog\/[^/]+\/games\/\d+/,
    );
    await page.locator('input[type=search]').first().fill('Azul');
    await page.waitForFunction(
        () => document.querySelectorAll('main article').length < 300,
    );
    for (const name of await page
        .locator('main article h2, main article h3')
        .allTextContents()) {
        assert.match(name, /Azul/);
    }
    await context.close();

    // Escritorio: el contenedor toma el fondo del menú lateral «inset»
    // (antes has-data-[variant=inset]:bg-sidebar); en el móvil, no.
    const desktop = await browser.newContext({
        baseURL,
        viewport: { width: 1280, height: 900 },
        locale: 'es-ES',
    });
    const wide = await newPage(desktop, errors);
    await login(wide, 'catalogo300@example.test');
    await wide.goto('/games');
    const backgrounds = await wide.evaluate(() => [
        getComputedStyle(document.querySelector('[data-slot=sidebar-wrapper]'))
            .backgroundColor,
        getComputedStyle(document.querySelector('[data-sidebar=sidebar]'))
            .backgroundColor,
    ]);
    assert.equal(backgrounds[0], backgrounds[1]);
    await wide.setViewportSize({ width: 360, height: 780 });
    await wide.waitForFunction(
        () =>
            !document
                .querySelector('[data-slot=sidebar-wrapper]')
                .classList.contains('bg-sidebar'),
    );
    await desktop.close();

    // Volver desde una ficha avanzada tras girar el móvil (otro ancho: las
    // alturas guardadas ya no valen), con el teclado, atrás o «Volver» y
    // con letra al 150 %: la ficha queda a la vista y con el foco.
    const journeys = [
        {
            path: '/games',
            prefix: 'private-game-card-link-',
            showPath: /^\/games\/\d+/,
            backLink: (p) =>
                p.getByRole('link', { name: /Volver a la colección/ }).first(),
        },
        {
            path: '/catalog/catalogo-300',
            prefix: 'catalog-card-link-',
            showPath: /^\/catalog\/[^/]+\/games\/\d+/,
            backLink: (p) =>
                p.locator('main a[href^="/catalog/catalogo-300"]').last(),
        },
    ];
    for (const { path, prefix, showPath, backLink } of journeys) {
        for (const [how, scale] of [
            ['atrás', 100],
            ['Volver', 100],
            ['atrás', 150],
        ]) {
            const phone = await browser.newContext({ ...mobile, baseURL });
            await phone.addInitScript((size) => {
                document.addEventListener('DOMContentLoaded', () => {
                    document.documentElement.style.fontSize = `${size}%`;
                });
            }, scale);
            const tab = await newPage(phone, errors);
            tab.setDefaultTimeout(30000);
            await login(tab, 'catalogo300@example.test');
            await tab.goto(path);
            const link = tab.locator(`[id^=${prefix}]`).nth(200);
            await link.scrollIntoViewIfNeeded();
            const id = await link.getAttribute('id');
            await link.focus();
            await tab.keyboard.press('Enter');
            await tab.waitForURL((url) => showPath.test(url.pathname));
            await tab.setViewportSize({ width: 780, height: 360 });
            if (how === 'atrás') await tab.goBack();
            else {
                await backLink(tab).focus();
                await tab.keyboard.press('Enter');
            }
            await tab
                .waitForFunction((id) => {
                    const box = document
                        .getElementById(id)
                        ?.getBoundingClientRect();
                    return (
                        box &&
                        box.bottom > 0 &&
                        box.top < innerHeight &&
                        document.activeElement?.id === id
                    );
                }, id)
                .catch(async () => {
                    const state = await tab.evaluate(
                        (id) => ({
                            top: document
                                .getElementById(id)
                                ?.getBoundingClientRect().top,
                            focus: document.activeElement?.id,
                        }),
                        id,
                    );
                    throw new Error(
                        `${path} ${how} ${scale}%: ${id} ${JSON.stringify(state)}`,
                    );
                });
            await phone.close();
        }
    }
});

await browser.close();
