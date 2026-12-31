#!/bin/sh
# web: prepare the database, then serve. scheduler: daily backups.
set -e
as_app() { setpriv --reuid=www-data --regid=www-data --init-groups "$@"; }

chown www-data:www-data storage storage/app storage/app/private storage/app/public storage/logs storage/framework storage/framework/*
as_app php artisan optimize

if [ "$1" = scheduler ]; then
    exec setpriv --reuid=www-data --regid=www-data --init-groups php artisan schedule:work
fi

# After a server reboot everything starts at once, so wait for the database.
tries=0
until php -r 'new PDO("mysql:host=".getenv("DB_HOST").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));' 2>/dev/null; do
    tries=$((tries + 1))
    [ "$tries" -lt 60 ] || { echo "The database did not answer for two minutes."; exit 1; }
    sleep 2
done
as_app php artisan migrate --force
. /etc/apache2/envvars
rm -f "$APACHE_PID_FILE"
mkdir -p "$APACHE_RUN_DIR" "$APACHE_LOCK_DIR"
exec apache2 -DFOREGROUND
