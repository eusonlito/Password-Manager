#!/bin/bash

set -euo pipefail

cd "$(dirname "$0")/.."

# shellcheck source=docker/env.sh
source ./docker/env.sh

env_validate_app_key .env

if [ ! -f docker/docker-compose.yml ]; then
    echo "ERROR: docker/docker-compose.yml not found. Run ./docker/build.sh first or copy docker/docker-compose.yml.example." >&2
    exit 1
fi

if env_sudo docker compose version >/dev/null 2>&1; then
    env_sudo docker compose -f docker/docker-compose.yml up -d
else
    env_sudo docker-compose -f docker/docker-compose.yml up -d
fi
