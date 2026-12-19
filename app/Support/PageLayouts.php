<?php

namespace App\Support;

use Illuminate\Support\Facades\Vite;

/**
 * Diseños de cada página de Inertia, según resources/js/page-layouts.json
 * (el mismo archivo que usa app.ts). La vista los añade a @vite para que el
 * navegador descargue el diseño a la vez que la página, sin esperar a app.js.
 *
 * Es solo una precarga: un diseño que no figure en el manifiesto de Vite
 * (porque alguna página lo importe directamente) se omite en vez de romper
 * la página, y app.ts lo carga igualmente.
 */
class PageLayouts
{
    private const FILES = [
        'app' => 'resources/js/layouts/AppLayout.vue',
        'auth' => 'resources/js/layouts/AuthLayout.vue',
        'settings' => 'resources/js/layouts/settings/Layout.vue',
    ];

    /** @var array{rules: list<array{page?: string, prefix?: string, layouts: list<string>}>, default: list<string>}|null */
    private static ?array $config = null;

    /**
     * @return list<string>
     */
    public static function viteEntries(string $component): array
    {
        $entries = array_values(array_map(
            fn (string $key): string => self::FILES[$key],
            array_filter(self::keys($component), fn (string $key): bool => isset(self::FILES[$key])),
        ));

        $manifest = self::manifest();

        return $manifest === null
            ? $entries
            : array_values(array_filter($entries, fn (string $entry): bool => isset($manifest[$entry])));
    }

    /**
     * Manifiesto de la compilación, o null en desarrollo (servidor de Vite)
     * o si no hay compilación, donde @vite se encarga por su cuenta.
     *
     * @return array<string, mixed>|null
     */
    private static function manifest(): ?array
    {
        if (Vite::isRunningHot()) {
            return null;
        }

        $path = public_path('build/manifest.json');
        if (! is_file($path)) {
            return null;
        }

        /** @var array<string, mixed> $manifest */
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return $manifest;
    }

    /**
     * @return list<string>
     */
    public static function keys(string $component): array
    {
        $config = self::config();

        foreach ($config['rules'] as $rule) {
            $matches = isset($rule['page'])
                ? $rule['page'] === $component
                : isset($rule['prefix']) && str_starts_with($component, $rule['prefix']);

            if ($matches) {
                return $rule['layouts'];
            }
        }

        return $config['default'];
    }

    /**
     * @return array{rules: list<array{page?: string, prefix?: string, layouts: list<string>}>, default: list<string>}
     */
    private static function config(): array
    {
        /** @var array{rules: list<array{page?: string, prefix?: string, layouts: list<string>}>, default: list<string>} $config */
        $config = self::$config ??= json_decode(
            (string) file_get_contents(resource_path('js/page-layouts.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return $config;
    }
}
