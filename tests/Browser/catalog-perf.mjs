// Rendimiento del catálogo con 300 y 900 juegos (no entra en la batería
// habitual): BROWSER_TESTS=catalog-perf bash tests/Browser/run.sh
//
// Android de gama media simulado: pantalla de 360 px y CPU 4× más lenta.
// Por pantalla, la mediana de 3 aperturas:
//   - primera ficha: desde la navegación hasta que se pinta la primera;
//   - lista: hasta que la página termina de pintar (sin tareas largas ni
//     cambios en el DOM durante un rato);
//   - tareas largas: total, bloqueo (TBT, lo que pasa de 50 ms) y la mayor;
//   - nodos del DOM y fichas en el DOM.
// Además, en «Mis juegos» y en el catálogo compartido: escribir una letra
// en el buscador (respuesta de la tecla y tiempo hasta ver la lista
// filtrada) y volver desde una ficha a la posición de la lista.
// CATALOG_SIZES="300" elige tamaños, CATALOG_RUNS=1 las repeticiones,
// CATALOG_ONLY="volver" los escenarios y CATALOG_JSON=archivo guarda el
// resultado.
import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { baseURL, launch, login, mobile, newPage } from './browser.mjs';

const sizes = (process.env.CATALOG_SIZES ?? '300 900').split(' ').map(Number);
const runs = Number(process.env.CATALOG_RUNS ?? 3);
const only = process.env.CATALOG_ONLY ?? '';
const results = {};

for (const size of sizes) {
    execFileSync('php', ['tests/Browser/catalog-perf-seed.php', String(size)], {
        stdio: 'inherit',
    });
}

const median = (values) => {
    const sorted = [...values].sort((a, b) => a - b);
    return sorted[Math.floor(sorted.length / 2)];
};

// Se instala antes de cada carga: tareas largas, eventos lentos y cambios
// en el DOM, con su momento.
const probe = () => {
    const perf = (window.__perf = {
        lt: [],
        ev: [],
        firstCard: null,
        lastMutation: 0,
    });
    new PerformanceObserver((list) => {
        for (const e of list.getEntries())
            perf.lt.push({ start: e.startTime, duration: e.duration });
    }).observe({ type: 'longtask', buffered: true });
    new PerformanceObserver((list) => {
        for (const e of list.getEntries())
            perf.ev.push({
                start: e.startTime,
                duration: e.duration,
                name: e.name,
            });
    }).observe({ type: 'event', buffered: true, durationThreshold: 16 });
    const watch = () => {
        new MutationObserver(() => {
            perf.lastMutation = performance.now();
            if (
                perf.firstCard === null &&
                document.querySelector(
                    'main article, #games-results article, [data-perf-card]',
                )
            ) {
                perf.firstCard = performance.now();
            }
        }).observe(document.documentElement, {
            childList: true,
            subtree: true,
        });
    };
    if (document.documentElement) watch();
    else document.addEventListener('readystatechange', watch, { once: true });
};

// Espera a que no haya tareas largas ni cambios en el DOM durante un rato.
async function settle(page, since) {
    for (let i = 0; i < 300; i++) {
        const done = await page.evaluate((since) => {
            const perf = window.__perf;
            const now = performance.now();
            const lastTask = Math.max(
                since,
                ...perf.lt.map((t) => t.start + t.duration),
            );
            return (
                now - lastTask > 1500 &&
                now - Math.max(since, perf.lastMutation) > 800
            );
        }, since);
        if (done) break;
        await page.waitForTimeout(100);
    }
    return page.evaluate((since) => {
        const perf = window.__perf;
        const tasks = perf.lt.filter((t) => t.start + t.duration >= since);
        const end = Math.max(
            perf.lastMutation,
            ...tasks.map((t) => t.start + t.duration),
        );
        return {
            end: end - since,
            longTasks: tasks.reduce((sum, t) => sum + t.duration, 0),
            tbt: tasks.reduce(
                (sum, t) => sum + Math.max(0, t.duration - 50),
                0,
            ),
            maxTask: Math.max(0, ...tasks.map((t) => t.duration)),
            nodes: document.getElementsByTagName('*').length,
            cards: document.querySelectorAll(
                'main article, #games-results article',
            ).length,
            firstCard:
                perf.firstCard === null || perf.firstCard < since
                    ? 0
                    : perf.firstCard - since,
            maxEvent: Math.max(
                0,
                ...perf.ev
                    .filter((e) => e.start >= since)
                    .map((e) => e.duration),
            ),
        };
    }, since);
}

async function open(page, path) {
    await page.goto(path, { waitUntil: 'load' });
    const metrics = await settle(page, 0);
    // Respuesta del servidor (no depende del navegador).
    const server = await page.evaluate(() => {
        const nav = performance.getEntriesByType('navigation')[0];
        return nav ? nav.responseEnd - nav.requestStart : 0;
    });
    return { server, ...metrics };
}

async function typeLetter(page, selector, letter) {
    const input = page.locator(selector).first();
    await input.click();
    await settle(page, await page.evaluate(() => performance.now()));
    const since = await page.evaluate(() => performance.now());
    await input.press(letter);
    return settle(page, since);
}

// Borra la búsqueda de una vez y espera a que vuelva la lista entera.
async function clearSearch(page, selector) {
    const since = await page.evaluate(() => performance.now());
    await page.locator(selector).first().fill('');
    return settle(page, since);
}

