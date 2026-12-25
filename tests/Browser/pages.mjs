// Recorre todas las pantallas en el móvil, en claro y oscuro y con letra
// grande, y comprueba que no hay errores, que nada se sale por los lados ni
// se monta encima de otro texto y que axe no encuentra fallos.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import {
    baseURL,
    launch,
    login,
    mobile,
    newPage,
    run,
    seed,
} from './browser.mjs';

const axe = readFileSync(
    createRequire(import.meta.url).resolve('axe-core/axe.min.js'),
    'utf8',
);
const browser = await launch();
const errors = [];
const problems = [];

// Letra del sistema al 100 % y muy grande, como la usan algunos amigos.
const fontScales = [100, 150];

const ownerPages = [
    '/dashboard',
    '/meetups',
    '/meetups/create',
    `/meetups/${seed.meetup}`,
    `/meetups/${seed.meetup}/edit`,
    `/meetups/${seed.draftMeetup}`,
    '/polls',
    '/polls/create',
    '/plays',
    '/plays/create',
    '/games',
    '/games/create',
    `/games/${seed.game}`,
    `/games/${seed.game}/edit`,
    '/collections',
    '/discover',
    '/players',
    '/players/create',
    `/players/${seed.player}`,
    `/players/${seed.player}/edit`,
    '/statistics',
    '/statistics/games',
    '/statistics/decisions',
    '/settings/profile',
    '/settings/appearance',
];
const guestPages = [
    ...Object.values(seed.guestLinks),
    `/catalog/${seed.catalog}`,
    `/catalog/${seed.catalog}/games/${seed.game}`,
];

/** Fallos de maquetación: desbordes laterales y textos solapados. */
function layoutProblems() {
    const width = document.documentElement.clientWidth;
    const found = [];
    const label = (el) =>
        (el.textContent || el.tagName).trim().replace(/\s+/g, ' ').slice(0, 40);

    if (document.documentElement.scrollWidth > width + 1) {
        const wide = [...document.querySelectorAll('body *')].find(
            (el) => el.getBoundingClientRect().right > width + 1,
        );
        found.push(`se sale por la derecha: «${wide ? label(wide) : '?'}»`);
    }

    const visible = (el) => {
        for (let node = el; node; node = node.parentElement) {
            const style = getComputedStyle(node);
            if (
                style.display === 'none' ||
                style.visibility === 'hidden' ||
                style.opacity === '0' ||
                node.classList.contains('sr-only')
            ) {
                return false;
            }
        }
        return true;
    };
    // Lo que va fijo o pegado al borde (barras, botones de guardar) pasa por
    // encima del contenido al desplazar: no cuenta como solape.
    const pinned = (el) => {
        for (let node = el; node; node = node.parentElement) {
            if (['fixed', 'sticky'].includes(getComputedStyle(node).position)) {
                return true;
            }
        }
        return false;
    };
    // Parte visible del texto: un texto recortado con «…» mide su ancho
    // completo aunque solo se vea hasta el borde de su caja.
    const clip = (el, rect) => {
        let { left, right, top, bottom } = rect;
        for (let node = el; node; node = node.parentElement) {
            const style = getComputedStyle(node);
            if (
                style.overflowX !== 'visible' ||
                style.overflowY !== 'visible'
            ) {
                const box = node.getBoundingClientRect();
                if (style.overflowX !== 'visible') {
                    left = Math.max(left, box.left);
                    right = Math.min(right, box.right);
                }
                if (style.overflowY !== 'visible') {
                    top = Math.max(top, box.top);
                    bottom = Math.min(bottom, box.bottom);
                }
            }
        }
        return { left, right, top, bottom };
    };
    const texts = [];
    for (const el of document.querySelectorAll('body *')) {
        const ownText = [...el.childNodes].some(
            (node) => node.nodeType === 3 && node.textContent.trim(),
        );
        if (
            !ownText ||
            el.closest('svg, nav, [data-sidebar], [role=dialog]') ||
            el.closest('details:not([open]) > :not(summary)') ||
            pinned(el) ||
            !visible(el)
        ) {
            continue;
        }
        // Solo su propio texto: el oculto para lectores de pantalla de sus
        // hijos se mide aparte (y se descarta por sr-only).
        const rects = [...el.childNodes]
            .filter((node) => node.nodeType === 3 && node.textContent.trim())
            .flatMap((node) => {
                const range = document.createRange();
                range.selectNodeContents(node);
                return [...range.getClientRects()];
            })
            .map((rect) => clip(el, rect))
            .filter(
                (rect) =>
                    rect.right - rect.left > 1 && rect.bottom - rect.top > 1,
            );
        if (rects.length) {
            texts.push({ el, rects });
        }
    }
    const overlap = (a, b) =>
        a.left < b.right - 2 &&
        b.left < a.right - 2 &&
        a.top < b.bottom - 2 &&
        b.top < a.bottom - 2;
    for (let i = 0; i < texts.length; i++) {
        for (let j = i + 1; j < texts.length; j++) {
            const [a, b] = [texts[i], texts[j]];
            if (a.el.contains(b.el) || b.el.contains(a.el)) {
                continue;
            }
            const hit = a.rects.find((r) => b.rects.some((s) => overlap(r, s)));
            if (hit) {
                const y = Math.round(hit.top + window.scrollY);
                found.push(
                    `«${label(a.el)}» se monta sobre «${label(b.el)}» (a ${y} px)`,
                );
            }
        }
    }
    return found;
}

