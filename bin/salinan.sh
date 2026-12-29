#!/usr/bin/env bash
# Builds a disposable copy of the live site at http://localhost:8090, to rehearse the cutover.
# Every run deletes the previous copy first. Needs .env (bin/mulai.sh creates it).
#
#   bin/salinan.sh tiruan                             stand-in made from the public pages
#   bin/salinan.sh pulihkan <dump.sql[.gz]> <wp-content folder>    restored from a backup
#
# WP-CLI in the copy: COMPOSE_PROJECT_NAME=mude-salinan bin/wp.sh plugin list
# Delete the copy:    docker compose -p mude-salinan down --volumes
#
# A backup holds accounts and password hashes. Keep it outside this repository, which is public.
set -euo pipefail
cara="${1:-}"
if ! { [ "$cara" = tiruan ] && [ $# -eq 1 ]; } && ! { [ "$cara" = pulihkan ] && [ $# -eq 3 ] && [ -f "$2" ] && [ -d "$3/themes" ]; }; then
	sed -n '2,11p' "$0" >&2
	exit 1
fi
if [ "$cara" = pulihkan ]; then
	dump="$(cd "$(dirname "$2")" && pwd)/$(basename "$2")"
	isi="$(cd "$3" && pwd)"
fi
cd "$(dirname "${BASH_SOURCE[0]}")/.."
[ -f .env ] || { echo "No .env. Run bin/mulai.sh once." >&2; exit 1; }

export COMPOSE_PROJECT_NAME=mude-salinan
export MUDE_PORT="${MUDE_SALINAN_PORT:-8090}"
alamat="http://localhost:$MUDE_PORT"
compose() { docker compose -f compose.yaml -f compose.salinan.yaml "$@"; }
wp() { compose exec -T -e HTTP_HOST="localhost:$MUDE_PORT" cli wp "$@"; }
baca() { case "$dump" in *.gz) gzip -dc "$dump" ;; *) cat "$dump" ;; esac; }

if [ "$cara" = pulihkan ]; then
	# The usermeta table names the prefix. A second install in the same database would give two.
	MUDE_AWALAN="$(baca | sed -n 's/^CREATE TABLE [^`]*`\([A-Za-z0-9_]*\)usermeta`.*/\1/p' | sort -u)"
	if [ -z "$MUDE_AWALAN" ] || [ "$(wc -l <<<"$MUDE_AWALAN")" -ne 1 ]; then
		echo "Expected one WordPress usermeta table in the dump, found: ${MUDE_AWALAN:-none}" >&2
		exit 1
	fi
	export MUDE_AWALAN
fi

mkdir -p dist
bin/paket.sh
compose down --volumes
compose up --detach --wait --quiet-pull

if [ "$cara" = tiruan ]; then
	sementara="$(mktemp -d)"
	trap 'rm -rf "$sementara"' EXIT
	python3 bin/situs-publik.py "$sementara/situs.json"
	wp core install --url="$alamat" --title='Muhammadiyah Deutschland e.V.' --admin_user=salinan-admin --admin_email=salinan@example.com --skip-email >/dev/null # akun.php sets the password
	compose cp "$sementara/situs.json" cli:/tmp/situs.json
	wp eval-file /skrip/tiruan.php /tmp/situs.json --user=salinan-admin
else
	compose cp "$isi/." web:/var/www/html/wp-content
	# Drop-ins of the hosting provider need its cache servers.
	compose exec -T -u root web sh -c 'cd wp-content && rm -f advanced-cache.php object-cache.php db.php && chown -R www-data:www-data .'
	baca | compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb --skip-ssl -uroot "$MARIADB_DATABASE"'
	lama="$(wp option get home --skip-plugins --skip-themes)"
	tanpa_skema="${lama#*://}"
	tanpa_www="${tanpa_skema#www.}"
	for asal in "https://www.$tanpa_www" "http://www.$tanpa_www" "https://$tanpa_www" "http://$tanpa_www"; do
		# Page builders keep addresses as JSON too, with escaped slashes.
		wp search-replace "$asal" "$alamat" --all-tables-with-prefix --skip-columns=guid --skip-plugins --skip-themes --quiet
		wp search-replace "${asal//\//\\/}" "${alamat//\//\\/}" --all-tables-with-prefix --skip-columns=guid --skip-plugins --skip-themes --quiet
	done
fi

wp eval-file /skrip/akun.php --skip-plugins --skip-themes
wp rewrite flush
echo "Ready: $alamat (wp-admin users: salinan-admin, salinan-editor; passwords are in .env)"
