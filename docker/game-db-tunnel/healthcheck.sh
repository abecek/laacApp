#!/bin/sh
set -eu
first_byte="$(
    timeout "${GAME_DB_SSH_CONNECT_TIMEOUT:-10}" \
        nc 127.0.0.1 "${GAME_DB_SSH_LOCAL_PORT:-3337}" \
        | od -An -tu1 -N1 || true
)"

test -n "$(printf '%s' "${first_byte}" | tr -d '[:space:]')"