async function accessibilityProblems(page) {
    await page.addScriptTag({ content: axe });
    return page.evaluate(async () => {
        const result = await window.axe.run(document, {
            runOnly: ['wcag2a', 'wcag2aa', 'best-practice'],
        });
        return result.violations.map(
            (v) => `axe ${v.id}: ${v.nodes[0].html.slice(0, 120)}`,
        );
    });
}

// La invitación inicial no basta: el catálogo se monta por completo al
// desplegar las propuestas. Comprueba los colores realmente pintados.
async function verifyProposalCatalog(page, scheme) {
    await page
        .getByRole('button', { name: 'Ver catálogo y mis propuestas' })
        .click();
    const picker = page.locator('#meetup-suggestions-picker');
    const cards = picker.locator('.catalog-premium-card');
    await cards.first().waitFor();
    const saveBar = picker.locator('.proposal-save-bar');
    const saveButton = saveBar.getByRole('button', {
        name: /Guardar propuestas/,
    });
    assert.ok(await saveButton.isDisabled());
    assert.equal(
        await saveBar.evaluate((el) => getComputedStyle(el).position),
        'static',
        'una barra sin cambios no puede tapar el catálogo al desplazar',
    );

    const surfaces = await picker.evaluate((root) => {
        const card = root.querySelector('.catalog-premium-card');
        const cover = card.querySelector('.catalog-premium-cover');
        const panel = root.querySelector('.catalog-premium-panel');
        const control = root.querySelector('#catalog-search');
        const toggle = root.querySelector('[aria-label="Qué juegos ver"]');
        const switchOff = toggle.querySelector('button[aria-pressed=false]');
        const results = root.querySelector('h3[aria-live]');
        const save = root.querySelector('.proposal-save-bar button');
        const heart = card.querySelector('.wishlist-heart > span');
        const parent = root.closest('section');
        const css = (el) => getComputedStyle(el);
        const probe = document.createElement('span');
        root.append(probe);
        const token = (name) => {
            probe.style.backgroundColor = `var(${name})`;
            return css(probe).backgroundColor;
        };
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const luminance = (color) => {
            ctx.clearRect(0, 0, 1, 1);
            ctx.fillStyle = color;
            ctx.fillRect(0, 0, 1, 1);
            return [...ctx.getImageData(0, 0, 1, 1).data]
                .slice(0, 3)
                .reduce((sum, channel, index) => {
                    const x = channel / 255;
                    const linear =
                        x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4;
                    return sum + linear * [0.2126, 0.7152, 0.0722][index];
                }, 0);
        };
        const contrast = (text, background) => {
            const a = luminance(text);
            const b = luminance(background);
            return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
        };
        const expectedCover = `linear-gradient(140deg, var(--accent), var(--card) 55%, var(--muted))`;
        probe.style.backgroundImage = expectedCover;
        const actual = {
            embedded: css(root).backgroundColor,
            panel: css(panel).backgroundColor,
            card: css(card).backgroundColor,
            control: css(control).backgroundColor,
            toggle: css(toggle).backgroundColor,
            cover: css(cover).backgroundImage,
            heart: css(heart).backgroundColor,
            expectedCard: token('--card'),
            expectedControl: token('--muted'),
            expectedCover: css(probe).backgroundImage,
            contrasts: [
                contrast(css(results).color, css(parent).backgroundColor),
                contrast(css(switchOff).color, css(toggle).backgroundColor),
                contrast(css(control).color, css(control).backgroundColor),
                contrast(css(save).color, css(save).backgroundColor),
            ],
        };
        probe.remove();
        return actual;
    });
    assert.equal(surfaces.embedded, 'rgba(0, 0, 0, 0)');
    if (scheme === 'dark') {
        assert.equal(surfaces.panel, surfaces.expectedCard);
        assert.equal(surfaces.card, surfaces.expectedCard);
        assert.equal(surfaces.control, surfaces.expectedControl);
        assert.equal(surfaces.toggle, surfaces.expectedControl);
        assert.equal(surfaces.cover, surfaces.expectedCover);
        assert.equal(surfaces.heart, surfaces.expectedCard);
    }
    assert.ok(
        surfaces.contrasts.every((ratio) => ratio >= 4.5),
        JSON.stringify(surfaces),
    );

    const candidate = picker
        .locator('input.catalog-proposal-check:not(:checked)')
        .first();
    const checkbox = picker.getByRole('checkbox', {
        name: await candidate.getAttribute('aria-label'),
        exact: true,
    });
    const label = checkbox.locator('xpath=ancestor::label');
    assert.equal((await label.innerText()).trim(), 'Proponer para esta sesión');
    await checkbox.check();
    assert.equal((await label.innerText()).trim(), 'Proponer para esta sesión');
    const selectedCard = checkbox.locator('xpath=ancestor::article');
    assert.ok(
        await selectedCard.evaluate((el) =>
            el.classList.contains('catalog-proposal-selected'),
        ),
    );
    assert.equal(
        await selectedCard.evaluate((el) => getComputedStyle(el).outlineWidth),
        '2px',
    );
    assert.equal(
        await saveBar.evaluate((el) => getComputedStyle(el).position),
        'sticky',
    );
    assert.ok(await saveButton.isEnabled());
    await checkbox.press('Space');
    assert.ok(!(await checkbox.isChecked()));
    assert.ok(await saveButton.isDisabled());
    assert.equal(
        await saveBar.evaluate((el) => getComputedStyle(el).position),
        'static',
    );

    // Revisa también el filtro desplegado y las fichas dentro de la sección.
    await picker.getByRole('button', { name: 'Más filtros' }).click();
    await picker.locator('#catalog-players').waitFor();
    assert.ok(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= innerWidth + 1,
        ),
    );
}

