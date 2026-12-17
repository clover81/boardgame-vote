type Cover = {
    id: number;
    url: string;
    detail: boolean;
    x: number;
    y: number;
    width: number;
    transform: string;
};

let previous: Cover | undefined;
let expiry: number | undefined;
let flight: Animation | undefined;

const motionAllowed = () =>
    !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function tiltCover(event: PointerEvent) {
    if (event.pointerType !== 'mouse' || !motionAllowed()) return;

    const card = event.currentTarget as HTMLElement;
    const rect = card.getBoundingClientRect();
    const x = (event.clientX - rect.left) / rect.width - 0.5;
    const y = (event.clientY - rect.top) / rect.height - 0.5;

    card.style.setProperty('--cover-x', `${-8 * y}deg`);
    card.style.setProperty('--cover-y', `${8 * x}deg`);
}

export function resetTilt(event: PointerEvent) {
    const card = event.currentTarget as HTMLElement;
    card.style.removeProperty('--cover-x');
    card.style.removeProperty('--cover-y');
}

function measure(
    image: HTMLImageElement,
    id: number,
    detail: boolean,
): Cover | undefined {
    if (!image.naturalWidth || !image.complete || !motionAllowed()) return;

    const rect = image.getBoundingClientRect();
    const x = rect.left + rect.width / 2;
    const y = rect.top + rect.height / 2;
    if (!rect.width || !rect.height || y < 0 || y > window.innerHeight) return;

    // object-contain deja márgenes distintos según la proporción de la caja.
    const style = getComputedStyle(image);
    const width = Math.min(
        parseFloat(style.width),
        (parseFloat(style.height) * image.naturalWidth) / image.naturalHeight,
    );
    if (!width) return;

    return {
        id,
        detail,
        x,
        y,
        width,
        url: image.currentSrc,
        transform: style.transform,
    };
}

// Solo conservamos la geometría durante el cambio de página de Inertia.
export function leaveCover(
    image: HTMLImageElement | null,
    id: number,
    detail: boolean,
) {
    flight?.cancel();
    window.clearTimeout(expiry);
    previous = image ? measure(image, id, detail) : undefined;
    if (previous)
        expiry = window.setTimeout(() => {
            previous = undefined;
        }, 500);
}

export function enterCover(detail: boolean, gameId?: number) {
    const from = previous;
    previous = undefined;
    if (!from || from.detail === detail || (detail && from.id !== gameId))
        return;
    const selector = detail
        ? '[data-detail-cover]'
        : `#catalog-cover-${from.id}`;
    const image = document.querySelector<HTMLImageElement>(selector);
    if (!image || !image.animate || !CSS.supports('selector(:has(*))')) return;
    if (image.complete) {
        animateCover(image, from, detail);
        return;
    }

    // Si la respuesta tarda, dejamos el fundido normal sin retrasar la navegación.
    const ready = () => {
        if (image.isConnected) animateCover(image, from, detail);
    };
    image.addEventListener('load', ready, { once: true });
    window.setTimeout(() => image.removeEventListener('load', ready), 120);
}

function animateCover(image: HTMLImageElement, from: Cover, detail: boolean) {
    const to = measure(image, from.id, detail);
    if (!to || from.url !== to.url) return;

    // Animamos el propio elemento, sin volver a solicitar la imagen.
    image.classList.add('cover-in-flight');
    const frame = (cover: Cover) => ({
        transform: `translate(${cover.x - to.x}px, ${cover.y - to.y}px) scale(${cover.width / to.width}) ${cover.transform === 'none' ? '' : cover.transform}`,
    });
    const animation = image.animate([frame(from), frame(to)], {
        duration: detail ? 485 : 390,
        easing: 'cubic-bezier(.32,.08,.18,1)',
    });
    flight = animation;
    const cancel = () => animation.cancel();
    window.addEventListener('scroll', cancel, true);
    window.addEventListener('resize', cancel);
    const finish = () => {
        window.removeEventListener('scroll', cancel, true);
        window.removeEventListener('resize', cancel);
        image.classList.remove('cover-in-flight');
        if (flight === animation) flight = undefined;
    };
    void animation.finished.then(finish, finish);
}
