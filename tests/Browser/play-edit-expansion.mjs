// Editar una partida con expansión, cambiar de juego y volver al original:
// la expansión vuelve con los ganadores y los puntos, también en las
// cooperativas, y no se pierde al guardar. Si se quitó a propósito antes
// de cambiar, sigue quitada. Y desmarcar a alguien por error y volver a
// marcarle no le quita sus puntos ni la victoria.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { baseURL, launch, login, mobile, newPage, run } from './browser.mjs';

const extra = JSON.parse(
    execFileSync('php', ['tests/Browser/play-edit-expansion-seed.php'], {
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

    const expansion = page.locator('#edit-play-expansion');
    const selectedExpansion = () =>
        expansion.evaluate((select) =>
            select.selectedOptions[0]?.textContent.trim(),
        );
    const chooseGame = async (name) => {
        await page.getByRole('button', { name: 'Cambiar juego' }).click();
        await page
            .locator('label')
            .filter({ has: page.locator('input[type="radio"][data-game-id]') })
            .filter({ hasText: name })
            .first()
            .click();
    };
    const openEdit = async (id) => {
        await page.goto(`/plays/${id}/edit`);
        await expansion.waitFor();
    };
    const save = async () => {
        await page.getByRole('button', { name: 'Guardar cambios' }).click();
        await page.waitForURL((url) => url.pathname === '/plays');
    };
    const scoreOf = (name) =>
        page.locator('[data-play-scores]').getByLabel(name, { exact: true });

    // Competitiva: A → B → A, cambiar solo la nota, guardar y reabrir.
    await openEdit(extra.competitive);
    assert.equal(await selectedExpansion(), 'Toscana');
    await chooseGame('Mercaderes');
    assert.equal(await selectedExpansion(), 'Sin expansión');
    await chooseGame('Viñedos');
    assert.equal(await selectedExpansion(), 'Toscana');
    await page.getByLabel(/Notas/).fill('Solo cambio la nota');
    await save();
    await openEdit(extra.competitive);
    assert.equal(await selectedExpansion(), 'Toscana');
    assert.equal(await scoreOf('Ana').inputValue(), '31');
    assert.equal(
        await page
            .locator('section')
            .filter({ hasText: /Ganadores|¿Quién ganó\?/ })
            .getByRole('button', { name: 'Ana' })
            .last()
            .getAttribute('aria-pressed'),
        'true',
    );
    console.log('Competitiva: A → B → A conserva expansión, ganadora y puntos');

    // Desmarcar a una participante por error y volver a marcarla recupera
    // sus puntos y que ganó; guardar no los pierde.
    const participant = (name) =>
        page
            .locator('label')
            .filter({ has: page.locator('input[type="checkbox"]') })
            .filter({ hasText: new RegExp(`^\\s*${name}\\s*✓?\\s*$`) })
            .first();
    const anaWins = () =>
        page
            .locator('section')
            .filter({ hasText: /Ganadores|¿Quién ganó\?/ })
            .getByRole('button', { name: 'Ana' })
            .last()
            .getAttribute('aria-pressed');
    await participant('Ana').click();
    assert.equal(await scoreOf('Ana').count(), 0);
    await participant('Ana').click();
    assert.equal(await scoreOf('Ana').inputValue(), '31');
    assert.equal(await anaWins(), 'true');
    await save();
    await openEdit(extra.competitive);
    assert.equal(await scoreOf('Ana').inputValue(), '31');
    assert.equal(await anaWins(), 'true');
    console.log('Participante desmarcada y vuelta a marcar: puntos y victoria');

    // Cooperativa: lo mismo con el resultado y los puntos del equipo.
    await openEdit(extra.cooperative);
    assert.equal(await selectedExpansion(), 'Laboratorio');
    await chooseGame('Isla hundida');
    assert.equal(await selectedExpansion(), 'Sin expansión');
    await chooseGame('Brote');
    assert.equal(await selectedExpansion(), 'Laboratorio');
    await save();
    await openEdit(extra.cooperative);
    assert.equal(await selectedExpansion(), 'Laboratorio');
    assert.equal(
        await page
            .locator('[data-play-scores]')
            .getByLabel('Puntos del equipo', { exact: true })
            .inputValue(),
        '12',
    );
    assert.equal(
        await page
            .getByRole('radio', { name: 'Hemos ganado' })
            .first()
            .isChecked(),
        true,
    );
    console.log(
        'Cooperativa: A → B → A conserva expansión, resultado y puntos',
    );

    // Quitada a propósito antes de cambiar: al volver sigue sin expansión.
    await openEdit(extra.removed);
    await expansion.selectOption({ label: 'Sin expansión' });
    await chooseGame('Mercaderes');
    await chooseGame('Viñedos');
    assert.equal(await selectedExpansion(), 'Sin expansión');
    await save();
    await openEdit(extra.removed);
    assert.equal(await selectedExpansion(), 'Sin expansión');
    console.log('Quitada a propósito: sigue quitada tras A → B → A');
});