async function verifyDraftAttendance(page, scale) {
    const expand = page.getByRole('button', { name: 'Ver asistencia' });
    if (await expand.isVisible()) await expand.click();
    const button = page.getByRole('button', {
        name: 'Registrar asistencia de Amigo del catálogo',
    });
    await button.waitFor();
    const card = button.locator('xpath=ancestor::article');
    const before = await card.evaluate(
        (el) => el.getBoundingClientRect().height,
    );
    if (scale === 100) {
        assert.ok(before < 120, `Tarjeta de asistencia: ${before}px`);
    }
    await button.click();
    await card
        .getByRole('heading', { name: 'Asistencia de Amigo del catálogo' })
        .waitFor();
    assert.ok(
        (await card.evaluate((el) => el.getBoundingClientRect().height)) >
            before,
    );
    await card.getByRole('button', { name: 'Cancelar' }).click();
    assert.equal(
        await card.evaluate((el) => el.getBoundingClientRect().height),
        before,
        'cerrar el formulario no debe reservar una fila vacía',
    );
}

async function check(page, path, { scale, scheme, palette, axe: withAxe }) {
    const response = await page.goto(path);
    if (!response.ok()) {
        problems.push(`${path}: responde ${response.status()}`);
        return;
    }
    await page.waitForLoadState('networkidle');
    if (path === seed.guestLinks.Bea) {
        await verifyProposalCatalog(page, scheme);
    }
    if (path === `/meetups/${seed.draftMeetup}`) {
        await verifyDraftAttendance(page, scale);
    }
    if (palette === 'original' && scheme === 'dark') {
        // El catálogo y las invitaciones siguen el tema oscuro del móvil:
        // fondo oscuro y textos de marca lavanda (public-dark.css).
        const guest = await page.evaluate(() => {
            const root = document.querySelector(
                '.catalog-public-light, .clover-vote-premium, .meetup-public',
            );
            if (!root) return null;
            const style = getComputedStyle(root);
            return {
                ink: style.getPropertyValue('--brand-ink').trim(),
                background: style.backgroundColor,
            };
        });
        if (guest !== null) {
            assert.equal(guest.ink, '#b9aaef');
            assert.equal(guest.background, 'rgb(20, 18, 27)');
        }
    }
    if (scheme === 'dark') {
        // Las escalas públicas salen de la paleta de html, sin duplicar
        // sus colores. Comprueba los 198 tonos y el regreso a la escala
        // original bajo una superficie con texto blanco.
        const mismatches = await page.evaluate(() => {
            const guest = document.querySelector(
                '.catalog-public-light, .clover-vote-premium, .meetup-public',
            );
            if (!guest) return [];
            const surface = document.createElement('span');
            surface.className = 'text-white';
            const child = document.createElement('span');
            surface.append(child);
            guest.append(surface);
            try {
                const root = getComputedStyle(document.documentElement);
                const inverted = getComputedStyle(guest);
                const restored = getComputedStyle(child);
                const families = [
                    'zinc',
                    'violet',
                    'purple',
                    'orange',
                    'sky',
                    'red',
                    'lime',
                    'amber',
                    'green',
                    'emerald',
                    'pink',
                    'blue',
                    'teal',
                    'indigo',
                    'rose',
                    'yellow',
                    'fuchsia',
                    'cyan',
                ];
                const shades = [
                    50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950,
                ];
                const reversed = [
                    950, 900, 800, 700, 500, 400, 300, 200, 100, 50, 50,
                ];
                const errors = [];
                for (const family of families) {
                    for (const [index, shade] of shades.entries()) {
                        const key = `--color-${family}-${shade}`;
                        const source = `--color-${family}-${reversed[index]}`;
                        const original = root.getPropertyValue(key).trim();
                        const expected = root.getPropertyValue(source).trim();
                        if (
                            !original ||
                            !expected ||
                            inverted.getPropertyValue(key).trim() !==
                                expected ||
                            restored.getPropertyValue(key).trim() !== original
                        ) {
                            errors.push(key);
                        }
                    }
                }
                return errors;
            } finally {
                surface.remove();
            }
        });
        assert.deepEqual(mismatches, [], `Escalas públicas: ${path}`);
    }
    const catalogControl = page
        .locator('.catalog-public-light .catalog-premium-control:enabled')
        .first();
    if ((await catalogControl.count()) && (await catalogControl.isVisible())) {
        await page.keyboard.press('Tab');
        await catalogControl.focus();
        await page.waitForFunction(() => {
            const el = document.activeElement;
            if (!el?.matches('.catalog-premium-control:focus-visible')) {
                return false;
            }
            const style = getComputedStyle(el);
            const probe = document.createElement('span');
            probe.style.color = 'var(--brand-ink)';
            el.parentElement.append(probe);
            const expected = getComputedStyle(probe).color;
            probe.remove();
            return (
                style.outlineStyle === 'solid' &&
                style.outlineColor === expected &&
                style.borderTopColor === expected
            );
        });
        await catalogControl.evaluate((el) => el.blur());
    }
    const found = await page.evaluate(layoutProblems);
    if (withAxe) {
        found.push(...(await accessibilityProblems(page)));
    }
    for (const problem of found) {
        problems.push(
            `${path} (${palette}, ${scheme}, letra ${scale} %): ${problem}`,
        );
    }
    if (found.length && process.env.BROWSER_SHOTS) {
        const name = `${path.replace(/\W+/g, '-').slice(0, 60)}-${scheme}-${scale}`;
        await page.screenshot({
            path: `${process.env.BROWSER_SHOTS}/${name}.png`,
            fullPage: true,
        });
    }
}

