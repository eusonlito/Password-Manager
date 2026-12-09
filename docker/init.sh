#!/bin/bash

set -euo pipefail

# shellcheck source=docker/env.sh
source ./docker/env.sh

if [ -d .env ] || [ ! -f .env ]; then
    echo "Mount the existing .env file at /app/.env before starting the application." >&2
    exit 1
fi

if ! su -s /bin/bash -c 'test -r /app/.env' www-data; then
    echo "ERROR: /app/.env is not readable by www-data (uid/gid 33)." >&2
    echo "Fix host permissions before starting (for example: sudo chgrp 33 .env && sudo chmod 640 .env)." >&2
    exit 1
fi

env_validate_app_key .env

chown -R www-data:www-data public/storage storage/app/private

su -s /bin/bash -c './composer deploy-docker' www-data

cron

while true; do
    su -s /bin/bash -c 'php artisan serve --host=0.0.0.0 --port=80 --no-reload' www-data
done
