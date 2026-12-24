import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const css = (name) =>
    readFileSync(
        new URL(`../../resources/css/${name}`, import.meta.url),
        'utf8',
    );

function tokens(source, selector) {
    const start = source.indexOf(`${selector} {`);
    assert.ok(start >= 0, `No existe ${selector}`);
    const body = source.slice(start + selector.length).split('}')[0];
    return Object.fromEntries(
        [...body.matchAll(/(--[\w-]+):\s*(#[\da-f]{6});/gi)].map(
            ([, name, value]) => [name, value],
        ),
    );
}

function luminance(hex) {
    return hex
        .slice(1)
        .match(/.{2}/g)
        .map((part) => {
            const value = parseInt(part, 16) / 255;
            return value <= 0.04045
                ? value / 12.92
                : ((value + 0.055) / 1.055) ** 2.4;
        })
        .reduce(
            (sum, value, index) =>
                sum + value * [0.2126, 0.7152, 0.0722][index],
            0,
        );
}

function contrast(foreground, background, minimum = 4.5) {
    assert.ok(foreground && background, 'Falta un color');
    const a = luminance(foreground);
    const b = luminance(background);
    const ratio = (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
    assert.ok(
        ratio >= minimum,
        `${foreground} sobre ${background}: ${ratio.toFixed(2)} < ${minimum}`,
    );
}

const brand = tokens(css('brand-tokens.css'), ':root');
const darkBrand = tokens(
    css('brand-tokens.css'),
    "html.dark[data-ui-palette='original']",
);
const light = tokens(
    css('palette-refined.css'),
    "html[data-ui-palette='original']:not(.dark)",
);
const dark = tokens(
    css('palette-refined.css'),
    "html.dark[data-ui-palette='original']",
);
const lightPremium = tokens(css('clover-premium.css'), '.clover-premium');
const darkPremium = tokens(
    css('clover-premium.css'),
    'html.dark .clover-premium',
);

await test('Signature: contraste del texto y los controles principales en ambos temas', () => {
    contrast('#ffffff', brand['--brand']);
    contrast('#ffffff', brand['--brand-hover']);
    contrast('#ffffff', darkBrand['--brand']);
    contrast('#ffffff', darkBrand['--brand-hover']);
    contrast(brand['--highlight-ink'], brand['--brand']);
    contrast(brand['--highlight-ink'], darkBrand['--brand']);
    contrast(brand['--hero-deep'], brand['--highlight']);
    contrast('#ffffff', brand['--hero-end']);
    contrast(light['--foreground'], light['--background']);
    contrast(light['--muted-foreground'], light['--background']);
    contrast(brand['--brand-ink'], light['--background']);
    contrast(dark['--foreground'], dark['--background']);
    contrast(dark['--muted-foreground'], dark['--card']);
    contrast(darkBrand['--brand-ink'], dark['--card']);
    contrast(brand['--highlight-ink'], dark['--card']);
    contrast(light['--input'], light['--background'], 3);
    contrast(dark['--input'], dark['--card'], 3);
    contrast(light['--ring'], light['--background'], 3);
    contrast(dark['--ring'], dark['--card'], 3);
});

await test('Signature: el contraste se mantiene en paneles y formularios premium', () => {
    for (const palette of [lightPremium, darkPremium]) {
        contrast(palette['--premium-heading'], palette['--premium-surface']);
        contrast(palette['--premium-muted'], palette['--premium-surface']);
        contrast(palette['--premium-soft-ink'], palette['--premium-soft']);
        contrast('#ffffff', palette['--premium-end']);
        contrast(palette['--premium-focus'], palette['--premium-control'], 3);
    }
    contrast(
        lightPremium['--premium-ideal-ink'],
        lightPremium['--premium-ideal-end'],
    );
});

await test('Calm Blue conserva los colores de marca y acento de las otras cuentas', () => {
    const alternative = tokens(
        css('brand-tokens.css'),
        "html[data-ui-palette='calm-blue']",
    );
    assert.equal(alternative['--brand'], '#14656b');
    assert.equal(alternative['--highlight'], '#efc28f');
    assert.equal(alternative['--hero-deep'], '#08262a');
    assert.equal(alternative['--hero-mid'], '#0f464c');
});

await test('Las tres preferencias conservan contraste en ambas paletas', () => {
    const refined = css('palette-refined.css');
    const shared = tokens(refined, 'html[data-ui-palette]');
    const signature = tokens(refined, "html[data-ui-palette='original']");
    const petroleum = tokens(
        css('calm-blue.css'),
        "html[data-ui-palette='calm-blue']",
    );
    const alternative = tokens(
        css('brand-tokens.css'),
        "html[data-ui-palette='calm-blue']",
    );

    function tint(color, background) {
        const channels = (hex) => hex.slice(1).match(/.{2}/g);
        return (
            '#' +
            channels(color)
                .map((channel, index) =>
                    Math.round(
                        parseInt(channel, 16) * 0.1 +
                            parseInt(channels(background)[index], 16) * 0.9,
                    )
                        .toString(16)
                        .padStart(2, '0'),
                )
                .join('')
        );
    }

    for (const { surface, first, second, third, highlight } of [
        {
            surface: '#ffffff',
            first: signature['--color-lime-600'],
            second: shared['--color-orange-600'],
            third: shared['--color-sky-600'],
            highlight: brand['--highlight'],
        },
        {
            surface: dark['--card'],
            first: brand['--highlight'],
            second: shared['--color-orange-400'],
            third: shared['--color-sky-400'],
            highlight: brand['--highlight'],
        },
        {
            surface: '#ffffff',
            first: petroleum['--color-lime-600'],
            second: shared['--color-orange-600'],
            third: shared['--color-sky-600'],
            highlight: alternative['--highlight'],
        },
        {
            surface: '#0a0a0a',
            first: alternative['--highlight'],
            second: shared['--color-orange-400'],
            third: shared['--color-sky-400'],
            highlight: alternative['--highlight'],
        },
    ]) {
        for (const edge of [first, second, third]) {
            contrast(edge, surface, 3);
        }
        contrast('#181424', highlight);
        contrast(second, tint(second, surface));
        contrast(third, tint(third, surface));
    }
});
