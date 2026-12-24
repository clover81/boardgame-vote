<!DOCTYPE html>
<html lang="es" @class(['dark' => ($appearance ?? 'system') == 'dark']) data-ui-palette="{{ ($page['props']['ui_palette'] ?? 'original') === 'calm-blue' ? 'calm-blue' : 'original' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                // También funciona en iOS, donde la app instalada puede usar navigator.standalone.
                if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) {
                    document.documentElement.dataset.cloverStandalone = '';
                }

                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }

            /* La marca de arranque está disponible incluso antes del JS y del CSS de Vite.
               Las dos capas usan la misma imagen: únicamente gira el anillo exterior. */
            .clover-signature-motion {
                position: relative;
                display: inline-block;
                flex: none;
                aspect-ratio: 1;
                overflow: hidden;
                background-color: #100c17;
            }

            .clover-signature-motion::before,
            .clover-signature-motion::after {
                position: absolute;
                inset: 0;
                content: '';
                background: url('/icons/signature-512.png') center / 100% 100% no-repeat;
            }

            .clover-signature-motion::before {
                mask-image: radial-gradient(circle closest-side, #000 64%, transparent 65%);
            }

            .clover-signature-motion::after {
                mask-image: radial-gradient(circle closest-side, transparent 66%, #000 67% 81%, transparent 82%);
                animation: clover-signature-orbit 2.4s cubic-bezier(.45, .05, .55, .95) 3;
            }

            @supports not (mask-image: radial-gradient(black, transparent)) {
                .clover-signature-motion::before { mask-image: none; }
                .clover-signature-motion::after { display: none; }
            }

            @keyframes clover-signature-orbit {
                to { transform: rotate(1turn); }
            }

            /* Solo en la app instalada, no en enlaces web compartidos.
               El primer montaje lo retira tras un breve giro; si falla, desaparece solo. */
            #clover-launch {
                display: none;
                position: fixed;
                inset: 0;
                z-index: 1000;
                place-items: center;
                pointer-events: none;
                background: #100c17;
                animation: clover-launch-timeout .2s ease 6s forwards;
            }

            #clover-launch .clover-signature-motion {
                width: min(42vw, 9.5rem);
            }

            #clover-launch .clover-signature-motion::after {
                animation-duration: 1.15s;
                animation-timing-function: linear;
                animation-iteration-count: infinite;
            }

            html[data-clover-standalone] #clover-launch {
                display: grid;
            }

            #clover-launch[data-finishing]:not([data-ready]) {
                pointer-events: auto;
            }

            #clover-launch[data-ready] {
                opacity: 0;
                visibility: hidden;
                animation: none;
                transition: opacity .16s ease, visibility 0s .16s;
            }

            #clover-launch[data-ready] .clover-signature-motion::after {
                animation-play-state: paused;
            }

            @keyframes clover-launch-timeout {
                to { opacity: 0; visibility: hidden; }
            }

            @media (prefers-reduced-motion: reduce) {
                .clover-signature-motion::after { animation: none; }
                #clover-launch { animation-timing-function: step-end; }
                #clover-launch[data-ready] { transition: none; }
            }
        </style>

        <link rel="icon" href="/favicon.ico?v=6" sizes="any">
        <link rel="icon" href="/favicon.svg?v=6" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/icons/signature-180.png">

        {{-- Instalable como app en la pantalla de inicio del móvil. --}}
        @php
            $appManifest = $page['props']['journey']['app_manifest'] ?? $page['props']['appManifest'] ?? null;
        @endphp
        <link rel="manifest" href="{{ is_string($appManifest) ? $appManifest : '/site.webmanifest?v=3' }}">
        <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0a0a0a" media="(prefers-color-scheme: dark)">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Clover">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', ...\App\Support\PageLayouts::viteEntries($page['component']), "resources/js/pages/{$page['component']}.vue"])
        {{-- Metadatos enviados por Laravel para las vistas previas de WhatsApp. --}}
        @php
            $publicPoll = ($page['component'] ?? null) === 'vote/show'
                ? ($page['props']['poll'] ?? null)
                : null;

            $previewTitle = 'Juegos de mesa · Clover';
            $previewDescription = null;

            if (is_array($publicPoll)) {
                $pollName = trim((string) ($publicPoll['name'] ?? 'Votación'));
                $position = $publicPoll['session_position'] ?? null;
                $status = $publicPoll['status'] ?? null;

                if (in_array($position, [1, 2], true)) {
                    // Evitar "Juego 2 · Juego 2 de 2".
                    $baseName = preg_replace(
                        '/\\s*[·–—-]\\s*Juego\\s*[12]\\s*$/iu',
                        '',
                        $pollName
                    );

                    $baseName = trim($baseName) ?: $pollName;

                    $previewTitle = "🎲 {$baseName} · Juego {$position} de 2";

                    $previewDescription = match ($status) {
                        'draft' => "Juego {$position} de 2: la votación aún no está abierta.",
                        'closed' => "Juego {$position} de 2: consulta los resultados y los tutoriales.",
                        default => "Juego {$position} de 2: vota y consulta los juegos y sus tutoriales.",
                    };
                } else {
                    $previewTitle = "🎲 {$pollName}";

                    $previewDescription = match ($status) {
                        'draft' => 'La votación aún no está abierta. Podrás votar desde este enlace.',
                        'closed' => 'Consulta los resultados y tutoriales de la votación.',
                        default => 'Participa en la votación y descubre los juegos y sus tutoriales.',
                    };
                }
            }
            // Vista previa de las fichas del catálogo público.
            $publicCatalogGame = ($page['component'] ?? null) === 'catalog/show'
                ? ($page['props']['game'] ?? null)
                : null;

            $previewImage = null;

            if (is_array($publicCatalogGame)) {
                $gameName = trim(
                    (string) ($publicCatalogGame['name'] ?? 'Juego de mesa')
                );

                $previewTitle = "🎲 {$gameName} · Clover";
                $gameSummary = \Illuminate\Support\Str::squish(strip_tags(html_entity_decode(
                    (string) ($publicCatalogGame['short_description'] ?? ''),
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8'
                )));
                $previewDescription = $gameSummary !== ''
                    ? \Illuminate\Support\Str::limit($gameSummary, 160)
                    : "Consulta la ficha de {$gameName} y accede a sus tutoriales.";

                $candidateImage = $publicCatalogGame['image_url'] ?? null;

                if (
                    is_string($candidateImage)
                    && filter_var($candidateImage, FILTER_VALIDATE_URL)
                    && in_array(
                        parse_url($candidateImage, PHP_URL_SCHEME),
                        ['http', 'https'],
                        true
                    )
                ) {
                    $previewImage = $candidateImage;
                }
            }
            // Vista previa al compartir el catálogo completo.
            $publicCatalogIndex = ($page['component'] ?? null) === 'catalog/index';

            if ($publicCatalogIndex) {
                $previewTitle = '🎲 Catálogo de juegos · Clover';
                $previewDescription = 'Explora los juegos de mesa de Clover, consulta sus fichas, filtra por jugadores y encuentra tutoriales.';
            }

            $previewUrl = request()->routeIs('vote.results.show')
                || ($publicCatalogIndex && request()->query('view') === 'filtered')
                ? request()->fullUrl()
                : request()->url();

            if (is_array($publicPoll) || request()->routeIs('catalog.public', 'catalog.games.show')) {
                $previewImage ??= asset('images/catalog-shelf-comic.webp');
            }
        @endphp

        @if (is_array($publicPoll) || is_array($publicCatalogGame) || $publicCatalogIndex)
            <meta name="description" content="{{ $previewDescription }}">
            @if (is_array($publicPoll))
                <meta name="robots" content="noindex, nofollow">
            @endif
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="Juegos de mesa · Clover">
            <meta property="og:title" content="{{ $previewTitle }}">
            <meta property="og:description" content="{{ $previewDescription }}">
            <meta property="og:url" content="{{ $previewUrl }}">
            @if ($previewImage)
                <meta property="og:image" content="{{ $previewImage }}">
            @endif
        @endif

        @if (request()->routeIs('meetups.public.show', 'meetups.public.guest'))
            <meta name="robots" content="noindex, nofollow">
            <meta name="description" content="Confirma tu asistencia a una partida de juegos.">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="Juegos de mesa · Clover">
            <meta property="og:title" content="🎲 ¿Te apuntas a la partida? · Clover">
            <meta property="og:description" content="Confirma si vienes a jugar, si te quedas a cenar y cuéntanos tus planes.">
            <meta property="og:image" content="{{ asset('images/catalog-shelf-comic.webp') }}">
        @endif

        {{-- Enlaces personales que se comparten por WhatsApp: misma foto de cabecera. --}}
        @if (request()->routeIs('player-alerts.show', 'players.account.join'))
            @php
                $shareAlerts = request()->routeIs('player-alerts.show');
            @endphp
            <meta name="robots" content="noindex, nofollow">
            <meta name="description" content="{{ $shareAlerts ? 'Instala Clover y recibe un aviso en el móvil cuando te inviten a una sesión de juegos.' : 'Crea tu cuenta y vincúlala con tu jugador del grupo.' }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="Juegos de mesa · Clover">
            <meta property="og:title" content="{{ $shareAlerts ? '🔔 Activa tus avisos de Clover' : '🎲 Únete al grupo en Clover' }}">
            <meta property="og:description" content="{{ $shareAlerts ? 'Instala Clover y recibe un aviso en el móvil cuando te inviten a una sesión de juegos.' : 'Crea tu cuenta y vincúlala con tu jugador del grupo.' }}">
            <meta property="og:image" content="{{ asset('images/catalog-shelf-comic.webp') }}">
        @endif

        <x-inertia::head>
            <title>{{ $previewTitle }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <div id="clover-launch" aria-hidden="true">
            <span class="clover-signature-motion"></span>
        </div>
        <x-inertia::app />
    </body>
</html>
