import assert from 'node:assert/strict';
import test from 'node:test';
import { problemReportHref } from '../../resources/js/lib/problem-report.ts';

await test('el aviso lleva la página desde la que se abre', () => {
    assert.equal(
        problemReportHref('/plays/12/edit?back=%2Fplays'),
        '/settings/problema?desde=%2Fplays%2F12%2Fedit%3Fback%3D%252Fplays',
    );
});

await test('desde la propia página de avisos no se apunta a sí misma', () => {
    assert.equal(
        problemReportHref('/settings/problema?desde=%2Fplays'),
        '/settings/problema',
    );
});