async function selectPalette(palette) {
    // Solo toca la cuenta de la base temporal de las pruebas (seed.php).
    const context = await browser.newContext({
        ...mobile,
        baseURL,
        colorScheme: 'light',
    });
    try {
        const page = await newPage(context, errors);
        await login(page, 'clover@example.test');
        await page.goto('/settings/appearance');
        const signature = page.getByRole('button', {
            name: /Clover Signature/,
        });
        const alternative = page.getByRole('button', { name: /Calm Blue/ });
        await signature.waitFor();
        const preview = page.getByRole('group', {
            name: 'Modo de la vista previa',
        });
        await preview.getByRole('button', { name: 'Oscuro' }).click();
        assert.equal(
            await signature
                .getByText('Nueva votación', { exact: true })
                .evaluate((el) => getComputedStyle(el).backgroundColor),
            'rgb(102, 81, 193)',
        );
        assert.equal(
            await alternative
                .getByText('Nueva votación', { exact: true })
                .evaluate((el) => getComputedStyle(el).backgroundColor),
            'rgb(20, 101, 107)',
        );
        const choice = palette === 'original' ? signature : alternative;
        if ((await choice.getAttribute('aria-pressed')) !== 'true') {
            await choice.click();
            await page
                .getByRole('button', { name: 'Aplicar interfaz' })
                .click();
            await page.waitForFunction(
                (expected) =>
                    document.documentElement.dataset.uiPalette === expected,
                palette,
            );
        }
        await page.reload();
        assert.equal(
            await page.locator('html').getAttribute('data-ui-palette'),
            palette,
        );
    } finally {
        await context.close();
    }
}

