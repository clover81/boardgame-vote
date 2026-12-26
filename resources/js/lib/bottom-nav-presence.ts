/**
 * Marca <html> mientras haya una barra inferior montada, para que app.css
 * reserve su alto (html.has-app-bottom-nav).
 *
 * Antes era html:has(.app-bottom-nav): en las páginas sin barra (el catálogo
 * compartido), el navegador volvía a buscarla por toda la página con cada
 * cambio del DOM, y con cientos de fichas eso eran decenas de milisegundos
 * por cada una.
 */
const CLASS_NAME = 'has-app-bottom-nav';
let mounted = 0;

export function holdBottomNav(root: HTMLElement = document.documentElement) {
    mounted++;
    root.classList.add(CLASS_NAME);
    let released = false;

    return () => {
        if (released) return;
        released = true;
        mounted--;
        if (mounted === 0) root.classList.remove(CLASS_NAME);
    };
}
