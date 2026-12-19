// El invitado responde a la quedada desde su enlace personal en el móvil y
// el organizador ve la respuesta y el comentario.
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
const comment = 'Llego a las seis y cuarto';

await run(browser, errors, async () => {
    const guest = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await guest.goto(seed.guestLinks.Ana);
    await guest.getByText('¡Hola, Ana!').waitFor();

    const activities = guest.locator('fieldset');
    const answers = ['Sí', 'No'];
    for (let i = 0; i < (await activities.count()); i++) {
        await activities
            .nth(i)
            .locator('label', {
                hasText: new RegExp(`^\\s*${answers[i]}\\s*$`),
            })
            .click();
    }
    await guest.locator('#meetup-comment').fill(comment);
    await guest
        .getByRole('button', { name: 'Confirmar mi asistencia' })
        .click();
    await guest.getByText('¡Respuesta guardada!').waitFor();
    console.log('Ana ha confirmado su asistencia');

    // Al volver al enlace sigue su respuesta, con el comentario.
    await guest.reload();
    await guest.getByText('Tu respuesta', { exact: true }).waitFor();
    await guest.getByText(comment).waitFor();

    const owner = await newPage(
        await browser.newContext({ ...mobile, baseURL }),
        errors,
    );
    await login(owner, 'clover@example.test');
    await owner.goto(`/meetups/${seed.meetup}`);
    await owner.getByText('1 confirmado', { exact: true }).waitFor();
    await owner.getByText(comment).waitFor();
    console.log('El organizador ve la respuesta de Ana');
});
