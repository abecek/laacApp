#!/bin/sh
set -eu

. /usr/local/libexec/laac-duration.sh

connect_timeout=$(tunnel_duration_seconds GAME_DB_SSH_CONNECT_TIMEOUT_TIME 10s 60)
first_byte="$(
    timeout "$connect_timeout" \
        nc 127.0.0.1 "${GAME_DB_SSH_LOCAL_PORT:-3337}" \
        | od -An -tu1 -N1 || true
)"

test -n "$(printf '%s' "${first_byte}" | tr -d '[:space:]')"
