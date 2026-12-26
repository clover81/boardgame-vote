import assert from 'node:assert/strict';
import test from 'node:test';
import {
    ACCOUNT_HEADER,
    accountVisitHeaders,
    currentPageAccount,
    notePageAccount,
} from '../../resources/js/lib/account-guard.ts';

await test('la visita lleva la cuenta de la página de origen', () => {
    notePageAccount({ props: { auth: { user: { id: 7 } } } });

    assert.equal(currentPageAccount(), '7');
    assert.deepEqual(accountVisitHeaders({}), {
        headers: { [ACCOUNT_HEADER]: '7' },
    });
});

await test('conserva las cabeceras propias de la visita', () => {
    notePageAccount({ props: { auth: { user: { id: 7 } } } });

    assert.deepEqual(accountVisitHeaders({ headers: { 'X-Otra': 'sí' } }), {
        headers: { 'X-Otra': 'sí', [ACCOUNT_HEADER]: '7' },
    });
});

await test('sin cuenta en la página (invitado, enlaces públicos) no se añade nada', () => {
    notePageAccount({ props: { auth: { user: null } } });
    assert.deepEqual(accountVisitHeaders({ headers: { A: 'b' } }), {});

    notePageAccount({ props: {} });
    assert.equal(currentPageAccount(), null);

    notePageAccount(undefined);
    assert.equal(currentPageAccount(), null);
});

await test('al volver atrás a una página de otra cuenta, manda la de esa página', () => {
    notePageAccount({ props: { auth: { user: { id: 2 } } } });
    // Restaurada desde el historial: pintada para la cuenta 1.
    notePageAccount({ props: { auth: { user: { id: 1 } } } });

    assert.equal(currentPageAccount(), '1');
});
