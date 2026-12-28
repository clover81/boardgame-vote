// Puntuaciones opcionales al registrar y editar una partida: plegadas por
// defecto, admiten coma, cero y negativos, no pasan de un juego a otro, se
// quitan con el participante y vuelven al juego original al editar.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const extra = JSON.parse(
    execFileSync('php', ['tests/Browser/scores-seed.php'], {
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
    await page.goto('/plays/create?back=%2Fplays');

    const gameCard = (name) =>
        page
            .locator('label')
            .filter({ hasText: name })
            .filter({ has: page.locator('input[data-game-id]') })
            .first();
    const participant = (name) =>
        page
            .locator('label')
            .filter({ has: page.locator('input[type="checkbox"]') })
            .filter({ hasText: new RegExp(`^\\s*${name}\\s*✓?\\s*$`) })
            .first();
    const scores = page.locator('[data-play-scores]');
    const toggle = scores.getByRole('button', { name: /Puntuación/ });
    const scoreOf = (name) => scores.getByLabel(name, { exact: true });
    // El campo no válido tiene el foco y se ve en pantalla.
    const expectFocusedInvalid = async (field) => {
        await page.waitForFunction(
            (element) =>
                document.activeElement === element &&
                element.getAttribute('aria-invalid') === 'true',
            await field.elementHandle(),
        );
        const box = await field.boundingBox();
        const height = page.viewportSize().height;
        assert.ok(box && box.y >= 0 && box.y + box.height <= height);
    };

    await gameCard('Azul').click();
    for (const name of ['Ana', 'Bea']) await participant(name).click();

    // Plegadas: registrar sin puntos sigue igual.
    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
    await scoreOf('Ana').fill('42,5');
    await scoreOf('Bea').fill('3');
    await scores
        .getByRole('button', { name: 'Cambiar el signo de los puntos de Bea' })
        .click();
    assert.equal(await scoreOf('Bea').inputValue(), '-3');
    await toggle.getByText('2 de 2 con puntos').waitFor();

    // Un valor no válido se explica; con el bloque plegado, guardar lo abre
    // y lleva el foco al campo, ya visible. No se envía.
    await scoreOf('Ana').fill('1,234');
    await scores.getByText('Usa como mucho 2 decimales.').waitFor();
    await scoreOf('Bea').fill('123456789');
    await scores
        .getByText('Como máximo 99.999.999,99, en positivo o en negativo.')
        .waitFor();
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
    await toggle.getByText('Revisa los puntos').waitFor();
    await page.getByRole('button', { name: 'Registrar partida' }).click();
    await expectFocusedInvalid(scoreOf('Ana'));
    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
    assert.match(page.url(), /\/plays\/create/);
    console.log('Valor no válido con el bloque plegado: se abre y se enfoca');

    // Cambiar de juego limpia los puntos.
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await gameCard('Cascadia').click();
    await toggle.getByText('Sin puntuaciones').waitFor();
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await gameCard('Azul').click();
    await toggle.getByText('Sin puntuaciones').waitFor();

    // Quitar a un participante quita su puntuación; volver a marcarlo por
    // error la recupera, como al editar. Si no se vuelve a marcar, no cuenta.
    await toggle.click();
    await scoreOf('Ana').fill('0');
    await scoreOf('Bea').fill('7');
    await participant('Bea').click();
    assert.equal(await scoreOf('Bea').count(), 0);
    await participant('Bea').click();
    assert.equal(await scoreOf('Bea').inputValue(), '7');
    assert.equal(await scoreOf('Ana').inputValue(), '0');
    // También vuelve marcada como ganadora.
    const beaWins = page
        .locator('section')
        .filter({ has: page.getByRole('heading', { name: /¿Quién ganó/ }) })
        .getByRole('button', { name: /^Bea/ });
    await beaWins.click();
    assert.equal(await beaWins.getAttribute('aria-pressed'), 'true');
    await participant('Bea').click();
    await participant('Bea').click();
    assert.equal(await beaWins.getAttribute('aria-pressed'), 'true');
    await beaWins.click();
    await scoreOf('Bea').fill('');
    console.log(
        'Cambio de juego limpia los puntos; volver a marcar los recupera',
    );

    // Se guarda: el cero se ve; Bea, sin puntos, no muestra nada.
    await page.getByRole('button', { name: 'Registrar partida' }).click();
    await page.waitForURL((url) => url.pathname === '/plays');
    const card = page.locator('article').filter({ hasText: 'Azul' }).first();
    await card.waitFor();
    assert.equal(await card.locator('[data-play-score]').count(), 1);
    assert.match(
        await card.locator('[data-play-score]').innerText(),
        /^0\s*puntos$/,
    );
    console.log('Historial: el cero se muestra y sin puntos no hay nada');

    // Editar: vienen abiertas; cambiar de juego las vacía y volver al
    // original las recupera.
    const edit = await card.locator('a[href$="/edit"]').getAttribute('href');
    await page.goto(edit);
    await page.waitForSelector('[data-play-scores]');
    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(await scoreOf('Ana').inputValue(), '0');
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await page
        .locator('label')
        .filter({ has: page.locator('input[type="radio"][data-game-id]') })
        .filter({ hasText: 'Cascadia' })
        .first()
        .click();
    await toggle.getByText('Sin puntuaciones').waitFor();
    await page.getByRole('button', { name: 'Cambiar juego' }).click();
    await page
        .locator('label')
        .filter({ has: page.locator('input[type="radio"][data-game-id]') })
        .filter({ hasText: 'Azul' })
        .first()
        .click();
    await toggle.getByText('1 de 2 con puntos').waitFor();
    assert.equal(await scoreOf('Ana').inputValue(), '0');
    await scoreOf('Ana').fill('doce');
    await scores
        .getByText('Escribe solo un número, por ejemplo 12 o 7,5.')
        .waitFor();
    await toggle.click();
    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await expectFocusedInvalid(scoreOf('Ana'));
    await scoreOf('Ana').fill('-12,25');
    await page.getByRole('button', { name: 'Guardar cambios' }).click();
    await page.waitForURL((url) => url.pathname === '/plays');
    await page
        .locator('article')
        .filter({ hasText: 'Azul' })
        .first()
        .locator('[data-play-score]')
        .getByText('-12,25')
        .waitFor();
    console.log('Edición: vuelve al juego original con sus puntos y guarda');

    // Desde una votación con un juego competitivo y otro cooperativo: cada
    // uno tiene su bloque; quitar un juego y volver a elegirlo lo deja sin
    // puntos; un error abre el bloque de su juego.
    await page.goto(`/polls/${extra.poll}/register-play`);
    const candidate = (name) =>
        page.locator('button[aria-pressed]').filter({ hasText: name }).first();
    for (const name of ['Cascadia', 'Rescate en equipo']) {
        if ((await candidate(name).getAttribute('aria-pressed')) !== 'true') {
            await candidate(name).click();
        }
    }
    for (const name of ['Ana', 'Bea']) {
        const box = participant(name).locator('input[type="checkbox"]');
        if (!(await box.isChecked())) await participant(name).click();
    }
    const block = (name) =>
        page
            .locator('[data-play-scores]')
            .filter({ hasText: `Puntuación de ${name}` });
    const blockToggle = (name) =>
        block(name).getByRole('button', { name: /Puntuación de/ });
    const cascadia = block('Cascadia');
    const rescue = block('Rescate en equipo');
    await blockToggle('Cascadia').click();
    await cascadia.getByLabel('Ana', { exact: true }).fill('31');
    await cascadia.getByLabel('Bea', { exact: true }).fill('0');
    await blockToggle('Rescate en equipo').click();
    assert.equal(await rescue.getByLabel('Ana', { exact: true }).count(), 0);
    await rescue.getByLabel('Puntos del equipo', { exact: true }).fill('18,5');

    // Quitar y volver a elegir el cooperativo: vuelve vacío; el otro, intacto.
    await candidate('Rescate en equipo').click();
    await rescue.waitFor({ state: 'detached' });
    await candidate('Rescate en equipo').click();
    await blockToggle('Rescate en equipo')
        .getByText('Sin puntuación')
        .waitFor();
    await blockToggle('Cascadia').getByText('2 de 2 con puntos').waitFor();
    assert.equal(
        await cascadia.getByLabel('Ana', { exact: true }).inputValue(),
        '31',
    );

    // Error en el segundo bloque, plegado: se abre ese y no el otro.
    await blockToggle('Rescate en equipo').click();
    await rescue.getByLabel('Puntos del equipo', { exact: true }).fill('7,777');
    await blockToggle('Rescate en equipo').click();
    await blockToggle('Cascadia').click();
    await page
        .getByRole('button', { name: /^Registrar/ })
        .last()
        .click();
    await expectFocusedInvalid(
        rescue.getByLabel('Puntos del equipo', { exact: true }),
    );
    assert.equal(
        await blockToggle('Rescate en equipo').getAttribute('aria-expanded'),
        'true',
    );
    assert.equal(
        await blockToggle('Cascadia').getAttribute('aria-expanded'),
        'false',
    );
    await rescue.getByLabel('Puntos del equipo', { exact: true }).fill('-4');
    console.log(
        'Votación: bloques independientes y error en el bloque correcto',
    );

    await page
        .getByRole('button', { name: /^Registrar/ })
        .last()
        .click();
    await page.waitForURL((url) => !url.pathname.endsWith('/register-play'));
    // Victoria y derrota del equipo se ven igual en todas partes: sin
    // icono, verde y rojo.
    const badgeLooks = {};
    // En Inicio solo salen las cinco últimas partidas, que aquí no son
    // cooperativas: se comprueban las que haya. Partidas y Grupo las tienen.
    for (const [url, required] of [
        ['/plays', true],
        ['/group', true],
        ['/dashboard', false],
    ]) {
        await page.goto(url);
        await page.locator('main').waitFor();
        const badges = page.locator('[data-team-result]');
        if (required) await badges.first().waitFor();
        for (const badge of await badges.all()) {
            const look = await badge.evaluate((el) => {
                const style = getComputedStyle(el);
                return {
                    result: el.dataset.teamResult,
                    icons: el.querySelectorAll('svg').length,
                    look: [
                        style.backgroundColor,
                        style.color,
                        style.borderRadius,
                        style.fontWeight,
                        style.fontSize,
                    ].join(' '),
                };
            });
            assert.equal(look.icons, 0, `${url}: icono en ${look.result}`);
            badgeLooks[look.result] ??= look.look;
            assert.equal(
                look.look,
                badgeLooks[look.result],
                `${url}: ${look.result}`,
            );
        }
    }
    assert.ok(badgeLooks.won && badgeLooks.lost, JSON.stringify(badgeLooks));
    // Derrota en rojo (tono 17–27 en oklch), no en gris.
    assert.match(badgeLooks.lost, /^oklch\(\S+ \S+ (1[7-9]|2\d)\.\d+\)/);
    console.log('Victoria y derrota del equipo: mismo aspecto en todas partes');
    await page.goto('/plays');
    const playCard = (name) =>
        page.locator('article').filter({ hasText: name }).first();
    await playCard('Rescate en equipo').waitFor();
    assert.deepEqual(
        (
            await playCard('Cascadia')
                .locator('[data-play-score]')
                .allInnerTexts()
        ).map((text) => text.replace(/\s+/g, ' ').trim()),
        ['31 puntos', '0 puntos'],
    );
    assert.equal(
        await playCard('Cascadia').locator('[data-team-score]').count(),
        0,
    );
    assert.equal(
        await playCard('Rescate en equipo')
            .locator('[data-play-score]')
            .count(),
        0,
    );
    assert.equal(
        (
            await playCard('Rescate en equipo')
                .locator('[data-team-score]')
                .innerText()
        )
            .replace(/\s+/g, ' ')
            .trim(),
        'Equipo: -4 puntos',
    );
    console.log('Historial: cada juego con sus puntos');

    // Estadísticas en la ficha del juego: sobre todo el historial, por
    // versión, con el jugador que se elija y los puntos del equipo aparte.
    await page.goto(`/games/${extra.dixit}`);
    // Las votaciones se crean desde la sesión: la ficha del juego solo
    // ofrece registrar la partida y editar.
    await page.getByRole('link', { name: 'Registrar partida' }).waitFor();
    await page
        .getByRole('link', { name: 'Editar', exact: true })
        .first()
        .waitFor();
    assert.equal(
        await page.locator('main a[href^="/polls/create"]').count(),
        0,
    );
    await page.goto('/statistics');
    const repescar = page.locator('section').filter({
        has: page.getByRole('heading', { name: 'Para repescar' }),
    });
    await repescar.waitFor();
    assert.equal(await repescar.locator('a[href^="/polls/create"]').count(), 0);
    console.log('Ficha del juego y Estadísticas: sin «Nueva votación»');
    await page.goto(`/games/${extra.dixit}`);
    const stats = page.locator('[data-game-score-stats]');
    const individual = stats.locator('[data-score-individual]');
    const tile = (label) =>
        individual.locator('dl > div').filter({ hasText: label }).first();
    await stats.waitFor();
    await page.locator('[data-score-player]').selectOption({ label: 'Ana' });
    // Ana: 18, 24, 0, 27, —, 31, 29 → media 21,5; 6 de 7 con puntos.
    assert.match(await tile('Máxima').innerText(), /31[\s\S]*13 jun 2026/);
    assert.match(await tile('Mínima').innerText(), /\b0\b[\s\S]*14 mar 2026/);
    assert.match(await tile('Media').innerText(), /21,5/);
    assert.match(await tile('Con puntos').innerText(), /6\s+de 7 partidas/);
    const records = individual.locator('[data-score-records]');
    assert.match(
        await records.innerText(),
        /Más alta\s*31\s*— Ana \(13 jun 2026\), Bea \(11 jul 2026\)/,
    );
    assert.match(await records.innerText(), /Más baja\s*-3\s*— Bea/);

    // La gráfica se recorre con el teclado y da cada partida.
    const chart = individual.locator('svg[role="img"]');
    await chart.focus();
    await page.keyboard.press('Home');
    await individual.getByText('10 ene 2026').first().waitFor();
    assert.match(
        await individual.locator('[aria-live="polite"]').innerText(),
        /18 puntos\s*10 ene 2026/,
    );
    await page.keyboard.press('ArrowRight');
    assert.match(
        await individual.locator('[aria-live="polite"]').innerText(),
        /24 puntos/,
    );
    console.log('Ficha: máxima, mínima, media, récords con empate y gráfica');

    // Otra persona, desde la lista; y la expansión, aparte.
    await individual
        .locator('[data-score-player-row]')
        .filter({ hasText: 'Bea' })
        .click();
    assert.match(await tile('Mínima').innerText(), /-3/);
    await stats.getByRole('radio', { name: 'Con Odisea' }).click();
    assert.match(await tile('Máxima').innerText(), /38/);
    assert.match(await tile('Con puntos').innerText(), /2\s+de 2 partidas/);
    console.log('Ficha: otro jugador y la expansión por separado');

    await page.goto(`/games/${extra.cooperative}`);
    const team = page.locator('[data-score-team]');
    await team.waitFor();
    assert.equal(await page.locator('[data-score-individual]').count(), 0);
    // -4 (desde la votación), 12, 4, 15; la perdida sin puntos no cuenta.
    assert.match(
        await team
            .locator('dl > div')
            .filter({ hasText: 'Con puntos' })
            .innerText(),
        /4\s+de 5 partidas/,
    );
    assert.match(
        await team
            .locator('dl > div')
            .filter({ hasText: 'Mínima' })
            .innerText(),
        /-4/,
    );
    console.log('Ficha: puntos del equipo aparte');

    // Historial largo: la gráfica muestra las 60 últimas y la media de
    // todas queda por encima de su escala: no se dibuja fuera, se dice.
    // Con letra al 150 % y números enormes nada se sale de su caja.
    await page.goto(`/games/${extra.ledger}`);
    await page.evaluate(() => {
        document.documentElement.style.fontSize = '150%';
    });
    const ledger = page.locator('[data-score-individual]');
    await ledger.waitFor();
    assert.equal(await page.locator('[data-score-team]').count(), 0);
    assert.match(
        await ledger.locator('[data-score-mean]').innerText(),
        /^↑?\s*Media histórica [\d.]+,\d+, por encima de la gráfica$/,
    );
    assert.equal(
        await ledger.locator('svg[role="img"] line[stroke-dasharray]').count(),
        0,
    );
    assert.match(await ledger.innerText(), /La gráfica muestra las últimas 60/);

    const inside = async (inner, outer) => {
        const [a, b] = [await inner.boundingBox(), await outer.boundingBox()];
        assert.ok(
            a.x >= b.x - 1 && a.x + a.width <= b.x + b.width + 1,
            `${JSON.stringify(a)} fuera de ${JSON.stringify(b)}`,
        );
    };
    await stats.getByRole('radio', { name: 'Con Auditoría' }).click();
    assert.match(await tile('Máxima').innerText(), /98\.765\.432,1/);
    for (const box of await ledger.locator('dl > div').all()) {
        assert.ok(
            await box.evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
            await box.innerText(),
        );
    }
    const frame = ledger.locator('figure > div').first();
    await ledger.locator('svg[role="img"]').focus();
    for (const key of ['Home', 'ArrowRight', 'End']) {
        await page.keyboard.press(key);
        const readout = ledger.locator('[aria-live="polite"]');
        assert.match(await readout.innerText(), /98\.765\.432,1|5 puntos/);
        await inside(readout, frame);
    }
    console.log('Ficha: media histórica fuera de escala y números enormes');
});
