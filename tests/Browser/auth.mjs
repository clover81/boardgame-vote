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
    const card = page.getByRole('region', { name: label });
    await card.waitFor();
    await card.locator('.badge-slot').waitFor();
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

await run(browser, errors, async () => {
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
