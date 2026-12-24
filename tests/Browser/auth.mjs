// Acceso en el móvil: contraseña con «Recordarme», alta y uso de una clave
// de acceso (con un autenticador virtual) y verificación en dos pasos.
import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import {
    baseURL,
    launch,
    login,
    mobile,
    newPage,
    password,
    run,
    seed,
} from './browser.mjs';

const browser = await launch();
const errors = [];

const remembered = async (context) =>
    (await context.cookies()).some((cookie) =>
        cookie.name.startsWith('remember_web'),
    );

const leftLogin = (page) =>
    page.waitForURL(
        (url) => !['/login', '/two-factor-challenge'].includes(url.pathname),
    );

/** Código TOTP de 6 cifras (RFC 6238) para un secreto en base32. */
function totp(secret) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret]
        .map((c) => alphabet.indexOf(c).toString(2).padStart(5, '0'))
        .join('');
    const key = Buffer.from(
        bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)),
    );
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const hash = createHmac('sha1', key).update(counter).digest();
    const offset = hash[hash.length - 1] & 15;
    return String((hash.readUInt32BE(offset) & 0x7fffffff) % 1e6).padStart(
        6,
        '0',
    );
}

// Recoge la entrada desde antes de montar Vue; no depende de la velocidad de carga.
async function swingPage(page, url, label, animated) {
    await page.addInitScript(() => {
        window.swingSamples = [];
        new MutationObserver(() => {
            for (const card of document.querySelectorAll('.is-swinging')) {
                const transform = card.style.transform;
                const angle = transform.match(/rotate\(([-.0-9]+)deg\)/);
                if (angle) {
                    window.swingSamples.push({
                        label: card.getAttribute('aria-label'),
                        angle: Number(angle[1]),
                        overflow:
                            document.documentElement.scrollWidth >
                            document.documentElement.clientWidth,
                    });
                }
            }
        }).observe(document, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['class', 'style'],
        });
    });

    await page.goto(url);
    const splash = page.locator('#clover-launch');
    assert.equal(
        await splash.evaluate((el) => getComputedStyle(el).display),
        'none',
    );
    assert.equal(
        await page.locator('#clover-launch-theme').getAttribute('media'),
        'not all',
    );
    const card = page.getByRole('region', { name: label });
    await card.waitFor();
    await card.locator('.badge-slot').waitFor();
    await page.waitForFunction(() =>
        [
            ...document.querySelectorAll('img[src="/icons/signature-192.png"]'),
        ].some((image) => image.complete && image.naturalWidth === 192),
    );
    await page.waitForFunction(() => !document.querySelector('.is-swinging'));

    const samples = await page.evaluate(() => window.swingSamples);
    if (animated) {
        assert.ok(
            samples.some(({ angle }) => angle < -4),
            'sin entrada',
        );
        assert.ok(
            samples.some(({ angle }) => angle > 0.5),
            'sin rebote',
        );
        assert.ok(samples.every((sample) => sample.label === label));
        assert.ok(samples.every((sample) => !sample.overflow));
    } else {
        assert.deepEqual(samples, [], 'movimiento reducido no respetado');
    }
    assert.equal(await card.evaluate((el) => el.style.transform), '');
}

