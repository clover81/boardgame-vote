import assert from 'node:assert/strict';
import {
    baseURL,
    launch,
    mobile,
    newPage as appPage,
    password,
    run,
} from './browser.mjs';

const browser = await launch();
const errors = [];

async function newPage(permissions = []) {
    const context = await browser.newContext({ baseURL, permissions });
    return appPage(context, errors);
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

async function verifyRankedSelection(owner) {
    await owner.goto('/polls/create');
    await owner.locator('#poll-name').fill('Prueba del contorno del voto');
    for (const player of ['Ana', 'Bea']) {
        await button(owner, player).click();
    }
    for (const game of ['Azul', 'Cascadia', 'Dixit', 'Zendo']) {
        await owner.getByRole('checkbox', { name: new RegExp(game) }).check();
    }
    await owner.locator('#poll-ranking-slots').selectOption('3');
    await button(owner, 'Crear votación').click();
    await owner.waitForURL(/\/polls\/\d+/);
    await button(owner, 'Abrir votación').click();
    await button(owner, 'Copiar enlace de Ana').click();
    await button(owner, 'Copiado: enlace de Ana').waitFor();
    const url = await owner.evaluate(() => navigator.clipboard.readText());

    // El mismo voto sin enviar, en las dos paletas y temas. Se cambia el
    // atributo de la página de prueba, no la preferencia de la cuenta.
    for (const palette of ['original', 'calm-blue']) {
        for (const scheme of ['light', 'dark']) {
            for (const reducedMotion of ['no-preference', 'reduce']) {
                const context = await browser.newContext({
                    ...mobile,
                    baseURL,
                    colorScheme: scheme,
                    reducedMotion,
                });
                try {
                    const page = await appPage(context, errors);
                    await page.goto(url);
                    const cards = page.locator('.vote-candidate');
                    await cards.first().waitFor();
                    assert.equal(await cards.count(), 4);
                    await page.evaluate(
                        ({ palette, reducedMotion }) => {
                            document.documentElement.dataset.uiPalette =
                                palette;
                            if (reducedMotion === 'reduce') {
                                document.documentElement.style.fontSize =
                                    '150%';
                            }
                        },
                        { palette, reducedMotion },
                    );
                    assert.equal(
                        await page.locator('.vote-selection-glint').count(),
                        0,
                    );

                    const ranks = ['first', 'second', 'third'];
                    for (const [index, rank] of ranks.entries()) {
                        const card = cards.nth(index);
                        const choice = card.locator(
                            `button[data-vote-choice="${rank}"]`,
                        );
                        await choice.click();
                        await page.waitForFunction(
                            ({ index, rank }) =>
                                document
                                    .querySelectorAll('.vote-candidate')
                                    [index]?.getAttribute(
                                        'data-vote-choice',
                                    ) === rank,
                            { index, rank },
                        );
                        assert.equal(
                            await choice.getAttribute('aria-pressed'),
                            'true',
                        );
                        await card
                            .getByText(
                                [
                                    'Primera opción',
                                    'Segunda opción',
                                    'Tercera opción',
                                ][index],
                                { exact: true },
                            )
                            .waitFor();
                        const glint = card.locator('.vote-selection-glint');
                        if (reducedMotion === 'no-preference') {
                            await glint.waitFor({ state: 'attached' });
                            const motion = await glint.evaluate((el) => ({
                                animation: getComputedStyle(el, '::before')
                                    .animationName,
                                pointer: getComputedStyle(el).pointerEvents,
                            }));
                            assert.deepEqual(motion, {
                                animation: 'clover-selection-glint',
                                pointer: 'none',
                            });
                            await glint.waitFor({ state: 'detached' });
                        } else {
                            assert.equal(await glint.count(), 0);
                        }
                        // Color y contraste reales del contorno, el botón y
                        // la etiqueta, no solo nombres de clases.
                        const colors = await card.evaluate((el, rank) => {
                            const style = getComputedStyle(el);
                            const selected = el.querySelector(
                                'button[aria-pressed="true"]',
                            );
                            const badge =
                                el.querySelector('.vote-choice-badge');
                            const root = getComputedStyle(
                                document.documentElement,
                            );
                            const canvas = document.createElement('canvas');
                            canvas.width = canvas.height = 1;
                            const ctx = canvas.getContext('2d', {
                                willReadFrequently: true,
                            });
                            const rgb = (color) => {
                                ctx.clearRect(0, 0, 1, 1);
                                ctx.fillStyle = color;
                                ctx.fillRect(0, 0, 1, 1);
                                return [
                                    ...ctx.getImageData(0, 0, 1, 1).data,
                                ].slice(0, 3);
                            };
                            const luminance = (color) =>
                                rgb(color)
                                    .map((channel) => {
                                        const x = channel / 255;
                                        return x <= 0.04045
                                            ? x / 12.92
                                            : ((x + 0.055) / 1.055) ** 2.4;
                                    })
                                    .reduce(
                                        (sum, channel, i) =>
                                            sum +
                                            channel *
                                                [0.2126, 0.7152, 0.0722][i],
                                        0,
                                    );
                            const contrast = (a, b) => {
                                const l = [luminance(a), luminance(b)].sort(
                                    (a, b) => b - a,
                                );
                                return (l[0] + 0.05) / (l[1] + 0.05);
                            };
                            const buttonStyle = getComputedStyle(selected);
                            const badgeStyle = getComputedStyle(badge);
                            return {
                                edge: rgb(style.borderTopColor),
                                expected: rgb(
                                    root
                                        .getPropertyValue(`--vote-${rank}-edge`)
                                        .trim(),
                                ),
                                buttonEdge: rgb(buttonStyle.borderTopColor),
                                edgeRatio: contrast(
                                    style.borderTopColor,
                                    style.backgroundColor,
                                ),
                                buttonRatio: contrast(
                                    buttonStyle.color,
                                    buttonStyle.backgroundColor,
                                ),
                                badgeRatio: contrast(
                                    badgeStyle.color,
                                    badgeStyle.backgroundColor,
                                ),
                            };
                        }, rank);
                        assert.deepEqual(colors.edge, colors.expected);
                        assert.deepEqual(colors.buttonEdge, colors.expected);
                        assert.ok(
                            colors.edgeRatio >= 3,
                            JSON.stringify(colors),
                        );
                        assert.ok(
                            colors.buttonRatio >= 4.5,
                            JSON.stringify(colors),
                        );
                        assert.ok(
                            colors.badgeRatio >= 4.5,
                            JSON.stringify(colors),
                        );
                    }

                    // Quitar y reasignar una preferencia no deja contornos
                    // antiguos. El botón conserva su estado accesible.
                    const first = cards
                        .first()
                        .locator('button[data-vote-choice="first"]');
                    await first.click();
                    assert.equal(
                        await first.getAttribute('aria-pressed'),
                        'false',
                    );
                    assert.equal(
                        await cards.first().getAttribute('data-vote-choice'),
                        null,
                    );
                    const third = cards
                        .first()
                        .locator('button[data-vote-choice="third"]');
                    await third.click();
                    assert.equal(
                        await third.getAttribute('aria-pressed'),
                        'true',
                    );
                    assert.equal(
                        await cards.first().getAttribute('data-vote-choice'),
                        'third',
                    );
                    assert.equal(
                        await cards.nth(2).getAttribute('data-vote-choice'),
                        null,
                    );
                    assert.ok(
                        await page.evaluate(
                            () =>
                                document.documentElement.scrollWidth <=
                                document.documentElement.clientWidth + 1,
                        ),
                    );
                } finally {
                    await context.close();
                }
            }
        }
    }
    console.log(
        'Contorno del voto: dos paletas, dos temas y movimiento reducido verificados',
    );
}

async function test() {
    const owner = await newPage(['clipboard-read', 'clipboard-write']);
    await owner.goto('/polls/create');
    await owner.locator('#email').fill('clover@example.test');
    await owner.locator('#password').fill(password);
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
    // Con el ganador marcado, lo primero tras el juego es quién ganó; la
    // fecha, los participantes y las notas se resumen en una línea.
    await owner.getByRole('heading', { name: /¿Quién ganó\?/ }).waitFor();
    const summary = owner.locator('[data-play-details-summary]');
    assert.match(await summary.innerText(), /participantes · sin notas/);
    assert.equal(await owner.locator('#play-notes').isVisible(), false);
    const headings = await owner
        .locator('form h2')
        .evaluateAll((items) => items.map((item) => item.textContent.trim()));
    assert.ok(
        headings.findIndex((text) => text.startsWith('¿Quién ganó?')) <
            headings.indexOf('Fecha, participantes y notas'),
        headings.join(' | '),
    );
    await owner
        .getByRole('button', { name: 'Cambiar fecha, participantes o notas' })
        .click();
    assert.equal(
        await owner.evaluate(() => document.activeElement?.id),
        'play-date',
    );
    // Desmarcar al ganador por error y volver a marcarlo: sigue de ganador.
    const winnersSection = owner
        .locator('section')
        .filter({ has: owner.getByRole('heading', { name: /¿Quién ganó\?/ }) });
    await winnersSection.getByRole('button', { name: /^Ana/ }).click();
    const winnerButtons = winnersSection.locator(
        'button[aria-pressed="true"] span.font-semibold',
    );
    const winners = await winnerButtons.allInnerTexts();
    assert.deepEqual(winners, ['Ana']);
    const winnerCheckbox = owner
        .locator('#play-details label')
        .filter({ has: owner.locator('input[type="checkbox"]') })
        .filter({ hasText: new RegExp(`^\\s*${winners[0]}\\s*✓?\\s*$`) })
        .first();
    await winnerCheckbox.click();
    assert.equal(await winnerButtons.count(), 0);
    await winnerCheckbox.click();
    assert.deepEqual(await winnerButtons.allInnerTexts(), winners);
    console.log('Ganador desmarcado y vuelto a marcar: sigue de ganador');
    await winnersSection.getByRole('button', { name: /^Ana/ }).click();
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
    await verifyRankedSelection(owner);
}

await run(browser, errors, test);
