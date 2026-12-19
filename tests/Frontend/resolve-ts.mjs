// Permite que las pruebas importen módulos de resources/js que, como en
// Vite, importan otros módulos relativos sin la extensión .ts.
import { register } from 'node:module';

register(
    'data:text/javascript,' +
        encodeURIComponent(`
export async function resolve(specifier, context, next) {
    try {
        return await next(specifier, context);
    } catch (error) {
        if (specifier.startsWith('.') && !/\\.[cm]?[jt]s$/.test(specifier)) {
            return next(specifier + '.ts', context);
        }
        throw error;
    }
}
`),
);