async function verifyPalette(page, scheme, palette) {
    const actual = await page.evaluate(() => {
        const root = document.documentElement;
        const css = getComputedStyle(root);
        const value = (name) => css.getPropertyValue(name).trim();
        const meta = document.getElementById('clover-signature-theme');
        return {
            palette: root.dataset.uiPalette,
            dark: root.classList.contains('dark'),
            brand: value('--brand'),
            highlight: value('--highlight'),
            hero: value('--hero-end'),
            page: getComputedStyle(document.body).backgroundColor,
            theme: meta.content,
            media: meta.media,
        };
    });
    assert.equal(actual.palette, palette);
    assert.equal(actual.dark, scheme === 'dark');
    if (palette === 'original') {
        const dark = scheme === 'dark';
        assert.equal(actual.brand, dark ? '#6651c1' : '#5945b6');
        assert.equal(actual.highlight, '#d8e69b');
        assert.equal(actual.hero, '#463475');
        assert.equal(
            actual.page,
            dark ? 'rgb(20, 18, 27)' : 'rgb(251, 250, 253)',
        );
        assert.equal(actual.theme, dark ? '#14121b' : '#fbfafd');
        assert.equal(actual.media, 'all');
    } else {
        assert.equal(actual.brand, '#14656b');
        assert.equal(actual.highlight, '#efc28f');
        assert.equal(actual.hero, '#14656b');
        assert.equal(
            actual.page,
            scheme === 'dark' ? 'rgb(10, 10, 10)' : 'rgb(255, 255, 255)',
        );
        assert.equal(actual.media, 'not all');
    }
}

