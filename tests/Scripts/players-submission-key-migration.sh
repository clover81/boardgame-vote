#!/usr/bin/env bash
# Comprueba la migración de players.submission_key sobre 20 000 jugadores ya
# existentes: los datos no cambian, los nombres repetidos siguen admitidos,
# la clave es única por organizador y se puede deshacer (también en MySQL,
# que quita en silencio el índice de la clave foránea de created_by).
#
# La base se vacía con migrate:fresh, así que solo se usa una desechable:
#   - SQLite (por defecto): un archivo nuevo en una carpeta temporal propia;
#     se ignora cualquier DB_DATABASE.
#   - MySQL: con las mismas protecciones que tests/Concurrency/run.sh
#     (preflight.php), comprobadas con la conexión que Laravel usa de verdad:
#     datos de conexión en el entorno (no .env ni configuración en caché),
#     sin DB_URL, servidor local, base *_migcheck y vacía o con la marca de
#     una ejecución anterior.
#       DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root \
#       DB_PASSWORD=... DB_DATABASE=clover_migcheck \
#       bash tests/Scripts/players-submission-key-migration.sh
set -euo pipefail
cd "$(dirname "$0")/../.."

refuse() {
    echo "No se vacía la base: $*" >&2
    exit 1
}

[[ ${APP_ENV:-} != production ]] || refuse "APP_ENV=production en el entorno."
[[ -z ${DB_URL:-} ]] || refuse "DB_URL está definida y podría apuntar a otro servidor."

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# Nunca la configuración en caché ni la clave de la aplicación real.
export APP_ENV=testing APP_DEBUG=false APP_CONFIG_CACHE="$tmp/config.php"
export APP_KEY="base64:$(openssl rand -base64 32)" DB_URL=''
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export SNAP="$tmp/players.json" MIGCHECK_TMP="$tmp"

if [[ ${DB_CONNECTION:-sqlite} == mysql ]]; then
    for var in DB_HOST DB_PORT DB_USERNAME DB_DATABASE; do
        [[ -n ${!var:-} ]] || refuse "falta $var en el entorno (no se toma de .env)."
    done
    [[ -v DB_PASSWORD ]] || refuse "falta DB_PASSWORD en el entorno (puede estar vacía)."
    [[ $DB_DATABASE == *_migcheck ]] || refuse "la base debe acabar en _migcheck."
    case $DB_HOST in
        127.0.0.1 | localhost | ::1) ;;
        *) refuse "DB_HOST=$DB_HOST no es local." ;;
    esac
    export DB_SOCKET=''
    PREFLIGHT_SUFFIX=_migcheck PREFLIGHT_MARKER=migcheck_test_marker php tests/Concurrency/preflight.php
else
    export DB_CONNECTION=sqlite DB_DATABASE="$tmp/migcheck.sqlite"
    touch "$DB_DATABASE"
fi
# La conexión efectiva es la esperada (también para SQLite).
php tests/Scripts/players-submission-key-migration.php preflight

M=2026_12_28_100000_add_submission_key_to_players_table
fresh() {
    php artisan migrate:fresh --force -q
    # La marca que permite a la próxima ejecución vaciar esta base.
    php tests/Scripts/players-submission-key-migration.php mark
}
fresh
php artisan migrate:rollback --step=1 --force -q
php artisan migrate:status | grep "$M" | grep -q Pending
php tests/Scripts/players-submission-key-migration.php seed
start=$(date +%s%N)
php artisan migrate --force -q
echo "migrar: $(((($(date +%s%N) - start)) / 1000000)) ms"
php tests/Scripts/players-submission-key-migration.php check
php artisan migrate:rollback --step=1 --force -q
php tests/Scripts/players-submission-key-migration.php down
php artisan migrate --force -q
# Deshacer también la anterior (created_by) con el índice devuelto.
php artisan migrate:rollback --step=2 --force -q
php artisan migrate --force -q
echo 'deshacer y volver a migrar: bien'
