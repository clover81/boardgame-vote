import test from 'node:test';
import assert from 'node:assert/strict';
import { shortExpansionName } from '../../resources/js/lib/expansion-name.ts';

void test('Quita el juego base cuando la expansión lo repite al principio', () => {
    assert.equal(
        shortExpansionName(
            'Star Wars: Outer Rim',
            'Star Wars: Outer Rim – Unfinished Business Expansion Pack',
        ),
        'Unfinished Business Expansion Pack',
    );
});

void test('Funciona aunque el juego tenga un subtítulo de edición', () => {
    assert.equal(
        shortExpansionName(
            'Star Wars: Outer Rim Edición Coleccionista Definitiva',
            'Star Wars: Outer Rim – Unfinished Business',
        ),
        'Unfinished Business',
    );
});

void test('Admite dos puntos y guion simple como separador', () => {
    assert.equal(
        shortExpansionName('Azul', 'Azul: Crystal Mosaic'),
        'Crystal Mosaic',
    );
    assert.equal(
        shortExpansionName('Cascadia', 'Cascadia - Landmarks'),
        'Landmarks',
    );
});

void test('Deja el nombre completo si no empieza por el juego', () => {
    assert.equal(
        shortExpansionName('Catan', 'Navegantes de Catan'),
        'Navegantes de Catan',
    );
    assert.equal(
        shortExpansionName('Star Wars: Outer Rim', 'Star Wars: Rebellion'),
        'Star Wars: Rebellion',
    );
});
