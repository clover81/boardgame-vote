// Recorridos de registro y fichas: el resultado no pasa de un juego a otro
// sin querer, la fecha avisa si no es la de la sesión, guardar vuelve
// adonde lleva «Volver» (Inicio, la ficha del juego con su origen, la
// ficha del jugador anterior) y «Me apetece» se nombra en el catálogo.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const extra = JSON.parse(
    execFileSync('php', ['tests/Browser/journeys-seed.php'], {
        encoding: 'utf8',
    }),
);

const browser = await launch();
const errors = [];

await run(browser, errors, async () => {
    const page = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(page, 'clover@example.test');

    // Durante el fundido entre pantallas conviven las dos: se espera a que
    // quede una sola con «Volver» y que lleve adonde debe.
    const expectBack = async (href, label) => {
        await page.waitForFunction(
            (expected) => {
                const links = document.querySelectorAll('[data-back-link]');

                return (
                    links.length === 1 &&
                    links[0].getAttribute('href') === expected
                );
            },
            href,
            { timeout: 5000 },
        );
        if (label) {
            assert.match(
                await page.locator('[data-back-link]').innerText(),
                label,
            );
        }
    };
    const settledClick = async (locator) => {
        await page.waitForLoadState('networkidle');
        await locator.click();
    };

    // 1. Registrar desde el atajo de Inicio.
    await page.goto('/dashboard');
    await page.locator('a[href="/plays/create?back=%2Fdashboard"]').click();
    await page.waitForURL(/\/plays\/create/);
    await expectBack('/dashboard', /Volver al inicio/);

    const gameCard = (name) =>
        page
            .locator('label')
            .filter({ hasText: name })
            .filter({
                has: page.locator('input[data-game-id]'),
            });
    await gameCard('Azul').first().click();
    for (const name of ['Ana', 'Bea']) {
        await page
            .locator('label')
            .filter({ has: page.locator('input[type="checkbox"]') })
            .filter({ hasText: new RegExp(`^\\s*${name}\\s*✓?\\s*$`) })
            .first()
            .click();
    }
    const winner = page
        .locator('section, div')
        .filter({ hasText: '¿Quién ganó?' })
        .getByRole('button', { name: 'Ana' })
        .last();
    await winner.click();
    assert.equal(await winner.getAttribute('aria-pressed'), 'true');

    // Al cambiar de juego, la ganadora no pasa sola al nuevo: se ofrece
    // conservarla (por si solo se corregía el juego).
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await gameCard('Cascadia').first().click();
    await page.getByText(/se ha quitado el resultado de Azul/).waitFor();
    assert.equal(await winner.getAttribute('aria-pressed'), 'false');
    await page.getByRole('button', { name: 'Conservarlo' }).click();
    assert.equal(await winner.getAttribute('aria-pressed'), 'true');
    console.log('Cambio de juego: resultado quitado y conservado a propósito');

    // Sesión de otro día: aviso discreto y opción de usar su fecha.
    await page.locator('#play-meetup').selectOption(String(extra.meetup));
    await page
        .getByText(/La sesión fue el .* y la partida tiene fecha/)
        .waitFor();
    await page
        .getByRole('button', { name: /Usar la fecha de la sesión/ })
        .click();
    assert.equal(
        await page.locator('#play-date').inputValue(),
        extra.starts_on,
    );
    assert.equal(
        await page.getByText(/La sesión fue el/).count(),
        0,
        'con la misma fecha ya no hay aviso',
    );
    console.log('Sesión de otro día: aviso y fecha ajustada');

    // Guardar vuelve adonde lleva «Volver»: Inicio.
    await page.getByRole('button', { name: 'Registrar partida' }).click();
    await page.waitForURL((url) => url.pathname === '/dashboard');
    console.log('Registro desde Inicio: vuelve a Inicio');

    // 2. Inicio → Últimas partidas → juego → Editar → Volver / Guardar.
    await settledClick(
        page
            .getByRole('region', { name: /Últimas partidas/ })
            .getByRole('link', { name: 'Cascadia' })
            .first(),
    );
    await page.waitForURL(/\/games\/\d+\?from=dashboard/);
    const gamePath = new URL(page.url()).pathname;
    await expectBack('/dashboard', /Volver al inicio/);
    await settledClick(page.locator('a[href*="desde=ficha"]'));
    await page.waitForURL(/\/edit/);
    await expectBack(`${gamePath}?from=dashboard`, /Volver al juego/);
    await settledClick(page.locator('[data-back-link]'));
    await page.waitForURL((url) => url.pathname === gamePath);
    await expectBack('/dashboard', /Volver al inicio/);
    await settledClick(page.locator('a[href*="desde=ficha"]'));
    await page.waitForURL(/\/edit/);
    await settledClick(page.getByRole('button', { name: 'Guardar cambios' }));
    await page.waitForURL(
        (url) =>
            url.pathname === gamePath &&
            url.searchParams.get('from') === 'dashboard',
    );
    await expectBack('/dashboard', /Volver al inicio/);
    console.log(
        'Juego desde Inicio: editar, volver y guardar conservan Inicio',
    );

    // 3. Jugadores → Ana → Suele jugar con → Bea → Volver a Ana.
    await page.goto('/players');
    await settledClick(page.getByRole('link', { name: /Ana/ }).first());
    await page.waitForURL(/\/players\/\d+$/);
    const anaPath = new URL(page.url()).pathname;
    await expectBack('/players', /Volver a jugadores/);
    await settledClick(
        page
            .locator('section')
            .filter({ hasText: 'Suele jugar con' })
            .getByRole('link', { name: /Bea/ }),
    );
    await page.waitForURL(/\/players\/\d+\?back=/);
    const beaPath = new URL(page.url()).pathname;
    await expectBack(anaPath, /Volver al jugador/);

    // Editar a Bea y guardar: vuelve a su ficha, que sigue volviendo a Ana.
    await settledClick(page.getByRole('link', { name: /Editar/ }).first());
    await page.waitForURL(/\/edit/);
    await expectBack(`${beaPath}?back=${encodeURIComponent(anaPath)}`);
    await settledClick(page.getByRole('button', { name: 'Guardar cambios' }));
    await page.waitForURL((url) => url.pathname === beaPath);
    await expectBack(anaPath, /Volver al jugador/);
    await page.reload();
    await expectBack(anaPath, /Volver al jugador/);
    await settledClick(page.locator('[data-back-link]'));
    await page.waitForURL((url) => url.pathname === anaPath);
    await expectBack('/players', /Volver a jugadores/);

    // Tres fichas: Ana → Bea → Ana. Editar la última, cancelar, editar,
    // guardar y recargar no pierde el segundo nivel (Bea → Ana).
    await settledClick(
        page
            .locator('section')
            .filter({ hasText: 'Suele jugar con' })
            .getByRole('link', { name: /Bea/ }),
    );
    await page.waitForURL((url) => url.pathname === beaPath);
    await settledClick(
        page
            .locator('section')
            .filter({ hasText: 'Suele jugar con' })
            .getByRole('link', { name: /Ana/ }),
    );
    await page.waitForURL((url) => url.pathname === anaPath);
    const beaFromAna = `${beaPath}?back=${encodeURIComponent(anaPath)}`;
    await expectBack(beaFromAna, /Volver al jugador/);
    const anaFull = `${anaPath}?back=${encodeURIComponent(beaFromAna)}`;
    await settledClick(page.getByRole('link', { name: /Editar/ }).first());
    await page.waitForURL(/\/edit/);
    await expectBack(anaFull);
    await settledClick(page.locator('[data-back-link]'));
    await page.waitForURL((url) => url.pathname === anaPath);
    await expectBack(beaFromAna, /Volver al jugador/);
    await settledClick(page.getByRole('link', { name: /Editar/ }).first());
    await page.waitForURL(/\/edit/);
    await settledClick(page.getByRole('button', { name: 'Guardar cambios' }));
    await page.waitForURL((url) => url.pathname === anaPath);
    await page.reload();
    await expectBack(beaFromAna, /Volver al jugador/);
    await settledClick(page.locator('[data-back-link]'));
    await page.waitForURL((url) => url.pathname === beaPath);
    await expectBack(anaPath, /Volver al jugador/);
    await settledClick(page.locator('[data-back-link]'));
    await page.waitForURL((url) => url.pathname === anaPath);
    await expectBack('/players', /Volver a jugadores/);

    // Entrada directa a una ficha: vuelve al listado.
    await page.goto(beaPath);
    await expectBack('/players', /Volver a jugadores/);
    console.log('Entre jugadores: vuelve al anterior, también tras editar');

    // 4. Editar la partida: cambiar de juego quita la ganadora (con opción
    // de conservarla) y volver al juego original recupera la guardada.
    // Desde la ficha de Cascadia. Otras pruebas pueden haber registrado
    // antes partidas de Cascadia con otra fecha: la de esta prueba es la
    // última creada, la de número más alto.
    await page.goto(gamePath);
    const editHrefs = await page
        .locator('a[href^="/plays/"][href*="/edit"]')
        .evaluateAll((links) => links.map((link) => link.getAttribute('href')));
    const playNumber = (href) => Number(href.match(/\/plays\/(\d+)\//)[1]);
    const ownEdit = editHrefs.reduce((latest, href) =>
        playNumber(href) > playNumber(latest) ? href : latest,
    );
    await settledClick(page.locator(`a[href="${ownEdit}"]`).first());
    await page.waitForURL(/\/plays\/\d+\/edit/);
    const editWinner = page
        .locator('section, div')
        .filter({ hasText: '¿Quién ganó?' })
        .getByRole('button', { name: 'Ana' })
        .last();
    assert.equal(await editWinner.getAttribute('aria-pressed'), 'true');
    const pickGame = async (name) => {
        await page.getByRole('button', { name: 'Cambiar juego' }).click();
        await page
            .locator('label')
            .filter({ hasText: name })
            .filter({ has: page.locator('input[type="radio"][data-game-id]') })
            .first()
            .click();
    };
    await pickGame('Azul');
    await page.getByText(/se ha quitado el resultado de Cascadia/).waitFor();
    assert.equal(await editWinner.getAttribute('aria-pressed'), 'false');
    await pickGame('Cascadia');
    assert.equal(await editWinner.getAttribute('aria-pressed'), 'true');
    assert.equal(
        await page.getByRole('button', { name: 'Conservarlo' }).count(),
        0,
    );
    console.log(
        'Editar partida: el resultado no se arrastra y vuelve con su juego',
    );

    // 5. Registrar para una sesión desde Inicio (siguiente paso de la
    // tarjeta): volver y guardar regresan a Inicio y la partida va a la
    // sesión.
    await page.goto(`/plays/create?meetup=${extra.meetup}&back=%2Fdashboard`);
    await expectBack('/dashboard', /Volver al inicio/);
    assert.equal(
        await page.locator('#play-meetup').inputValue(),
        String(extra.meetup),
    );
    await gameCard('Azul').first().click();
    await page
        .locator('label')
        .filter({ has: page.locator('input[type="checkbox"]') })
        .filter({ hasText: /^\s*Ana\s*✓?\s*$/ })
        .first()
        .click();
    await page.getByRole('button', { name: 'Registrar partida' }).click();
    await page.waitForURL((url) => url.pathname === '/dashboard');
    await page.goto(`/meetups/${extra.meetup}`);
    await page.getByText('Azul').first().waitFor();
    console.log('Sesión desde Inicio: vuelve a Inicio y guarda en la sesión');
});
