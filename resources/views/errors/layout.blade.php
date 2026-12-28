{{-- Página de error con la marca, en español y sin depender del JS de la app:
     se ve igual aunque falle la carga de recursos o la base de datos. --}}
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#faf7f2" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#101a1b" media="(prefers-color-scheme: dark)">
    <title>@yield('title') · Clover</title>
    <link rel="icon" href="/icons/signature-192.png">
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body {
            display: grid;
            min-height: 100vh;
            min-height: 100dvh;
            place-items: center;
            margin: 0;
            padding: max(1rem, env(safe-area-inset-top)) 1rem max(1rem, env(safe-area-inset-bottom));
            font: 1rem/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: radial-gradient(120% 70% at 50% 0%, #e3efe9 0%, #faf7f2 60%);
            color: #13292b;
        }
        main {
            width: 100%;
            max-width: 26rem;
            padding: clamp(1.5rem, 6vw, 2.25rem);
            border: 1px solid #d6e3df;
            border-radius: 1.5rem;
            background: #fff;
            box-shadow: 0 24px 48px -28px rgb(20 101 107 / .45);
            text-align: center;
        }
        .mark {
            display: block;
            width: 4.5rem;
            height: 4.5rem;
            margin: 0 auto 1.25rem;
            border-radius: 1.25rem;
            box-shadow: 0 10px 24px -14px rgb(20 101 107 / .7);
        }
        .code {
            display: inline-block;
            margin: 0 0 .5rem;
            padding: .15rem .65rem;
            border-radius: 999px;
            background: #e7f1ef;
            color: #14656b;
            font-size: .75rem;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
        }
        h1 { margin: 0 0 .6rem; font-size: clamp(1.4rem, 6vw, 1.75rem); line-height: 1.2; font-weight: 900; }
        p { margin: 0; color: #3f5658; }
        .actions { display: grid; gap: .6rem; margin-top: 1.5rem; }
        .button {
            display: flex;
            min-height: 3rem;
            align-items: center;
            justify-content: center;
            padding: .6rem 1rem;
            border-radius: .9rem;
            font: inherit;
            font-weight: 800;
            text-decoration: none;
            cursor: pointer;
        }
        .primary { border: 0; background: #14656b; color: #fff; }
        .primary:hover { background: #0f5257; }
        .secondary { border: 1px solid #c8dad6; background: transparent; color: #14656b; }
        .button:focus-visible { outline: 3px solid #efc28f; outline-offset: 2px; }
        footer { margin-top: 1.25rem; font-size: .8rem; color: #6b7f80; }
        .report { margin-top: 1rem; font-size: .9rem; }
        .report a { color: inherit; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }
        @media (prefers-color-scheme: dark) {
            body { background: radial-gradient(120% 70% at 50% 0%, #17302f 0%, #101a1b 60%); color: #e6f0ee; }
            main { background: #152224; border-color: #2a4143; box-shadow: none; }
            .code { background: #1f3a3b; color: #efc28f; }
            p { color: #b4c6c4; }
            .primary { background: #efc28f; color: #13292b; }
            .primary:hover { background: #f4d0a8; }
            .secondary { border-color: #34504f; color: #e6f0ee; }
            footer { color: #8aa09e; }
        }
    </style>
</head>
<body>
    <main>
        <img class="mark" src="/icons/signature-192.png" alt="" width="72" height="72">
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @hasSection('primary')
                @yield('primary')
            @else
                <a class="button primary" href="{{ url('/') }}">Ir a Clover</a>
            @endif
            <button class="button secondary" type="button" onclick="history.length > 1 ? history.back() : location.assign('/')">Volver atrás</button>
        </div>
        @hasSection('reportable')
            {{-- Con sesión iniciada, avisar desde aquí lleva la página que falló. --}}
            @if (rescue(fn () => auth()->check(), false, false))
                @php($reportPage = rescue(fn () => \App\Models\ProblemReport::cleanPage(request()->getRequestUri()), null, false))
                <p class="report"><a href="{{ url('/settings/problema').($reportPage !== null ? '?desde='.rawurlencode($reportPage) : '') }}">Avisar de este problema</a></p>
            @endif
        @endif
        <footer>Clover · Buenos juegos, mejor compañía.</footer>
    </main>
</body>
</html>
