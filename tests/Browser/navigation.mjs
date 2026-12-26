// Navegación real entre listas y la ficha de una sesión: «Volver» lleva a
// donde se abrió (también tras editarla, recargar o ir atrás y adelante),
// una entrada nueva no recupera un origen antiguo, y «Ver todas» es una
// instrucción de entrada que no pisa el filtro que se elija después.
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

await run(browser, errors, async () => {
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(page, 'clover@example.test');

    const meetupPath = `/meetups/${seed.navigationMeetup}`;
    // Durante el fundido entre pantallas conviven las dos: se espera a que
    // quede solo la de la sesión.
    const back = page.locator('[data-back-link]');
    const settled = () =>
        page.waitForFunction(
            () => document.querySelectorAll('[data-back-link]').length === 1,
        );
    // Espera a que la ficha muestre «Volver» con ese destino (si fuera otro,
    // la prueba falla por tiempo) y a que no quede otra pantalla saliendo.
    const expectBack = async (href, label) => {
        await page.waitForFunction(
            (expected) => {
                const links = document.querySelectorAll('[data-back-link]');

                return (
                    links.length === 1 &&
                    links[0].getAttribute('href') === expected &&
                    document.title.includes('Sesión de navegación')
                );
            },
            href,
            { timeout: 5000 },
        );
        await page.waitForLoadState('networkidle');
        assert.equal(await back.getAttribute('href'), href);
        if (label) assert.match(await back.innerText(), label);
    };
    // La lista de Sesiones, ya sola en pantalla (sin otra saliendo).
    const onList = () =>
        page.waitForFunction(
            () =>
                document.title.startsWith('Sesiones') &&
                document.querySelectorAll('[aria-label="Filtrar sesiones"]')
                    .length === 1,
        );
    const filterButton = async (name) => {
        await onList();

        return page
            .getByRole('group', { name: 'Filtrar sesiones' })
            .getByRole('button', { name });
    };
    const pressed = async (name) =>
        (await filterButton(name)).getAttribute('aria-pressed');
    const choose = async (name) => (await filterButton(name)).click();

    // 1. Desde Votaciones filtradas: Ver sesión → Volver con los filtros.
    await page.goto('/polls?status=draft');
    await page
        .locator('article')
        .filter({ hasText: 'Sesión de navegación' })
        .getByRole('link', { name: 'Ver sesión' })
        .click();
    await page.waitForURL((url) => url.pathname === meetupPath);
    await expectBack('/polls?status=draft', /Volver a votaciones/);

    // Editar la sesión y volver a ella desde dentro conserva el origen, y
    // queda en la dirección: recargar y atrás/adelante lo mantienen.
    await page.getByRole('link', { name: 'Editar sesión' }).click();
    await page.waitForURL(/\/edit/);
    await settled();
    await back.click();
    await page.waitForURL(
        (url) =>
            url.pathname === meetupPath &&
            url.searchParams.get('back') === '/polls?status=draft',
    );
    await expectBack('/polls?status=draft');
    await page.reload();
    await expectBack('/polls?status=draft');
    await page.goBack();
    await page.waitForURL(/\/edit/);
    await page.getByRole('heading', { name: 'Editar sesión' }).waitFor();
    await page.goForward();
    await page.waitForURL((url) => url.pathname === meetupPath);
    await expectBack('/polls?status=draft');

    // «Volver» regresa a la lista con el mismo filtro.
    await back.click();
    await page.waitForURL(/\/polls\?status=draft$/);
    assert.equal(
        await page
            .getByRole('button', { name: /Borradores/ })
            .first()
            .getAttribute('aria-pressed'),
        'true',
    );
    console.log(
        'Votaciones → sesión → editar → recargar → volver: con filtros',
    );

    // La pestaña empieza en esta misma sesión (entrada directa) y, sin
    // recargar, se llega a ella desde Votaciones: al volver tras editarla
    // manda el origen de esta visita, no la primera carga de la pestaña.
    await page.goto(meetupPath);
    await expectBack('/meetups', /Volver a sesiones/);
    await page.getByRole('button', { name: 'Más', exact: true }).click();
    await page.getByRole('link', { name: 'Votaciones', exact: true }).click();
    await page.waitForURL((url) => url.pathname === '/polls');
    await page
        .getByRole('button', { name: /Borradores/ })
        .first()
        .click();
    await page.waitForURL(/\/polls\?status=draft$/);
    await page
        .locator('article')
        .filter({ hasText: 'Sesión de navegación' })
        .getByRole('link', { name: 'Ver sesión' })
        .click();
    await page.waitForURL((url) => url.pathname === meetupPath);
    await expectBack('/polls?status=draft');
    await page.getByRole('link', { name: 'Editar sesión' }).click();
    await page.waitForURL(/\/edit/);
    await settled();
    await back.click();
    await page.waitForURL(
        (url) =>
            url.pathname === meetupPath &&
            url.searchParams.get('back') === '/polls?status=draft',
    );
    await expectBack('/polls?status=draft');

    // Abrir y cerrar confirmaciones redirige a la propia ficha: el origen
    // sigue en la dirección y una recarga lo conserva.
    const keepsOrigin = async () => {
        await page.waitForURL(
            (url) =>
                url.pathname === meetupPath &&
                url.searchParams.get('back') === '/polls?status=draft',
        );
        await expectBack('/polls?status=draft');
        await page.reload();
        await expectBack('/polls?status=draft');
    };
    await page.getByRole('button', { name: 'Abrir confirmaciones' }).click();
    await page.getByRole('button', { name: 'Cerrar confirmaciones' }).waitFor();
    await keepsOrigin();
    await page.getByRole('button', { name: 'Cerrar confirmaciones' }).click();
    await page.getByRole('button', { name: 'Cerrar', exact: true }).click();
    await page
        .getByRole('button', { name: 'Reabrir confirmaciones' })
        .waitFor();
    await keepsOrigin();
    console.log(
        'Pestaña abierta en la sesión → Votaciones → sesión → editar: con origen',
    );
    console.log('Abrir y cerrar confirmaciones, y recargar: con origen');

    // 2. Una entrada nueva (dirección escrita, aviso…) no recupera el
    // origen antiguo, ni tampoco los regresos internos que vengan después.
    await page.goto(meetupPath);
    await expectBack('/meetups', /Volver a sesiones/);
    await page.getByRole('link', { name: 'Editar sesión' }).click();
    await page.waitForURL(/\/edit/);
    await settled();
    await back.click();
    await page.waitForURL((url) => url.pathname === meetupPath);
    await expectBack('/meetups');
    assert.equal(new URL(page.url()).searchParams.get('back'), null);

    // 3. Un back no válido vuelve a Sesiones aunque antes hubiera un origen.
    await page.goto(`${meetupPath}?from=dashboard`);
    await expectBack('/dashboard', /Volver al inicio/);
    for (const invalid of ['https://example.org/polls', '/admin', '/polls/1']) {
        await page.goto(`${meetupPath}?back=${encodeURIComponent(invalid)}`);
        await expectBack('/meetups');
    }
    console.log('Entrada nueva y destino no válido: vuelven a Sesiones');

    // 4. «Ver todas» desde Inicio: todas, aunque el último filtro fuera
    // Historial; después, recargar y atrás/adelante respetan la elección.
    await page.goto('/meetups');
    // La hora con su reloj va en la misma línea base que el día y las
    // partidas (con inline-flex quedaba unos píxeles más alta).
    const baselines = await page
        .locator('p.premium-metadata')
        .filter({ has: page.locator('svg') })
        .first()
        .evaluate((line) => {
            const bottoms = [];
            const walker = document.createTreeWalker(
                line,
                NodeFilter.SHOW_TEXT,
            );
            while (walker.nextNode()) {
                const text = walker.currentNode;
                if (!text.textContent.trim()) continue;
                if (text.parentElement.closest('.sr-only')) continue;
                const range = document.createRange();
                range.selectNodeContents(text);
                bottoms.push(range.getClientRects()[0].bottom);
            }
            return bottoms.slice(0, 3);
        });
    assert.ok(
        Math.max(...baselines) - Math.min(...baselines) < 0.5,
        `día, hora y partidas desalineados: ${baselines}`,
    );
    await choose(/Historial/);
    await page.goto('/dashboard');
    await page
        .getByRole('region', { name: 'Más sesiones' })
        .getByRole('link', { name: 'Ver todas' })
        .click();
    await page.waitForURL((url) => url.pathname === '/meetups');
    await page.waitForURL((url) => !url.search.includes('ver='));
    assert.equal(await pressed(/Todas/), 'true');

    await choose(/Próximas/);
    await page.reload();
    assert.equal(await pressed(/Próximas/), 'true');

    // Abrir una sesión desde la lista: vuelve a Sesiones con su filtro.
    await page
        .getByRole('link', { name: /Sesión de navegación/ })
        .first()
        .click();
    await page.waitForURL((url) => url.pathname === meetupPath);
    await expectBack('/meetups', /Volver a sesiones/);
    await page.goBack();
    await page.waitForURL((url) => url.pathname === '/meetups');
    assert.equal(await pressed(/Próximas/), 'true');
    await page.goBack();
    await page.waitForURL(/\/dashboard/);
    await page.waitForFunction(() => document.title.startsWith('Inicio'));
    await page.waitForLoadState('networkidle');
    await page.goForward();
    await page.waitForURL((url) => url.pathname === '/meetups');
    assert.equal(await pressed(/Próximas/), 'true');

    // Una recarga normal de Sesiones recupera también el filtro elegido.
    await choose(/Historial/);
    await page.goto('/meetups');
    assert.equal(await pressed(/Historial/), 'true');
    await choose(/Todas/);
    console.log(
        '«Ver todas» solo al entrar; recarga y atrás/adelante respetan el filtro',
    );
});
