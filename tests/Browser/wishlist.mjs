// «Me apetece jugar»: guardar desde el catálogo sin sesión, filtrar, abrir la
// ficha y volver, encontrarlo en las propuestas de la sesión sin que
// proponer cambie la lista, y pasarlo a la cuenta al iniciar sesión.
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
const catalog = `/catalog/${seed.catalog}`;
const storageKey = 'clover:me-apetece:v1';

const heart = (page, name) =>
    page.getByRole('button', { name: `Me apetece jugar a ${name}` });
const pressed = async (locator, value) =>
    assert.equal(await locator.getAttribute('aria-pressed'), String(value));
const localIds = (page) =>
    page.evaluate((key) => {
        const raw = localStorage.getItem(key);
        return raw ? JSON.parse(raw).items.map((item) => item.id) : [];
    }, storageKey);

await run(browser, errors, async () => {
    const context = await browser.newContext({ ...mobile, baseURL });
    const page = await newPage(context, errors);
    let wishlistRequests = 0;
    page.on('request', (request) => {
        if (request.url().includes('/me-apetece')) wishlistRequests++;
    });

    // El corazón responde aunque las portadas aún no hayan llegado, y las
    // portadas siguen siendo diferidas a partir de la tercera.
    const covers = [];
    await page.route('**/apple-touch-icon.png', (route) => covers.push(route));
    await page.goto(catalog, { waitUntil: 'domcontentloaded' });
    await heart(page, 'Dixit').click();
    await pressed(heart(page, 'Dixit'), true);
    await page.getByText('Se guarda en este dispositivo.').waitFor();
    assert.equal(new URL(page.url()).pathname, catalog);
    const loading = await page
        .locator('img[id^="catalog-cover-"]')
        .evaluateAll((images) =>
            images.map((image) => [image.loading, image.complete]),
        );
    assert.deepEqual(
        loading.map(([mode]) => mode),
        ['eager', 'eager', 'lazy', 'lazy'],
    );
    assert.ok(
        loading.some(([, complete]) => !complete),
        'alguna portada sigue cargando al pulsar',
    );
    await heart(page, 'Dixit').click();
    await pressed(heart(page, 'Dixit'), false);
    await page.unroute('**/apple-touch-icon.png');
    for (const route of covers) await route.continue();

    // Con animaciones (lo habitual en Android), la portada que carga late con
    // un filtro: el corazón tiene que seguir por encima del enlace de la ficha.
    const animated = await browser.newContext({
        ...mobile,
        reducedMotion: 'no-preference',
        baseURL,
    });
    const moving = await newPage(animated, errors);
    const held = [];
    await moving.route('**/apple-touch-icon.png', (route) => held.push(route));
    await moving.goto(catalog, { waitUntil: 'domcontentloaded' });
    const dixit = heart(moving, 'Dixit');
    await dixit.waitFor();
    assert.equal(
        await moving
            .locator('.catalog-premium-cover')
            .first()
            .evaluate((cover) => getComputedStyle(cover).animationName),
        'cover-wait',
        'la portada está esperando con la animación',
    );
    await dixit.scrollIntoViewIfNeeded();
    const box = await dixit.boundingBox();
    const point = { x: box.x + box.width / 2, y: box.y + box.height / 2 };
    assert.equal(
        await moving.evaluate(({ x, y }) => {
            const hit = document.elementFromPoint(x, y);
            return (
                hit?.closest('button')?.getAttribute('aria-label') ??
                `${hit?.tagName} ${hit?.getAttribute('aria-label')}`
            );
        }, point),
        'Me apetece jugar a Dixit',
        'lo que hay bajo el dedo es el corazón',
    );
    await moving.mouse.click(point.x, point.y);
    await pressed(dixit, true);
    assert.equal(new URL(moving.url()).pathname, catalog);
    await moving.unroute('**/apple-touch-icon.png');
    for (const route of held) await route.continue();
    await animated.close();

    // Sin sesión: se guarda en el dispositivo, sin abrir la ficha.
    await page.goto(catalog);
    assert.equal(
        await page.getByRole('link', { name: /Volver a Inicio/i }).count(),
        0,
    );
    await heart(page, 'Azul').click();
    await pressed(heart(page, 'Azul'), true);
    assert.equal(new URL(page.url()).pathname, catalog);
    assert.deepEqual(await localIds(page), [seed.game]);

    await page.reload();
    await pressed(heart(page, 'Azul'), true);
    await pressed(heart(page, 'Cascadia'), false);

    // Filtro personal combinado con la búsqueda.
    await page.getByRole('button', { name: 'Me apetece (1)' }).click();
    await page.getByRole('heading', { name: 'Azul', level: 3 }).waitFor();
    assert.equal(
        await page.getByRole('heading', { name: 'Cascadia', level: 3 }).count(),
        0,
    );
    // La cabecera y el contador hablan de la lista, no de todo el catálogo.
    await page
        .getByRole('heading', { name: 'Me apetece jugar', exact: true })
        .waitFor();
    await page.getByText('1 juego en tu lista').waitFor();
    await page.getByRole('searchbox').first().fill('cascadia');
    await page
        .getByText('Ninguno de tus juegos coincide con estos filtros')
        .waitFor();
    await page
        .getByRole('heading', { name: 'Me apetece jugar, filtrados' })
        .waitFor();
    await page.getByText('0 de 1 en tu lista').waitFor();
    // Dos salidas distintas: quitar filtros (sigue en la lista) o buscar en
    // todo el catálogo (sale de la lista y conserva la búsqueda).
    await page
        .getByRole('button', { name: 'Buscar en todo el catálogo' })
        .waitFor();
    await page
        .getByRole('button', { name: 'Quitar filtros de tu lista' })
        .click();
    await page.getByRole('heading', { name: 'Azul', level: 3 }).waitFor();
    await pressed(page.getByRole('button', { name: 'Me apetece (1)' }), true);
    await page
        .getByRole('heading', { name: 'Me apetece jugar', exact: true })
        .waitFor();
    await page.getByRole('searchbox').first().fill('cascadia');
    await page
        .getByRole('button', { name: 'Buscar en todo el catálogo' })
        .click();
    await page.getByRole('heading', { name: 'Cascadia', level: 3 }).waitFor();
    await page.getByRole('heading', { name: 'Resultados filtrados' }).waitFor();
    await page.getByRole('searchbox').first().fill('');
    await page.getByRole('button', { name: 'Me apetece (1)' }).click();
    await page.getByRole('heading', { name: 'Azul', level: 3 }).waitFor();

    // Ficha y vuelta: la ficha comparte el estado y el filtro se conserva.
    await page.locator(`#catalog-card-link-${seed.game}`).click();
    await page.getByRole('button', { name: 'En mi lista' }).waitFor();
    await page.goBack();
    await page.getByRole('button', { name: 'Me apetece (1)' }).waitFor();
    await pressed(page.getByRole('button', { name: 'Me apetece (1)' }), true);
    assert.equal(wishlistRequests, 0, 'sin sesión no hay peticiones');
    console.log('Azul guardado en el dispositivo y filtrado');

    // Propuestas de la sesión: Bea confirma y encuentra Azul en su lista.
    await page.goto(seed.guestLinks.Bea);
    await page.getByText('¡Hola, Bea!').waitFor();
    const activities = page.locator('fieldset');
    for (let i = 0; i < (await activities.count()); i++) {
        await activities
            .nth(i)
            .locator('label', { hasText: /^\s*Sí\s*$/ })
            .click();
    }
    await page.getByRole('button', { name: 'Confirmar mi asistencia' }).click();
    await page.getByText('¡Respuesta guardada!').waitFor();
    await page
        .getByRole('button', { name: 'Ver catálogo y mis propuestas' })
        .click();
    const onlySaved = page.getByRole('button', {
        name: 'Me apetece (1)',
    });
    await onlySaved.waitFor();
    await pressed(onlySaved, true);
    assert.equal(
        await page
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
            .isChecked(),
        false,
    );
    await page.getByRole('button', { name: 'Ver ficha de Azul' }).click();
    await page.getByText('Todavía no hay una descripción.').waitFor();
    await page.getByRole('button', { name: 'Cerrar ficha' }).click();
    // Un toque marca en el borrador los juegos de «Me apetece».
    await page
        .getByRole('button', { name: 'Proponer mis «Me apetece» (1)' })
        .click();
    assert.ok(
        await page
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
            .isChecked(),
    );
    await page.getByText('Lo propones tú').waitFor();
    assert.equal(
        await page
            .getByRole('button', { name: /Proponer mis «Me apetece»/ })
            .count(),
        0,
        'ya no queda nada por añadir',
    );
    assert.equal(
        await page
            .getByRole('checkbox', {
                name: 'Proponer para esta sesión: Cascadia',
            })
            .count(),
        0,
    );
    // Cambiar el filtro no pierde la propuesta pendiente.
    await page.getByRole('button', { name: 'Todos (4)' }).click();
    await page
        .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
        .waitFor();
    assert.ok(
        await page
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
            .isChecked(),
    );
    await page.getByRole('button', { name: 'Guardar propuestas (1)' }).click();
    await page.getByText('Propuestas guardadas.').waitFor();
    await page.getByText('Lo propones tú').waitFor();
    await pressed(heart(page, 'Azul'), true);
    await pressed(heart(page, 'Cascadia'), false);

    // Quitar de la lista no retira la propuesta.
    await heart(page, 'Azul').click();
    await pressed(heart(page, 'Azul'), false);
    assert.ok(
        await page
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
            .isChecked(),
    );
    await page.getByRole('button', { name: 'Deshacer' }).click();
    await pressed(heart(page, 'Azul'), true);
    assert.deepEqual(await localIds(page), [seed.game]);
    console.log('Azul aparece en las propuestas sin cambiar la lista');

    // Con sesión: se ofrece pasarlo a la cuenta, nunca se mezcla solo.
    await login(page, 'clover@example.test');
    await page.goto('/dashboard');
    await page.getByRole('heading', { name: 'Me apetece jugar' }).waitFor();
    await page.getByRole('link', { name: 'Todos los juegos' }).click();
    await page.getByRole('link', { name: /Volver a Inicio/i }).waitFor();
    assert.equal(new URL(page.url()).pathname, catalog);
    await page
        .getByText('Tienes 1 juego guardado en este dispositivo')
        .waitFor();
    await pressed(heart(page, 'Azul'), false);
    await page.getByRole('button', { name: 'Añadir a mi cuenta' }).click();
    await page
        .getByText('Añadido a «Me apetece jugar» en tu cuenta.')
        .waitFor();
    await pressed(heart(page, 'Azul'), true);
    assert.deepEqual(await localIds(page), []);

    const saved = page.waitForResponse(
        (response) =>
            response.request().method() === 'PUT' &&
            response.url().includes('/me-apetece/'),
    );
    await heart(page, 'Cascadia').click();
    assert.equal((await saved).status(), 200);
    await page.reload();
    await pressed(heart(page, 'Azul'), true);
    await pressed(heart(page, 'Cascadia'), true);
    console.log('La lista pasa a la cuenta al pedirlo');

    // «Volver al inicio» sigue funcionando con los corazones en las tarjetas.
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await page.getByRole('button', { name: 'Volver al inicio' }).click();
    await page.waitForFunction(() => window.scrollY === 0);

    // El organizador tiene exactamente el mismo acceso que sus amigos.
    await page.getByRole('link', { name: /Volver a Inicio/i }).click();
    await page.getByRole('link', { name: 'Mi lista' }).click();
    const ownerFilter = page.getByRole('button', { name: 'Me apetece (2)' });
    await ownerFilter.waitFor();
    await pressed(ownerFilter, true);
    await pressed(heart(page, 'Azul'), true);
    await pressed(heart(page, 'Cascadia'), true);
    assert.equal(await heart(page, 'Dixit').count(), 0);
    await page.getByRole('link', { name: /Volver a Inicio/i }).click();
    await page.getByRole('heading', { name: 'Me apetece jugar' }).waitFor();
    assert.equal(new URL(page.url()).pathname, '/dashboard');
    console.log('El organizador abre su lista desde Inicio');

    // Una pestaña abierta antes de cerrar sesión no puede cambiar la lista:
    // se deshace el cambio y se avisa. (Sin registrar errores: el 401 es
    // la respuesta esperada.)
    const staleTab = await context.newPage();
    await staleTab.goto(catalog);
    await pressed(heart(staleTab, 'Azul'), true);

    // Al cerrar sesión, la lista de la cuenta no queda en el dispositivo.
    await page.evaluate(async () => {
        const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1];
        await fetch('/logout', {
            method: 'POST',
            headers: { 'X-XSRF-TOKEN': decodeURIComponent(token) },
        });
    });
    await heart(staleTab, 'Azul').click();
    await staleTab.getByText('Tu sesión ha caducado').waitFor();
    await pressed(heart(staleTab, 'Azul'), true);
    await staleTab.close();

    await page.goto(catalog);
    assert.equal(
        await page.getByRole('link', { name: /Volver a Inicio/i }).count(),
        0,
    );
    await pressed(heart(page, 'Azul'), false);
    await pressed(heart(page, 'Cascadia'), false);
    await page.getByRole('button', { name: 'Me apetece (0)' }).waitFor();
    console.log('Tras cerrar sesión no queda la lista de la cuenta');

    // El amigo entra directamente desde Inicio, sin tener que abrir un enlace
    // externo. Su lista sigue siendo independiente de la del organizador.
    const friendContext = await browser.newContext({ ...mobile, baseURL });
    const friend = await newPage(friendContext, errors);
    await login(friend, 'favoritos@example.test');
    await friend.getByRole('heading', { name: 'Me apetece jugar' }).waitFor();
    await friend.getByRole('link', { name: 'Todos los juegos' }).click();
    await heart(friend, 'Azul').waitFor();
    assert.equal(new URL(friend.url()).pathname, catalog);
    await pressed(heart(friend, 'Azul'), false);
    await pressed(heart(friend, 'Cascadia'), false);

    const friendSaved = friend.waitForResponse(
        (response) =>
            response.request().method() === 'PUT' &&
            response.url().includes('/me-apetece/'),
    );
    await heart(friend, 'Dixit').click();
    assert.equal((await friendSaved).status(), 200);
    await friend.getByRole('link', { name: /Volver a Inicio/ }).click();
    await friend.getByRole('link', { name: 'Mi lista' }).click();
    const personalFilter = friend.getByRole('button', {
        name: 'Me apetece (1)',
    });
    await personalFilter.waitFor();
    await pressed(personalFilter, true);
    await heart(friend, 'Dixit').waitFor();
    await pressed(heart(friend, 'Dixit'), true);
    assert.equal(await heart(friend, 'Azul').count(), 0);
    await friend.getByRole('link', { name: /Volver a Inicio/ }).click();
    await friend.getByRole('link', { name: 'Todos los juegos' }).click();
    await heart(friend, 'Azul').waitFor();
    await pressed(heart(friend, 'Dixit'), true);
    await friend.getByRole('link', { name: /Volver a Inicio/ }).click();
    await friend.getByRole('link', { name: 'Confirmar asistencia' }).click();
    await friend.getByText('¡Hola, Amigo del catálogo!').waitFor();
    const friendActivities = friend.locator('fieldset');
    for (let i = 0; i < (await friendActivities.count()); i++) {
        await friendActivities
            .nth(i)
            .locator('label', { hasText: /^\s*Sí\s*$/ })
            .click();
    }
    await friend
        .getByRole('button', { name: 'Confirmar mi asistencia' })
        .click();
    await friend.getByText('¡Respuesta guardada!').waitFor();
    await friend
        .getByRole('button', { name: 'Ver catálogo y mis propuestas' })
        .click();
    const friendFavorites = friend.getByRole('button', {
        name: 'Me apetece (1)',
    });
    await friendFavorites.waitFor();
    await pressed(friendFavorites, true);
    await heart(friend, 'Dixit').waitFor();
    assert.equal(
        await friend
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Dixit' })
            .isChecked(),
        false,
    );
    assert.equal(await heart(friend, 'Azul').count(), 0);

    // La misma tarjeta, con la lista personal intacta y un borrador de propuestas.
    await friend
        .getByRole('button', { name: 'Proponer mis «Me apetece» (1)' })
        .click();
    await friend.getByRole('button', { name: 'Todos (4)' }).click();
    assert.equal(
        await friend
            .locator('.catalog-premium-card')
            .first()
            .getByRole('heading', { level: 3 })
            .innerText(),
        'Dixit',
    );
    await friend
        .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
        .check();
    await pressed(heart(friend, 'Azul'), false);
    await friend
        .getByRole('button', { name: 'Guardar propuestas (2)' })
        .click();
    await friend.getByText('Propuestas guardadas.').waitFor();
    await friend.reload();
    await friend
        .getByRole('button', { name: 'Ver catálogo y mis propuestas' })
        .click();
    await friend.getByRole('button', { name: 'Todos (4)' }).click();
    assert.ok(
        await friend
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Azul' })
            .isChecked(),
    );
    assert.ok(
        await friend
            .getByRole('checkbox', { name: 'Proponer para esta sesión: Dixit' })
            .isChecked(),
    );
    await pressed(heart(friend, 'Azul'), false);
    await pressed(heart(friend, 'Dixit'), true);

    await friendContext.close();
    console.log(
        'El amigo propone desde el mismo catálogo sin cambiar su lista personal',
    );
});
