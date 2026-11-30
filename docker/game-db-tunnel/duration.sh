#!/bin/sh

# OpenSSH and the health check consume whole seconds.
tunnel_duration_seconds() (
    name=$1
    default=$2
    maximum=$3
    duration=$(printenv "$name") || duration=$default

    if ! LAAC_DURATION="$duration" awk -v maximum="$maximum" '
        BEGIN {
            text = tolower(ENVIRON["LAAC_DURATION"])
            gsub(/^[[:blank:]]+|[[:blank:]]+$/, "", text)
            if (text !~ /^[0-9]+[[:blank:]]*[smhd]$/) exit 1
            unit = substr(text, length(text), 1)
            multipliers["s"] = 1; multipliers["m"] = 60; multipliers["h"] = 3600; multipliers["d"] = 86400
            seconds = (text + 0) * multipliers[unit]
            if (seconds < 1 || seconds > maximum) exit 1
            printf "%.0f\n", seconds
        }
    '; then
        printf 'Invalid duration for %s. Enter a time between 1s and %ss.\n' "$name" "$maximum" >&2
        return 1
    fi
)
