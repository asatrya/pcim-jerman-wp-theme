#!/usr/bin/env bash
# Runs WP-CLI in the running local site, for example: bin/wp.sh plugin list
# Other instance: COMPOSE_PROJECT_NAME=mude-second bin/wp.sh plugin list
set -euo pipefail
file="$(dirname "${BASH_SOURCE[0]}")/../compose.yaml"

if [ -t 0 ] && [ -t 1 ]; then
	exec docker compose -f "$file" exec cli wp "$@"
fi
exec docker compose -f "$file" exec -T cli wp "$@"
