import test from 'node:test';
import assert from 'node:assert/strict';
import { isBggRateLimitMessage } from '../../resources/js/lib/bgg-errors.ts';

void test('reconoce los mensajes de límite de BGG', () => {
    for (const message of [
        'BGG está limitando temporalmente las consultas (HTTP 429). Espera unos minutos.',
        'Error BGG HTTP 429.',
        'Error consultando BGG: HTTP 429',
        'BoardGameGeek está limitando las consultas (HTTP 429). Podrás reintentarlo en aproximadamente 15 minutos.',
    ]) {
        assert.equal(isBggRateLimitMessage(message), true, message);
    }
});

void test('un 429 que no es el código HTTP no es un límite de BGG', () => {
    for (const message of [
        'Se han añadido 400 juegos, pero en BGG quedan unos 429 más. Vuelve a sincronizar para seguir: lo ya añadido no se repite.',
        'Error importando juegos BGG: 14290 (Juego) sin nombre',
        'BGG ha respondido con HTTP 4290',
        'BGG ha respondido con HTTP 500',
    ]) {
        assert.equal(isBggRateLimitMessage(message), false, message);
    }
});
