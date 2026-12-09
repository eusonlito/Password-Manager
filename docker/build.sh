#!/bin/bash

set -euo pipefail

cd "$(dirname "$0")/.."

# shellcheck source=docker/env.sh
source ./docker/env.sh

env_sudo rm -rf bootstrap/cache/*.php

tmp_env=""
cleanup() {
    if [ -n "$tmp_env" ]; then
        rm -f "$tmp_env" "${tmp_env}.out"
    fi
}
trap cleanup EXIT

find_legacy_container() {
    local container_name="$1"
    env_sudo docker ps -aq -f "name=^${container_name}$" 2>/dev/null | head -n 1 || true
}

recover_legacy_env() {
    local container_name="$1"
    local container_env_path="$2"
    local rewrite_db_host="$3"

    tmp_env="$(mktemp ./.env.tmp.XXXXXX)"

    if ! env_sudo docker cp -q "${container_name}:${container_env_path}" "$tmp_env"; then
        echo "ERROR: Failed to copy .env from existing container '${container_name}' (${container_env_path})." >&2
        echo "Recover the original .env manually before rebuilding so existing encrypted data remains readable." >&2
        exit 1
    fi

    if [ ! -f "$tmp_env" ] || [ ! -s "$tmp_env" ]; then
        echo "ERROR: Recovered .env from container '${container_name}' is empty or missing." >&2
        echo "Recover the original .env manually before rebuilding." >&2
        exit 1
    fi

    if [ "$rewrite_db_host" = "1" ]; then
        env_sudo sed -i 's/^DB_HOST=mariadb$/DB_HOST=passwordmanager-mariadb/' "$tmp_env"
    fi

    env_set_permissions "$tmp_env" .env
    mv -n "$tmp_env" .env

    echo ""
    echo "Recovered .env file from previous container '${container_name}'."
    echo ""
}

create_fresh_env() {
    local generated_key=""

    tmp_env="$(mktemp ./.env.tmp.XXXXXX)"
    cp docker/.env.example "$tmp_env"

    generated_key="$(env_generate_app_key)"

    APP_KEY_GENERATED="$generated_key" awk '
        BEGIN { replaced = 0 }
        /^[[:space:]]*APP_KEY[[:space:]]*=/ {
            print "APP_KEY=" ENVIRON["APP_KEY_GENERATED"]
            replaced = 1
            next
        }
        { print }
        END {
            if (!replaced) {
                print "APP_KEY=" ENVIRON["APP_KEY_GENERATED"]
            }
        }
    ' "$tmp_env" > "${tmp_env}.out"

    mv "${tmp_env}.out" "$tmp_env"
    env_validate_app_key "$tmp_env"
    env_set_permissions "$tmp_env" .env
    mv -n "$tmp_env" .env

    echo ""
    echo "Created .env with a unique generated APP_KEY. Back up .env in a secure location."
    echo ""
}

if [ -d .env ]; then
    echo "ERROR: .env is a directory instead of a file. Remove the empty directory and restore your original .env file." >&2
    exit 1
fi

if [ ! -e .env ]; then
    legacy_app_id="$(find_legacy_container passwordmanager-app)"
    legacy_v2_id="$(find_legacy_container passwordmanager)"

    if [ -n "$legacy_app_id" ]; then
        recover_legacy_env passwordmanager-app /app/.env 0
    elif [ -n "$legacy_v2_id" ]; then
        recover_legacy_env passwordmanager /var/www/passwordmanager/.env 1
    elif env_dir_has_data storage/docker/db || env_dir_has_data storage/app/private; then
        echo "ERROR: Existing database or private attachment data detected, but .env is missing." >&2
        echo "Refusing to generate a new APP_KEY because existing credentials and attachments would become unreadable." >&2
        echo "Restore your original .env file (with its original APP_KEY) and re-run ./docker/build.sh." >&2
        exit 1
    else
        create_fresh_env
    fi
fi

env_validate_app_key .env

if [ ! -e docker/docker-compose.yml ]; then
    cp docker/docker-compose.yml.example docker/docker-compose.yml
fi

if env_sudo docker compose version >/dev/null 2>&1; then
    env_sudo docker compose -f docker/docker-compose.yml build
else
    env_sudo docker-compose -f docker/docker-compose.yml build
fi
