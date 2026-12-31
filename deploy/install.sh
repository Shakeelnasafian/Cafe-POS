#!/usr/bin/env bash
# Install or update Watan Cafe with Docker. Safe to run again: data and passwords are kept.
#   deploy/install.sh https://your-domain [port]
# It only creates things named watan-cafe. It does not touch other apps or the web server.
set -euo pipefail
cd "$(dirname "$0")/.."

command -v docker >/dev/null && docker compose version >/dev/null || { echo "Docker with the compose plugin is needed."; exit 1; }

if [ ! -f .env ]; then
    url=${1:?Give the address customers will use, for example: deploy/install.sh https://watancafe.pk}
    port=${2:-8095}
    if (exec 3<>"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then
        echo "Port $port is already used on this server. Choose another: deploy/install.sh $url 8096"; exit 1
    fi
    # An old database without its password would lock the app out.
    if docker volume inspect watan-cafe_database >/dev/null 2>&1; then
        echo "There is already a Watan Cafe database here, but its .env file is missing. Put that .env back first."; exit 1
    fi
    umask 077
    cat > .env <<EOF
# Made by deploy/install.sh. Keep a copy somewhere safe: the data cannot be opened without it.
APP_URL=$url
APP_PORT=$port
APP_KEY=base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')
DB_PASSWORD=$(head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')
EOF
elif [ -n "$(docker compose ps -q --status running app)" ]; then
    echo "Backing up before the update"
    docker compose exec -T -u www-data app php artisan backup:run
fi

docker compose build
docker compose up -d --wait
docker compose exec -T -u www-data app php artisan db:seed --class=WatanMenuSeeder --force   # skips itself if products exist

port=$(grep '^APP_PORT=' .env | cut -d= -f2)
echo
echo "Running on http://127.0.0.1:$port (only from this server)."
echo "Make the owner's login:  docker compose exec -u www-data app php artisan app:admin owner --name=\"Your Name\""
echo "Then point the web server at that port: see docs/DEPLOY.md"