// Una segunda sesión nunca queda detrás del historial en móvil.
async function verifyUpcomingMeetups(page) {
    const upcoming = page.getByRole('region', { name: 'Más sesiones' });
    const later = upcoming.locator(
        `a[href="/meetups/${seed.draftMeetup}?from=dashboard"]`,
    );
    await later.waitFor();
    assert.match(await later.innerText(), /18:00/);
    const meetupOrder = await upcoming.evaluate((el) => {
        const hero = document.querySelector('.dashboard-hero');
        const wishlist = document.querySelector('.dashboard-wishlist-actions');
        return {
            afterHero: !!(
                hero?.compareDocumentPosition(el) &
                Node.DOCUMENT_POSITION_FOLLOWING
            ),
            beforeWishlist: !!(
                el.compareDocumentPosition(wishlist) &
                Node.DOCUMENT_POSITION_FOLLOWING
            ),
            top: el.getBoundingClientRect().top,
            heroBottom: hero.getBoundingClientRect().bottom,
        };
    });
    assert.ok(meetupOrder.afterHero && meetupOrder.beforeWishlist);
    assert.ok(meetupOrder.top >= meetupOrder.heroBottom);
    assert.ok(meetupOrder.top - meetupOrder.heroBottom < 64);
    assert.equal(
        await upcoming
            .getByRole('link', { name: 'Ver todas' })
            .getAttribute('href'),
        '/meetups?ver=todas',
    );

    // «Ver todas» muestra todas aunque el último filtro fuera Historial;
    // al volver a Sesiones de otro modo se recupera el que se eligió.
    const dashboardUrl = page.url();
    await page.goto(new URL('/meetups', dashboardUrl).href);
    const filters = page.getByRole('group', { name: 'Filtrar sesiones' });
    await filters.getByRole('button', { name: /Historial/ }).click();
    await page.goto(dashboardUrl);
    await upcoming.getByRole('link', { name: 'Ver todas' }).click();
    await page.waitForURL(/\/meetups\?ver=todas$/);
    assert.equal(
        await filters
            .getByRole('button', { name: /Todas/ })
            .getAttribute('aria-pressed'),
        'true',
    );
    await filters.getByRole('button', { name: /Historial/ }).click();
    await page.goto(new URL('/meetups', dashboardUrl).href);
    assert.equal(
        await filters
            .getByRole('button', { name: /Historial/ })
            .getAttribute('aria-pressed'),
        'true',
    );
    await filters.getByRole('button', { name: /Todas/ }).click();
    await page.goto(dashboardUrl);
}

