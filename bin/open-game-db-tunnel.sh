#!/usr/bin/env bash
set -euo pipefail

REMOTE_USER="${REMOTE_USER:-ubuntu}"
REMOTE_HOST="${REMOTE_HOST:-remote-staging-server}"
LOCAL_PORT="${LOCAL_PORT:-3337}"
REMOTE_DB_HOST="${REMOTE_DB_HOST:-127.0.0.1}"
REMOTE_DB_PORT="${REMOTE_DB_PORT:-3306}"

echo "Opening an SSH tunnel for the game database."
echo "Use GAME_DB_HOST=127.0.0.1 and GAME_DB_PORT=${LOCAL_PORT} while this tunnel is open."
echo "Do not use this helper for direct production database access by default."

ssh -L "${LOCAL_PORT}:${REMOTE_DB_HOST}:${REMOTE_DB_PORT}" "${REMOTE_USER}@${REMOTE_HOST}"