// La pantalla de arranque se muestra solo en la app instalada. Retenemos los
// módulos para ver el estado anterior al montaje y los liberamos inmediatamente.
async function signatureLaunch(animated, failSafe = false) {
    const context = await browser.newContext({
        ...mobile,
        baseURL,
        userAgent: failSafe
            ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'
            : 'Mozilla/5.0 (Linux; Android 17; SM-S948B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/144.0.0.0 Mobile Safari/537.36',
        reducedMotion: animated ? 'no-preference' : 'reduce',
    });
    let release;
    const modules = new Promise((resolve) => {
        release = resolve;
    });
    try {
        const page = await newPage(context, errors);
        await page.addInitScript(
            ({ ios }) => {
                if (ios) {
                    Object.defineProperty(navigator, 'standalone', {
                        value: true,
                        configurable: true,
                    });
                } else {
                    // CDP no admite emular display-mode. Simulamos exclusivamente
                    // la señal del sistema, no el CSS ni el ciclo de vida de Vue.
                    const original = window.matchMedia.bind(window);
                    window.matchMedia = (query) =>
                        original(
                            query === '(display-mode: standalone)'
                                ? '(min-width: 0px)'
                                : query,
                        );
                }
            },
            { ios: failSafe },
        );
        await page.route('**/build/assets/*.js', async (route) => {
            await modules;
            await route.continue();
        });

        await page.goto('/login', { waitUntil: 'commit' });
        const splash = page.locator('#clover-launch');
        await splash.waitFor({ state: 'visible' });
        assert.equal(await splash.getAttribute('aria-hidden'), 'true');
        assert.equal(
            await page.locator('html').getAttribute('data-clover-standalone'),
            '',
        );
        assert.equal(
            await splash.evaluate((el) => getComputedStyle(el).pointerEvents),
            'none',
        );
        const theme = page.locator('#clover-launch-theme');
        assert.equal(await theme.getAttribute('media'), 'all');
        assert.equal(
            await theme.getAttribute('content'),
            failSafe ? '#100c17' : '#17161e',
        );
        assert.equal(
            await page
                .locator('html')
                .getAttribute('data-clover-launch-android'),
            failSafe ? null : '',
        );
        assert.equal(
            await splash.evaluate((el) => getComputedStyle(el).backgroundColor),
            failSafe ? 'rgb(16, 12, 23)' : 'rgb(23, 22, 30)',
        );
        const icon = splash.locator('.clover-launch-icon');
        const surround = await icon.evaluate((el) => {
            const style = getComputedStyle(el, '::before');
            return {
                width: parseFloat(style.width),
                radius: style.borderTopLeftRadius,
                background: style.backgroundColor,
            };
        });
        if (!failSafe) {
            assert.ok(Math.abs(surround.width - 270 * 0.88) < 1);
            assert.equal(surround.radius, '40%');
            assert.equal(surround.background, 'rgb(16, 12, 23)');
        }
        const mark = splash.locator('.clover-signature-motion');
        // Comprobamos la identidad real del primer fotograma, no solo el nombre
        // del fichero. El PNG está integrado: la pantalla no necesita pedirlo.
        const embedded = await mark.evaluate(
            (el) => getComputedStyle(el, '::before').backgroundImage,
        );
        const original = await page.request.get('/icons/signature-192.png');
        assert.ok(original.ok());
        assert.equal(
            embedded,
            `url("data:image/png;base64,${(await original.body()).toString('base64')}")`,
        );
        const geometry = await mark.evaluate((el, android) => {
            const rect = el.getBoundingClientRect();
            return {
                width: rect.width,
                centered:
                    Math.abs(rect.left + rect.width / 2 - innerWidth / 2) < 1 &&
                    Math.abs(
                        rect.top +
                            rect.height / 2 -
                            innerHeight / 2 -
                            (android ? 4 : 0),
                    ) < 1,
            };
        }, !failSafe);
        assert.equal(geometry.width, failSafe ? 224 : 270);
        assert.equal(geometry.centered, true);
        await page.locator('html').evaluate((el) => {
            el.style.fontSize = '150%';
        });
        assert.equal(
            await mark.evaluate((el) => el.getBoundingClientRect().width),
            geometry.width,
        );
        await page.locator('html').evaluate((el) => {
            el.style.fontSize = '';
        });
        assert.equal(
            await mark.evaluate(
                (el) => getComputedStyle(el, '::after').animationName,
            ),
            animated ? 'clover-launch-orbit' : 'none',
        );
        assert.equal(
            await mark.evaluate(
                (el) => getComputedStyle(el, '::before').transform,
            ),
            'none',
        );
        if (animated) {
            // El primer fotograma coincide con la pose del sistema; el
            // giro comienza tras parte del fundido nativo y no mueve el fondo.
            const orbit = await mark.evaluate((el) => {
                const animation = el
                    .getAnimations({ subtree: true })
                    .find((a) => a.animationName === 'clover-launch-orbit');
                const delay = animation.effect.getTiming().delay;
                animation.pause();
                animation.currentTime = 0;
                const firstFrame = getComputedStyle(el, '::after').transform;
                animation.currentTime = delay / 2;
                const duringHandoff = getComputedStyle(el, '::after').transform;
                animation.play();
                return { delay, firstFrame, duringHandoff };
            });
            assert.equal(orbit.delay, 160);
            assert.equal(orbit.firstFrame, 'matrix(1, 0, 0, 1, 0, 0)');
            assert.equal(orbit.duringHandoff, orbit.firstFrame);
            await page.waitForFunction(() => {
                const mark = document.querySelector(
                    '#clover-launch .clover-signature-motion',
                );
                const matrix = getComputedStyle(mark, '::after').transform;
                return (
                    matrix !== 'none' && matrix !== 'matrix(1, 0, 0, 1, 0, 0)'
                );
            });
        }
        if (failSafe) {
            // Si el módulo no responde, la cubierta se retira por CSS.
            await splash.waitFor({ state: 'hidden', timeout: 8000 });
            assert.equal(await splash.getAttribute('data-ready'), null);
            // Tampoco queda bloqueado el color de las barras si Vue no monta.
            await page.waitForFunction(
                () =>
                    document.getElementById('clover-launch-theme').media ===
                    'not all',
            );
        }
        release();
        await page.locator('#email').waitFor();
        await page.waitForFunction(() =>
            document.getElementById('clover-launch').hasAttribute('data-ready'),
        );
        await splash.waitFor({ state: 'hidden' });
        await page.waitForFunction(
            () =>
                document.getElementById('clover-launch-theme').media ===
                'not all',
        );
        assert.equal(await theme.getAttribute('media'), 'not all');
        assert.equal(
            await page.locator('html').getAttribute('data-clover-launching'),
            null,
        );
        if (animated) {
            // Aunque Vue cargue rápido, la cubierta conserva el mínimo total.
            const elapsed = await mark.evaluate(
                (el) =>
                    el
                        .getAnimations({ subtree: true })
                        .find((a) => a.animationName === 'clover-launch-orbit')
                        ?.currentTime,
            );
            assert.ok(typeof elapsed === 'number' && elapsed >= 430);
        }
        await page.locator('#email').fill('clover@example.test');
    } finally {
        release();
        await context.close();
    }
}

