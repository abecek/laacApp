#!/bin/sh
set -eu

if [ -z "${GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE:-}" ]; then
    exit 1
fi

exec cat "${GAME_DB_SSH_PRIVATE_KEY_PASSPHRASE_FILE}"
