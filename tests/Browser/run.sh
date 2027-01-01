#!/usr/bin/env bash
# Pruebas en el navegador sobre una base SQLite temporal:
#   poll    votación con desempate y partida registrada
#   meetup  un invitado responde a la sesión desde su enlace personal
#   wishlist «Me apetece jugar»: catálogo, ficha, propuestas y cuenta
#   auth    contraseña con «Recordarme», clave de acceso y dos pasos
#   discovery explorador privado BGG, filtros y futuras compras
#   transitions fundido al cambiar de pantalla y calendario del invitado
#   navigation  «Volver» a donde se abrió la sesión y filtros de Sesiones
#   journeys  registrar partidas, fichas de juego y jugador, y sus vueltas
#   poll-wishlist  coincidencias de «Me apetece jugar» al preparar votaciones
#   scores  puntuaciones opcionales al registrar y editar partidas
#   accounts  cambio de cuenta en otra pestaña, también con atrás/adelante
#   network sin conexión: aviso prudente, sin duplicados ni reenvíos
#   pages   todas las pantallas en móvil, claro y oscuro, con letra grande
#   first-collection  cuenta nueva: primer juego en «Mi colección»
#   meetup-new-player cuenta nueva: añadir jugadores sin salir de la sesión
#   long-catalog  300 juegos: fichas completas, búsqueda y vuelta al mismo punto
#   catalog-perf  (aparte) mide los catálogos con 300 y 900 juegos; ver el
#                 propio script para CATALOG_SIZES, CATALOG_RUNS y CATALOG_JSON
#
# En local: BROWSER_EXECUTABLE=/ruta/a/chrome bash tests/Browser/run.sh
# BROWSER_TESTS="meetup pages" elige pruebas (algunas usan datos de las
# anteriores) y BROWSER_SHOTS=/carpeta guarda capturas de las pantallas
# con fallos.
set -euo pipefail
cd "$(dirname "$0")/../.."

tmp=$(mktemp -d)
cleanup() {
    if [[ -n ${server:-} ]]; then
        kill "$server" 2>/dev/null || true
        wait "$server" || true
    fi
    rm -rf "$tmp"
}
trap cleanup EXIT

export APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost:8137
export APP_CONFIG_CACHE="$tmp/config.php" APP_KEY="base64:$(openssl rand -base64 32)"
export DB_CONNECTION=sqlite DB_URL='' DB_DATABASE="$tmp/browser.sqlite"
export SESSION_DRIVER=database CACHE_STORE=array QUEUE_CONNECTION=sync
export CATALOG_ADMIN_USER_ID=1
export MAIL_MAILER=array NIGHTWATCH_ENABLED=false
# Token ficticio, igual en local y en CI: guardar un juego crea el cliente de
# BGG, que lo exige, y las pruebas nunca llaman a BGG de verdad.
export BGG_API_TOKEN=browser-test-token
# Los avisos y errores de Laravel van al registro del servidor, que se
# muestra si una prueba falla (p. ej. el motivo real de una clave rechazada).
export LOG_CHANNEL=stderr LOG_LEVEL=warning
export BROWSER_PASSWORD="$(openssl rand -hex 18)" BROWSER_SEED="$tmp/seed.json"

touch "$DB_DATABASE"
php tests/Browser/seed.php
(
    cd public
    exec php -S 127.0.0.1:8137 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
) > "$tmp/server.log" 2>&1 &
server=$!
curl --retry 8 --retry-connrefused --retry-delay 1 -fs "$APP_URL/login" >/dev/null || {
    echo "Laravel no responde en $APP_URL" >&2
    exit 1
}
kill -0 "$server"
for test in ${BROWSER_TESTS:-poll meetup wishlist auth discovery transitions navigation pages journeys poll-wishlist scores play-edit-expansion problem-report app-status calendar-feed play-export first-collection meetup-new-player meetup-completed accounts network long-catalog availability}; do
    echo "== $test"
    node "tests/Browser/$test.mjs" || {
        echo "== Avisos y errores del servidor durante $test" >&2
        grep -E '\.(WARNING|ERROR|CRITICAL|ALERT|EMERGENCY):' -A12 "$tmp/server.log" | tail -n 120 >&2 || true
        exit 1
    }
done