await run(browser, errors, async () => {
    for (const animated of [true, false]) {
        await signatureLaunch(animated);
    }
    await signatureLaunch(false, true);
    console.log(
        'Arranque Signature: continuidad, app instalada, movimiento reducido y retirada de emergencia',
    );

    // También se comprueba la animación real del formulario, con la preferencia
    // normal de Android y con movimiento reducido.
    for (const animated of [true, false]) {
        const swingContext = await browser.newContext({
            ...mobile,
            baseURL,
            reducedMotion: animated ? 'no-preference' : 'reduce',
        });
        const signIn = await newPage(swingContext, errors);
        await swingPage(
            signIn,
            '/login',
            'Formulario de inicio de sesión',
            animated,
        );
        const registration = await newPage(swingContext, errors);
        await swingPage(
            registration,
            seed.registrationLink,
            'Formulario de registro',
            animated,
        );
        await registration.locator('#name').fill('Mi nombre');
        assert.equal(await registration.locator('.is-swinging').count(), 0);
        await swingContext.close();
    }
    console.log('Balanceo y movimiento reducido: acceso y registro');

    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    const cdp = await context.newCDPSession(page);
    await cdp.send('WebAuthn.enable');
    await cdp.send('WebAuthn.addVirtualAuthenticator', {
        options: {
            protocol: 'ctap2',
            transport: 'internal',
            hasResidentKey: true,
            hasUserVerification: true,
            isUserVerified: true,
            automaticPresenceSimulation: true,
        },
    });

    // «Recordarme» viene marcada: la sesión no se cierra con el navegador.
    await login(page, 'clover@example.test');
    assert.ok(await remembered(context), 'Falta la sesión recordada');

    // Seguridad pide confirmar la contraseña antes de entrar.
    await page.goto('/settings/security');
    await page.waitForURL(/confirm-password/);
    await page.locator('input[type=password]').fill(password);
    await page.locator('form button[type=submit]').click();
    await page.waitForURL((url) => url.pathname === '/settings/security');

    await page.getByRole('button', { name: 'Añadir clave de acceso' }).click();
    await page.locator('#passkey-name').fill('Móvil de prueba');
    // Si el servidor rechaza el alta, se muestra lo que envió el navegador
    // (una credencial del autenticador virtual) para poder reproducirlo.
    const registration = page.waitForRequest(
        (request) =>
            request.method() === 'POST' &&
            new URL(request.url()).pathname === '/user/passkeys',
    );
    await page.getByRole('button', { name: 'Registrar clave' }).click();
    const request = await registration;
    const response = await request.response();
    if (response.status() >= 400) {
        console.error(
            browser.version(),
            response.status(),
            await response.text(),
        );
        console.error(request.postData());
    }
    await page.getByText('Móvil de prueba').waitFor();
    console.log('Clave de acceso registrada');

    // Sin sesión, se entra con la clave y también queda recordada.
    await context.clearCookies();
    await page.goto('/login');
    await page
        .getByRole('button', { name: 'Acceder con clave de acceso' })
        .click();
    await leftLogin(page);
    assert.equal(new URL(page.url()).pathname, '/dashboard');
    assert.ok(await remembered(context), 'La clave no recuerda la sesión');
    console.log('Acceso con clave de acceso');

    // Cuenta con verificación en dos pasos: pide el código y lo acepta.
    const twoFactor = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await twoFactor.goto('/login');
    await twoFactor.locator('#email').fill('dos-pasos@example.test');
    await twoFactor.locator('#password').fill(password);
    await twoFactor
        .getByRole('button', { name: 'Iniciar sesión', exact: true })
        .click();
    await twoFactor.waitForURL(/two-factor-challenge/);
    await twoFactor.locator('input:not([type=hidden])').first().click();
    await twoFactor.keyboard.type(totp(seed.twoFactorSecret));
    await twoFactor.getByRole('button', { name: 'Continuar' }).click();
    await leftLogin(twoFactor);
    assert.equal(new URL(twoFactor.url()).pathname, '/dashboard');
    console.log('Acceso con verificación en dos pasos');
});
