#!/usr/bin/env bash
set -euo pipefail

GAME_DB_SSH_HOST="${GAME_DB_SSH_HOST:-}"
GAME_DB_SSH_PORT="${GAME_DB_SSH_PORT:-22}"
GAME_DB_SSH_USER="${GAME_DB_SSH_USER:-}"
GAME_DB_SSH_PRIVATE_KEY_FILE="${GAME_DB_SSH_PRIVATE_KEY_FILE:-}"
GAME_DB_SSH_KNOWN_HOSTS_FILE="${GAME_DB_SSH_KNOWN_HOSTS_FILE:-}"
GAME_DB_SSH_LOCAL_PORT="${GAME_DB_SSH_LOCAL_PORT:-3337}"
GAME_DB_HOST="${GAME_DB_HOST:-127.0.0.1}"
GAME_DB_PORT="${GAME_DB_PORT:-3306}"

for REQUIRED_VARIABLE in \
    GAME_DB_SSH_HOST \
    GAME_DB_SSH_USER \
    GAME_DB_SSH_PRIVATE_KEY_FILE \
    GAME_DB_SSH_KNOWN_HOSTS_FILE
do
    if [[ -z "${!REQUIRED_VARIABLE}" ]]; then
        echo "Missing required environment variable: ${REQUIRED_VARIABLE}." >&2
        exit 1
    fi
done

echo "Opening an SSH tunnel for the game database."
echo "Laravel will use 127.0.0.1:${GAME_DB_SSH_LOCAL_PORT} while this tunnel is open."
echo "This interactive helper does not read a passphrase file; use ssh-agent or enter the key passphrase when asked."

ssh \
    -N \
    -T \
    -p "${GAME_DB_SSH_PORT}" \
    -i "${GAME_DB_SSH_PRIVATE_KEY_FILE}" \
    -L "127.0.0.1:${GAME_DB_SSH_LOCAL_PORT}:${GAME_DB_HOST}:${GAME_DB_PORT}" \
    -o ExitOnForwardFailure=yes \
    -o IdentitiesOnly=yes \
    -o ServerAliveInterval="${GAME_DB_SSH_SERVER_ALIVE_INTERVAL:-30}" \
    -o ServerAliveCountMax="${GAME_DB_SSH_SERVER_ALIVE_COUNT_MAX:-3}" \
    -o StrictHostKeyChecking=yes \
    -o UserKnownHostsFile="${GAME_DB_SSH_KNOWN_HOSTS_FILE}" \
    "${GAME_DB_SSH_USER}@${GAME_DB_SSH_HOST}"
