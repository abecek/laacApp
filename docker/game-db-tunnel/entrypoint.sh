#!/bin/sh
set -eu

. /usr/local/libexec/laac-duration.sh

connect_timeout=$(tunnel_duration_seconds GAME_DB_SSH_CONNECT_TIMEOUT_TIME 10s 60)
keepalive_interval=$(
    tunnel_duration_seconds GAME_DB_SSH_SERVER_ALIVE_INTERVAL_TIME 30s 300
)

require_value() {
    variable_name="$1"
    variable_value="$(printenv "${variable_name}" 2>/dev/null || true)"

    if [ -z "${variable_value}" ]; then
        echo "Required game database SSH configuration is missing: ${variable_name}." >&2
        exit 1
    fi
}

require_file() {
    variable_name="$1"
    file_path="$(printenv "${variable_name}" 2>/dev/null || true)"

    require_value "${variable_name}"

    if [ ! -f "${file_path}" ] || [ ! -s "${file_path}" ]; then
        echo "Required game database SSH secret file is unavailable: ${variable_name}." >&2
        exit 1
    fi
}

require_private_file_permissions() {
    variable_name="$1"
    file_path="$(printenv "${variable_name}" 2>/dev/null || true)"

    require_file "${variable_name}"

    file_mode="$(stat -c '%a' "${file_path}" 2>/dev/null || true)"

    case "${file_mode}" in
        400|600)
            ;;
        *)
            echo "Unsafe permissions for game database SSH secret: ${variable_name} must use mode 0400 or 0600." >&2
            exit 1
            ;;
    esac
}

require_port() {
    variable_name="$1"
    port="$(printenv "${variable_name}" 2>/dev/null || true)"

    case "${port}" in
        ''|*[!0-9]*)
            echo "Invalid port in game database SSH configuration: ${variable_name}." >&2
            exit 1
            ;;
    esac

    if [ "${port}" -lt 1 ] || [ "${port}" -gt 65535 ]; then
        echo "Invalid port in game database SSH configuration: ${variable_name}." >&2
        exit 1
    fi
}

require_value GAME_DB_SSH_HOST
require_port GAME_DB_SSH_PORT
require_value GAME_DB_SSH_USER
require_value GAME_DB_HOST
require_port GAME_DB_PORT
require_port GAME_DB_SSH_LOCAL_PORT
require_private_file_permissions GAME_DB_SSH_PRIVATE_KEY_FILE
require_private_file_permissions GAME_DB_SSH_KNOWN_HOSTS_FILE

if [ -n "${GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE:-}" ]; then
    require_private_file_permissions GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE
fi

runtime_directory="$(mktemp -d)"
runtime_private_key="${runtime_directory}/private_key"
runtime_known_hosts="${runtime_directory}/known_hosts"
askpass_program="${GAME_DB_SSH_ASKPASS_PROGRAM:-/usr/local/libexec/laac-ssh-askpass}"

cleanup() {
    rm -rf "${runtime_directory}"
}

trap cleanup EXIT INT TERM

cp "${GAME_DB_SSH_PRIVATE_KEY_FILE}" "${runtime_private_key}"
cp "${GAME_DB_SSH_KNOWN_HOSTS_FILE}" "${runtime_known_hosts}"
chmod 0600 "${runtime_private_key}" "${runtime_known_hosts}"

eval "$(ssh-agent -s)" >/dev/null

if [ -n "${GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE:-}" ]; then
    if [ ! -x "${askpass_program}" ]; then
        echo 'The configured SSH askpass helper is unavailable.' >&2
        exit 1
    fi

    export SSH_ASKPASS="${askpass_program}"
    export SSH_ASKPASS_REQUIRE=force
    export DISPLAY=laac-ssh-agent

    if ! setsid -w ssh-add "${runtime_private_key}" </dev/null >/dev/null 2>&1; then
        echo 'The SSH private key could not be unlocked with the configured passphrase.' >&2
        exit 1
    fi

    unset DISPLAY SSH_ASKPASS SSH_ASKPASS_REQUIRE
else
    if ! ssh-add "${runtime_private_key}" </dev/null >/dev/null 2>&1; then
        echo 'The SSH private key could not be loaded; it may require a passphrase file.' >&2
        exit 1
    fi
fi

export AUTOSSH_GATETIME=0

exec autossh -M 0 \
    -N \
    -T \
    -p "${GAME_DB_SSH_PORT}" \
    -i "${runtime_private_key}" \
    -L "127.0.0.1:${GAME_DB_SSH_LOCAL_PORT}:${GAME_DB_HOST}:${GAME_DB_PORT}" \
    -o BatchMode=yes \
    -o ConnectTimeout="$connect_timeout" \
    -o ExitOnForwardFailure=yes \
    -o IdentitiesOnly=yes \
    -o PasswordAuthentication=no \
    -o KbdInteractiveAuthentication=no \
    -o PreferredAuthentications=publickey \
    -o ServerAliveInterval="$keepalive_interval" \
    -o ServerAliveCountMax="${GAME_DB_SSH_SERVER_ALIVE_COUNT_MAX:-3}" \
    -o StrictHostKeyChecking=yes \
    -o UserKnownHostsFile="${runtime_known_hosts}" \
    "${GAME_DB_SSH_USER}@${GAME_DB_SSH_HOST}"
