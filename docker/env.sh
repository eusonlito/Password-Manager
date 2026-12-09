#!/bin/bash

PUBLIC_DEFAULT_APP_KEY='base64:YDd7vBg1pOO9e44ROzZT9MUkfB4p6aKBswlyuNJrxQo='

env_sudo() {
    if [ "${DOCKER_SUDO+x}" = "x" ]; then
        if [ -n "$DOCKER_SUDO" ]; then
            "$DOCKER_SUDO" "$@"
        else
            "$@"
        fi
    elif [ "$(id -u)" -eq 0 ]; then
        "$@"
    else
        sudo "$@"
    fi
}

env_read_value() {
    local env_file="$1"
    local key_name="$2"
    local line=""
    local raw=""
    local found=""

    while IFS= read -r line || [ -n "$line" ]; do
        line="${line%$'\r'}"

        case "$line" in
            ''|\#*)
                continue
                ;;
        esac

        if [[ "$line" =~ ^[[:space:]]*(export[[:space:]]+)?${key_name}[[:space:]]*=(.*)$ ]]; then
            raw="${BASH_REMATCH[2]}"
            raw="${raw#"${raw%%[![:space:]]*}"}"
            raw="${raw%"${raw##*[![:space:]]}"}"

            if [[ "$raw" =~ ^\"(.*)\"$ ]]; then
                raw="${BASH_REMATCH[1]}"
            elif [[ "$raw" =~ ^\'(.*)\'$ ]]; then
                raw="${BASH_REMATCH[1]}"
            fi

            found="$raw"
        fi
    done < "$env_file"

    printf '%s' "$found"
}

env_is_valid_app_key() {
    local key="$1"
    local encoded=""
    local byte_count=0

    if [ -z "$key" ]; then
        return 1
    fi

    if [[ "$key" == base64:* ]]; then
        encoded="${key#base64:}"

        if [ -z "$encoded" ] || ! [[ "$encoded" =~ ^[A-Za-z0-9+/]+={0,2}$ ]]; then
            return 1
        fi

        byte_count="$(printf '%s' "$encoded" | base64 -d 2>/dev/null | wc -c | tr -d '[:space:]')" || return 1

        [ "$byte_count" -eq 32 ]
        return $?
    fi

    byte_count="$(LC_ALL=C printf '%s' "$key" | wc -c | tr -d '[:space:]')"
    [ "$byte_count" -eq 32 ]
}

env_generate_app_key() {
    local key=""

    if command -v openssl >/dev/null 2>&1; then
        key="base64:$(openssl rand -base64 32 | tr -d '\r\n')"
    else
        key="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\r\n')"
    fi

    if ! env_is_valid_app_key "$key"; then
        echo "ERROR: Failed to generate a valid 32-byte APP_KEY." >&2
        return 1
    fi

    printf '%s' "$key"
}

env_set_permissions() {
    local env_file="$1"
    local display_name="${2:-$env_file}"
    local owner="${SUDO_USER:-$(id -un)}"

    if env_sudo chown "${owner}:33" "$env_file" >/dev/null 2>&1; then
        env_sudo chmod 640 "$env_file"
    else
        chmod 600 "$env_file"
        echo "WARNING: Could not assign group 33 (www-data) to ${display_name}. Ensure UID/GID 33 can read it inside the container (e.g. sudo chgrp 33 ${display_name} && sudo chmod 640 ${display_name})." >&2
    fi
}

env_dir_has_data() {
    local dir="$1"
    local entry=""
    local base=""

    if [ ! -d "$dir" ]; then
        return 1
    fi

    while IFS= read -r -d '' entry; do
        base="$(basename "$entry")"

        case "$base" in
            .gitignore|.dockerignore|.gitkeep)
                continue
                ;;
            *)
                return 0
                ;;
        esac
    done < <(find "$dir" -mindepth 1 -maxdepth 1 -print0 2>/dev/null)

    return 1
}

env_validate_app_key() {
    local env_file="$1"
    local app_key=""

    if [ -d "$env_file" ]; then
        echo "ERROR: ${env_file} is a directory instead of a file (often created when Docker mounts a missing file)." >&2
        echo "Remove the empty directory and restore your original .env file before continuing." >&2
        return 1
    fi

    if [ ! -f "$env_file" ] || [ ! -r "$env_file" ]; then
        echo "ERROR: Missing or unreadable ${env_file}. Restore your original .env file or run ./docker/build.sh on a fresh installation." >&2
        return 1
    fi

    app_key="$(env_read_value "$env_file" APP_KEY)"

    if [ -z "$app_key" ]; then
        echo "ERROR: APP_KEY is empty in ${env_file}." >&2
        echo "Do not generate a new key if you already have encrypted data; restore your original .env file." >&2
        echo "For a new empty installation, generate a key with: php artisan key:generate (or remove .env on an empty directory and run ./docker/build.sh)." >&2
        return 1
    fi

    if [ "$app_key" = "$PUBLIC_DEFAULT_APP_KEY" ]; then
        echo "ERROR: ${env_file} is using the old public template APP_KEY. Startup aborted to protect your data." >&2
        echo "If this is a new installation with no data, replace APP_KEY with a fresh random key (e.g. openssl rand -base64 32 prefixed with base64:)." >&2
        echo "If this installation already stores credentials or attachments:" >&2
        echo "  1. Back up the database, storage/app/private and .env." >&2
        echo "  2. Keep the previous key in APP_PREVIOUS_KEYS in .env and set a new unique APP_KEY." >&2
        echo "  3. Start the container and run: php artisan maintenance:encryption:reencrypt --dry-run" >&2
        echo "  4. Run: php artisan maintenance:encryption:reencrypt" >&2
        echo "  5. Remove APP_PREVIOUS_KEYS from .env and restart the container." >&2
        return 2
    fi

    if ! env_is_valid_app_key "$app_key"; then
        echo "ERROR: APP_KEY in ${env_file} is not a valid 32-byte AES-256-CBC key (expected base64:<44 chars> or 32-byte key)." >&2
        return 1
    fi

    return 0
}