// Abre la ficha que hay a dos tercios de la lista y vuelve atrás: tiempo
// hasta que esa ficha está otra vez a la vista.
async function goBackToCard(page, linkSelector, showUrl) {
    const links = page.locator(linkSelector);
    const target = links.nth(Math.floor((await links.count()) * 0.66));
    const id = await target.getAttribute('id');
    await target.scrollIntoViewIfNeeded();
    await settle(page, await page.evaluate(() => performance.now()));
    const topBefore = await target.evaluate(
        (el) => el.getBoundingClientRect().top,
    );
    await target.click();
    await page.waitForURL(showUrl);
    await settle(page, await page.evaluate(() => performance.now()));
    const since = await page.evaluate(() => performance.now());
    await page.goBack();
    const visible = async () =>
        page.evaluate((id) => {
            const el = document.getElementById(id);
            if (!el) return false;
            const box = el.getBoundingClientRect();
            return box.bottom > 0 && box.top < innerHeight;
        }, id);
    for (let i = 0; i < 200 && !(await visible()); i++)
        await page.waitForTimeout(50);
    const metrics = await settle(page, since);
    // La ficha vuelve a la misma altura de la pantalla (px de diferencia).
    const shift = await page.evaluate(
        (id) =>
            document.getElementById(id)?.getBoundingClientRect().top ?? 9999,
        id,
    );
    return {
        ...metrics,
        shift: Math.abs(shift - topBefore),
        restored: await visible(),
    };
}

const browser = await launch();
const errors = [];
const summarize = (samples) =>
    Object.fromEntries(
        Object.keys(samples[0]).map((key) => [
            key,
            typeof samples[0][key] === 'number'
                ? Math.round(median(samples.map((s) => s[key])))
                : samples.every((s) => s[key]),
        ]),
    );

for (const size of sizes) {
    const context = await browser.newContext({
        ...mobile,
        baseURL,
        reducedMotion: 'no-preference',
    });
    await context.addInitScript(probe);
    const page = await newPage(context, errors);
    // Con 900 juegos y un solo proceso PHP, algunas respuestas tardan.
    page.setDefaultTimeout(90000);
    const cdp = await context.newCDPSession(page);
    await login(page, `catalogo${size}@example.test`);
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });

    const screens = {
        'Mis juegos': '/games',
        'Catálogo compartido': `/catalog/catalogo-${size}`,
        'Nueva votación': '/polls/create',
    };
    const out = (results[size] = {});
    // CATALOG_ONLY="volver" mide solo los escenarios cuyo nombre lo contiene.
    const measure = async (name, once) => {
        if (only && !name.includes(only)) return;
        const samples = [];
        for (let i = 0; i < runs; i++) samples.push(await once());
        out[name] = summarize(samples);
    };

    for (const [name, path] of Object.entries(screens)) {
        await measure(`${name} · abrir`, () => open(page, path));
    }

    // Nueva votación: los juegos aparecen al elegir a los participantes.
    await measure('Nueva votación · elegir participantes', async () => {
        await open(page, '/polls/create');
        const since = await page.evaluate(() => performance.now());
        for (const name of ['Ana', 'Bea']) {
            await page
                .getByRole('button', { name: new RegExp(`^\\s*${name}`) })
                .click();
        }
        return settle(page, since);
    });

    await measure('Mis juegos · buscar una letra', async () => {
        await open(page, '/games');
        return typeLetter(page, '#game-search', 'z');
    });

    await measure('Catálogo compartido · buscar una letra', async () => {
        await open(page, `/catalog/catalogo-${size}`);
        return typeLetter(page, 'input[type=search]', 'z');
    });

    // Quitar la búsqueda: vuelven todas las fichas, también las que se
    // habían quitado al filtrar.
    await measure('Mis juegos · limpiar la búsqueda', async () => {
        await open(page, '/games');
        await typeLetter(page, '#game-search', 'z');
        return clearSearch(page, '#game-search');
    });

    await measure('Catálogo compartido · limpiar la búsqueda', async () => {
        await open(page, `/catalog/catalogo-${size}`);
        await typeLetter(page, 'input[type=search]', 'z');
        return clearSearch(page, 'input[type=search]');
    });

    await measure('Mis juegos · volver de una ficha', async () => {
        await open(page, '/games');
        return goBackToCard(
            page,
            '[id^=private-game-card-link-]',
            /\/games\/\d+/,
        );
    });

    await measure('Catálogo compartido · volver de una ficha', async () => {
        await open(page, `/catalog/catalogo-${size}`);
        return goBackToCard(
            page,
            '[id^=catalog-card-link-]',
            /\/catalog\/[^/]+\/games\/\d+/,
        );
    });

    if (process.env.CATALOG_SHOTS) {
        await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
        for (const [name, path] of Object.entries(screens)) {
            const file = name.normalize('NFD').replace(/[^\w]+/g, '-');
            await page.goto(path, { waitUntil: 'load' });
            await page.waitForTimeout(1500);
            await page.screenshot({
                path: `${process.env.CATALOG_SHOTS}/${size}-${file}.png`,
            });
        }
    }

    await context.close();
}
await browser.close();

console.log(JSON.stringify(results, null, 1));
if (process.env.CATALOG_JSON)
    writeFileSync(process.env.CATALOG_JSON, JSON.stringify(results, null, 1));
if (errors.length) {
    console.error(errors.slice(0, 10));
    process.exit(1);
}
