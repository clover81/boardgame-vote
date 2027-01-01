#!/usr/bin/env bash
# Pruebas de concurrencia: ráfagas de peticiones simultáneas contra un
# servidor con varios procesos y MySQL, como en producción.
#   votes       votos simultáneos del mismo invitado, de todos y al cerrar
#   plays       partidas repetidas, ediciones a la vez y borrados cruzados
#   misc        invitaciones de cuenta, Me apetece, respuestas, candidatos,
#               avisos, sincronización BGG y jugadores desactivados
#   interleave  otra conexión bloquea y borra a mitad de la petición
#   duplicates  doble envío al crear jugadores y votaciones
#   first-collection  primer juego de una cuenta nueva desde varias pestañas
#   availability  consultas de fecha: doble envío, guardados a la vez, cierre y conversión
#
# Necesita una base MySQL de pruebas, que se borra y se vuelve a crear en
# cada ejecución, en un servidor de este equipo (por ejemplo, un contenedor
# con el puerto publicado en 127.0.0.1):
#   DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD=... \
#   DB_DATABASE=clover_concurrency bash tests/Concurrency/run.sh
# Con MySQL en otro contenedor de la misma red (CI), su nombre en
# CONCURRENCY_DB_CONTAINER, igual a DB_HOST.
# CONCURRENCY_ONLY="votes plays" elige pruebas. Los fallos ya conocidos y
# pendientes salen como «CONOCIDO» y no hacen fallar la ejecución.
#
# Antes de borrar nada se exige, y después se comprueba con la conexión
# que Laravel usa de verdad (preflight.php):
#   - todos los datos de conexión en el entorno, no en .env ni en una
#     configuración en caché, y sin DB_URL;
#   - un servidor local (o el contenedor indicado) y una base *_concurrency;
#   - una base vacía o con la marca de una ejecución anterior.
set -euo pipefail
cd "$(dirname "$0")/../.."

refuse() {
    echo "No se vacía la base: $*" >&2
    exit 1
}

for var in DB_HOST DB_PORT DB_USERNAME DB_DATABASE; do
    [[ -n ${!var:-} ]] || refuse "falta $var en el entorno (no se toma de .env)."
done
[[ -v DB_PASSWORD ]] || refuse "falta DB_PASSWORD en el entorno (puede estar vacía)."
[[ $DB_DATABASE == *_concurrency ]] || refuse "la base debe acabar en _concurrency."
case $DB_HOST in
    127.0.0.1 | localhost | ::1) ;;
    *)
        [[ -n ${CONCURRENCY_DB_CONTAINER:-} && $DB_HOST == "$CONCURRENCY_DB_CONTAINER" ]] ||
            refuse "DB_HOST=$DB_HOST no es local ni el contenedor de pruebas (CONCURRENCY_DB_CONTAINER)."
        ;;
esac
[[ ${APP_ENV:-} != production ]] || refuse "APP_ENV=production en el entorno."
[[ -z ${DB_URL:-} ]] || refuse "DB_URL está definida y podría apuntar a otro servidor."

tmp=$(mktemp -d)
cleanup() {
    if [[ -n ${server:-} ]]; then
        kill "$server" 2>/dev/null || true
        wait "$server" 2>/dev/null || true
    fi
    rm -rf "$tmp"
}
trap cleanup EXIT

port=${CONCURRENCY_PORT:-8211}
export CONCURRENCY_TESTS=1 CONCURRENCY_TMP="$tmp" CONCURRENCY_URL="http://127.0.0.1:$port"
export APP_ENV=testing APP_DEBUG=false APP_URL="$CONCURRENCY_URL"
export APP_CONFIG_CACHE="$tmp/config.php" APP_KEY="base64:$(openssl rand -base64 32)"
export DB_CONNECTION=mysql DB_URL='' DB_SOCKET='' DB_QUEUE_CONNECTION=mysql
# Sesiones y caché en la propia base: compartidas entre los procesos del
# servidor y vacías en cada ejecución (p. ej. el límite de inicios de sesión).
export SESSION_DRIVER=database SESSION_SECURE_COOKIE=false CACHE_STORE=database
export QUEUE_CONNECTION=database MAIL_MAILER=array NIGHTWATCH_ENABLED=false
export BGG_API_TOKEN=concurrency-token OPENAI_API_KEY=''
export GUEST_NOTIFICATIONS=true MAIL_GUEST_NOTIFICATIONS=true
export LOG_CHANNEL=stderr LOG_LEVEL=warning
# Claves de avisos de usar y tirar, solo para esta ejecución.
eval "$(php -r 'require "vendor/autoload.php"; $k = Minishlink\WebPush\VAPID::createVapidKeys();
    echo "export VAPID_PUBLIC_KEY=", escapeshellarg($k["publicKey"]), " VAPID_PRIVATE_KEY=", escapeshellarg($k["privateKey"]), "\n";')"
export VIEW_COMPILED_PATH="$tmp/views"
mkdir -p "$VIEW_COMPILED_PATH"

php tests/Concurrency/preflight.php
php artisan migrate:fresh --force --quiet
# La marca que permite a la próxima ejecución vaciar esta base.
php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    Illuminate\Support\Facades\DB::statement("create table concurrency_test_marker (id int)");'
php tests/Concurrency/seed.php

(
    cd public
    PHP_CLI_SERVER_WORKERS=${CONCURRENCY_WORKERS:-12} exec php -d variables_order=EGPCS \
        -S "127.0.0.1:$port" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
) > "$tmp/server.log" 2>&1 &
server=$!
curl --retry 10 --retry-connrefused --retry-delay 1 -fs "$CONCURRENCY_URL/login" >/dev/null || {
    echo "Laravel no responde en $CONCURRENCY_URL" >&2
    cat "$tmp/server.log" >&2
    exit 1
}

status=0
for test in ${CONCURRENCY_ONLY:-votes plays misc interleave duplicates first-collection availability}; do
    echo "== $test"
    php "tests/Concurrency/$test.php" || status=1
done
if ((status)); then
    echo "== Errores del servidor" >&2
    grep -E '\.(ERROR|CRITICAL|ALERT|EMERGENCY):' -A6 "$tmp/server.log" | tail -n 80 >&2 || true
fi
exit "$status"
