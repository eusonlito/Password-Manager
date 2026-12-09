#!/bin/bash

set -e

if [ ! -r .env ]; then
    echo "Mount the existing .env file at /app/.env before starting the application." >&2
    exit 1
fi

if grep -Fqx 'APP_KEY=base64:YDd7vBg1pOO9e44ROzZT9MUkfB4p6aKBswlyuNJrxQo=' .env; then
    echo -e "\e[41m WARNING: YOU ARE USING THE DEFAULT APP_KEY VALUE. PLEASE UPDATE THIS KEY ON FILE .env BEFORE ADD YOUR FIRST APP \e[0m"
fi

chown -R www-data public/storage storage/app/private

su -s /bin/bash -c './composer deploy-docker' www-data

cron

while true; do
    su -s /bin/bash -c 'php artisan serve --host=0.0.0.0 --port=80 --no-reload' www-data
done