// La tarjeta real, no una réplica, y el botón flotante conservan sus acciones
// con ambos temas y con la letra grande del dispositivo.
async function verifySignatureDetails(page, scheme, scale) {
    await page.waitForLoadState('networkidle');
    const hero = page.locator('.dashboard-hero');
    const next = hero.locator('.dashboard-hero-step');
    await next.waitFor();
    assert.equal(
        await next.evaluate((el) => getComputedStyle(el).boxShadow),
        'none',
    );
    assert.equal(
        await next.evaluate((el) => getComputedStyle(el).borderTopWidth),
        '1px',
    );
    assert.match(
        await hero
            .getByRole('link', { name: 'Ver sesión' })
            .getAttribute('href'),
        /^\/meetups\/\d+\?from=dashboard$/,
    );
    const wishlist = page.locator('.dashboard-wishlist-actions');
    const positions = await wishlist.evaluate((el) =>
        [...el.querySelectorAll('a')].map((link) => {
            const rect = link.getBoundingClientRect();
            return { top: rect.top, height: rect.height, width: rect.width };
        }),
    );
    assert.equal(positions.length, 2);
    assert.ok(
        positions.every(({ height, width }) => height >= 44 && width >= 44),
    );
    if (scale === 150) {
        assert.ok(positions[1].top > positions[0].top);
    } else {
        assert.equal(positions[0].top, positions[1].top);
    }

    await page.evaluate(() => {
        const main = document.querySelector('main[data-slot="sidebar-inset"]');
        if (
            main &&
            main.scrollHeight > main.clientHeight + 1 &&
            ['auto', 'scroll'].includes(getComputedStyle(main).overflowY)
        ) {
            main.scrollTo(0, main.scrollHeight);
        } else {
            window.scrollTo(0, document.documentElement.scrollHeight);
        }
    });
    const button = page.getByRole('button', { name: 'Volver al inicio' });
    await button.waitFor();
    const actual = await button.evaluate((el) => {
        const rect = el.getBoundingClientRect();
        const ring = el.querySelector('.clover-scroll-top-progress');
        return {
            width: rect.width,
            height: rect.height,
            surface: getComputedStyle(el, '::before').backgroundColor,
            stroke: getComputedStyle(ring).stroke,
            thickness: getComputedStyle(ring).strokeWidth,
            offset: Number(ring.getAttribute('stroke-dashoffset')),
        };
    });
    assert.ok(actual.width >= 44 && actual.height >= 44);
    assert.equal(actual.thickness, '1.75px');
    assert.equal(
        actual.surface,
        scheme === 'dark' ? 'rgb(33, 29, 43)' : 'rgb(255, 255, 255)',
    );
    assert.equal(
        actual.stroke,
        scheme === 'dark' ? 'rgb(225, 236, 176)' : 'rgb(89, 69, 182)',
    );
    assert.ok(actual.offset < 2 * Math.PI * 20);
    if (scale === 150) {
        await button.press('Enter');
    } else {
        await button.click();
    }
    await button.waitFor({ state: 'hidden' });
    await page.waitForFunction(() => {
        const main = document.querySelector('main[data-slot="sidebar-inset"]');
        return window.scrollY < 2 && (!main || main.scrollTop < 2);
    });
}

async function sweep(scheme, scale, palette) {
    const context = await browser.newContext({
        ...mobile,
        baseURL,
        colorScheme: scheme,
    });
    await context.addInitScript((size) => {
        document.addEventListener('DOMContentLoaded', () => {
            document.documentElement.style.fontSize = `${size}%`;
        });
    }, scale);
    const page = await newPage(context, errors);
    const options = { scale, scheme, palette, axe: scale === 100 };

    for (const path of guestPages) {
        await check(page, path, options);
    }
    await login(page, 'clover@example.test');
    await page.goto('/dashboard');
    await verifyPalette(page, scheme, palette);
    await verifyUpcomingMeetups(page);
    if (palette === 'original') {
        await verifySignatureDetails(page, scheme, scale);
    }
    // Votaciones y partidas que dejaron las pruebas anteriores.
    await page.goto('/polls');
    const polls = await page
        .locator('a[href*="/polls/"]')
        .evaluateAll((links) => [
            ...new Set(
                links
                    .map((link) => new URL(link.href).pathname)
                    .filter((path) => /^\/polls\/\d+$/.test(path)),
            ),
        ]);
    for (const path of [...ownerPages, ...polls]) {
        await check(page, path, options);
    }
    await context.close();
    console.log(
        `Pantallas en ${palette}, ${scheme}, letra ${scale} %: revisadas`,
    );
}

await run(browser, errors, async () => {
    // Las dos paletas reales con tema del sistema claro y oscuro.
    for (const palette of ['original', 'calm-blue']) {
        await selectPalette(palette);
        for (const scheme of ['light', 'dark']) {
            for (const scale of fontScales) {
                await sweep(scheme, scale, palette);
            }
        }
    }
    if (problems.length) {
        throw new Error(`Fallos en pantallas:\n${problems.join('\n')}`);
    }
});
