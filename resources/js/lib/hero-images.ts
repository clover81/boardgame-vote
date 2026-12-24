/*
 * Fotos de cabecera en varios anchos: el móvil descarga la pequeña (unos
 * 40 KB en vez de 220 KB) y el ordenador sigue recibiendo la original.
 */
export const catalogHero = {
    src: '/images/catalog-shelf-comic.webp',
    srcset: '/images/catalog-shelf-comic-640.webp 640w, /images/catalog-shelf-comic-960.webp 960w, /images/catalog-shelf-comic.webp 1672w',
} as const;

export const voteHero = {
    src: '/images/vote-shelf-comic.webp',
    srcset: '/images/vote-shelf-comic-640.webp 640w, /images/vote-shelf-comic-960.webp 960w, /images/vote-shelf-comic.webp 2000w',
} as const;

/** Las cabeceras ocupan el ancho del contenido, como mucho unos 1200 px. */
export const heroSizes = '(min-width: 1280px) 1200px, 100vw';
