#!/bin/sh
set -eu
# The kit does not ship fight-project. This lane owns one ephemeral, GitHub-hosted job stack.
cd "$(dirname -- "$0")/.."
checkout=$(pwd -P)
if [ "${GITHUB_ACTIONS:-}" != true ] || [ "${RUNNER_ENVIRONMENT:-}" != github-hosted ] ||
    [ "${GITHUB_WORKSPACE:-}" != "$checkout" ] || [ -n "${PROJECT_SLIM_TASK:-}" ]; then
    echo 'Hosted Compose requires the exact GitHub-hosted job checkout and no local TASK selection.' >&2
    exit 1
fi
export PROJECT_SLIM_CHECKOUT="$checkout"
export FIGHT_AGENT_OS_DEFAULT_USER="$(id -u):$(id -g)"
exec docker compose --project-name project-slim-ci --project-directory "$checkout" \
    --env-file /dev/null --file "$checkout/compose.yaml" "$@"
