#!/bin/sh
# Sourced by host-only entry points. Resolve the managed CLI once per invocation.
run_host_tooling() {
    capabilities=$1
    shift
    launcher=${FIGHT_TOOLING_LAUNCHER:-${HOME:?HOME is required}/.fight-php-tooling/fight-tooling}
    if [ ! -x "$launcher" ]; then
        echo 'Fight PHP tooling is not installed. Use the verified managed setup in docs/engineering/LOCAL_TOOLING.md.' >&2
        exit 1
    fi
    pair=${FIGHT_TOOLING_PAIR:-}
    if [ -z "$pair" ]; then
        identity=$("$launcher" discover active 1 "$capabilities") || {
            echo 'Select a compatible managed Fight PHP tooling pair; see docs/engineering/LOCAL_TOOLING.md.' >&2
            exit 1
        }
        pair=$(printf '%s\n' "$identity" | sed -n 's/.*"pair":"\([0-9a-f]*\)".*/\1/p')
        if [ "${#pair}" -ne 64 ]; then
            echo 'Cannot read the managed Fight PHP tooling pair.' >&2
            exit 1
        fi
    fi
    exec "$launcher" run "$pair" 1 "$capabilities" "$@"
}
