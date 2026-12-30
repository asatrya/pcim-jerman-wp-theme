#!/usr/bin/env bash
# Builds a disposable copy of the live site at http://localhost:8090, to rehearse the cutover.
# Every run deletes the previous copy first. Needs .env (bin/start.sh creates it).
#
#   bin/site-copy.sh stand-in                                  stand-in made from the public pages
#   bin/site-copy.sh restore <dump.sql[.gz]> <wp-content folder>    restored from a backup
#
# WP-CLI in the copy: COMPOSE_PROJECT_NAME=mude-copy bin/wp.sh plugin list
# Delete the copy:    docker compose -p mude-copy down --volumes
#
# A backup holds accounts and password hashes. Keep it outside this repository, which is public.
set -euo pipefail
mode="${1:-}"
if ! { [ "$mode" = stand-in ] && [ $# -eq 1 ]; } && ! { [ "$mode" = restore ] && [ $# -eq 3 ] && [ -f "$2" ] && [ -d "$3/themes" ]; }; then
	sed -n '2,11p' "$0" >&2
	exit 1
fi
if [ "$mode" = restore ]; then
	dump="$(cd "$(dirname "$2")" && pwd)/$(basename "$2")"
	content="$(cd "$3" && pwd)"
fi
cd "$(dirname "${BASH_SOURCE[0]}")/.."
[ -f .env ] || { echo "No .env. Run bin/start.sh once." >&2; exit 1; }

export COMPOSE_PROJECT_NAME=mude-copy
export MUDE_PORT="${MUDE_COPY_PORT:-8090}"
address="http://localhost:$MUDE_PORT"
compose() { docker compose -f compose.yaml -f compose.copy.yaml "$@"; }
wp() { compose exec -T -e HTTP_HOST="localhost:$MUDE_PORT" cli wp "$@"; }
read_dump() { case "$dump" in *.gz) gzip -dc "$dump" ;; *) cat "$dump" ;; esac; }

if [ "$mode" = restore ]; then
	# The usermeta table names the prefix. A second install in the same database would give two.
	MUDE_TABLE_PREFIX="$(read_dump | sed -n 's/^CREATE TABLE [^`]*`\([A-Za-z0-9_]*\)usermeta`.*/\1/p' | sort -u)"
	if [ -z "$MUDE_TABLE_PREFIX" ] || [ "$(wc -l <<<"$MUDE_TABLE_PREFIX")" -ne 1 ]; then
		echo "Expected one WordPress usermeta table in the dump, found: ${MUDE_TABLE_PREFIX:-none}" >&2
		exit 1
	fi
	export MUDE_TABLE_PREFIX
fi

mkdir -p dist
bin/package.sh
compose down --volumes
compose up --detach --wait --quiet-pull

if [ "$mode" = stand-in ]; then
	temp_dir="$(mktemp -d)"
	trap 'rm -rf "$temp_dir"' EXIT
	python3 bin/public-site.py "$temp_dir/site.json"
	wp core install --url="$address" --title='Muhammadiyah Deutschland e.V.' --admin_user=copy-admin --admin_email=copy@example.com --skip-email >/dev/null # accounts.php sets the password
	compose cp "$temp_dir/site.json" cli:/tmp/site.json
	wp eval-file /scripts/stand-in.php /tmp/site.json --user=copy-admin
else
	compose cp "$content/." web:/var/www/html/wp-content
	# Drop-ins of the hosting provider need its cache servers.
	compose exec -T -u root web sh -c 'cd wp-content && rm -f advanced-cache.php object-cache.php db.php && chown -R www-data:www-data .'
	read_dump | compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb --skip-ssl -uroot "$MARIADB_DATABASE"'
	previous="$(wp option get home --skip-plugins --skip-themes)"
	without_scheme="${previous#*://}"
	without_www="${without_scheme#www.}"
	for origin in "https://www.$without_www" "http://www.$without_www" "https://$without_www" "http://$without_www"; do
		# Page builders keep addresses as JSON too, with escaped slashes.
		wp search-replace "$origin" "$address" --all-tables-with-prefix --skip-columns=guid --skip-plugins --skip-themes --quiet
		wp search-replace "${origin//\//\\/}" "${address//\//\\/}" --all-tables-with-prefix --skip-columns=guid --skip-plugins --skip-themes --quiet
	done
fi

wp eval-file /scripts/accounts.php --skip-plugins --skip-themes
wp rewrite flush
echo "Ready: $address (wp-admin users: copy-admin, copy-editor; passwords are in .env)"
