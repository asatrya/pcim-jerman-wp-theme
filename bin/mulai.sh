#!/usr/bin/env bash
# Starts the local WordPress site and sets it up. Safe to run again.
# Second instance: COMPOSE_PROJECT_NAME=mude-dua MUDE_PORT=8089 bin/mulai.sh
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

# As Compose reads it: the environment wins over .env, and the last line in .env wins.
nilai() {
	printf '%s' "${!1:-$(sed -n "s/^$1=//p" .env 2>/dev/null | tail -n 1)}"
}

project="$(nilai COMPOSE_PROJECT_NAME)"
project="${project:-mude}"
# A new password would not open an existing database.
if [ -z "$(nilai MUDE_DB_PASSWORD)" ] && docker volume inspect "${project}_db" >/dev/null 2>&1; then
	echo "The database of '$project' exists, but its password (MUDE_DB_PASSWORD) is not in .env." >&2
	echo "Restore .env, or delete this local site with all its content:" >&2
	echo "  (cd / && docker compose -p $project down) && docker volume rm ${project}_db ${project}_wordpress" >&2
	exit 1
fi

(umask 077 && touch .env)
# A hand-edited file may lack the last line break.
[ -z "$(tail -c 1 .env)" ] || echo >> .env
for name in MUDE_DB_PASSWORD MUDE_ADMIN_PASSWORD MUDE_EDITOR_PASSWORD; do
	[ -n "$(nilai "$name")" ] || printf '%s=%s\n' "$name" "$(openssl rand -hex 16)" >> .env
done

if ! docker compose up --detach --wait --quiet-pull; then
	docker compose logs --tail 15 db >&2
	echo "The start failed. The database log is above. Unless it says to delete the database, run bin/mulai.sh again: an unfinished first setup starts over. If the log says \"Access denied\", the database password in .env does not match the existing database." >&2
	exit 1
fi
docker compose exec -T cli sh /skrip/siapkan.sh
