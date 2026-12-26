#!/usr/bin/env bash
# Comprueba la migración de players.submission_key sobre 20 000 jugadores ya
# existentes: los datos no cambian, los nombres repetidos siguen admitidos,
# la clave es única por organizador y se puede deshacer (también en MySQL,
# que quita en silencio el índice de la clave foránea de created_by).
#
# Solo sobre una base desechable cuyo nombre contenga «migcheck», p. ej.:
#   DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=clover_migcheck \
#   DB_USERNAME=root DB_PASSWORD=... bash tests/Scripts/players-submission-key-migration.sh
#   DB_CONNECTION=sqlite DB_DATABASE=/tmp/migcheck.sqlite bash tests/Scripts/players-submission-key-migration.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
[[ ${DB_DATABASE:-} == *migcheck* ]] || { echo 'DB_DATABASE debe contener «migcheck»' >&2; exit 1; }
[[ $DB_CONNECTION != sqlite || -e $DB_DATABASE ]] || touch "$DB_DATABASE"

M=2026_12_28_100000_add_submission_key_to_players_table
snap=$(mktemp)
trap 'rm -f "$snap"' EXIT
export APP_ENV=testing CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array DB_URL= SNAP="$snap"
php artisan migrate:fresh --force -q
php artisan migrate:rollback --step=1 --force -q
php artisan migrate:status | grep "$M" | grep -q Pending
php tests/Scripts/players-submission-key-migration.php seed
start=$(date +%s%N)
php artisan migrate --force -q
echo "migrar: $(( ($(date +%s%N) - start) / 1000000 )) ms"
php tests/Scripts/players-submission-key-migration.php check
php artisan migrate:rollback --step=1 --force -q
php tests/Scripts/players-submission-key-migration.php down
php artisan migrate --force -q
# Deshacer también la anterior (created_by) con el índice devuelto.
php artisan migrate:rollback --step=2 --force -q
php artisan migrate --force -q
echo 'deshacer y volver a migrar: bien'
