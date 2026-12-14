/**
 * Un error de BGG por límite de consultas. Busca el código HTTP 429
 * completo: un número 429 cualquiera (una cantidad de juegos, un
 * identificador BGG) no lo es.
 */
export function isBggRateLimitMessage(message: string): boolean {
    return /\bHTTP 429\b|demasiadas peticiones|limitando temporalmente/i.test(
        message,
    );
}
