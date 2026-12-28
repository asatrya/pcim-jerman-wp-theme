#!/usr/bin/env bash
# Entrypoint of the db container, in front of the image's own docker-entrypoint.sh.
set -euo pipefail

data=/var/lib/mysql
# Exists from the start of the first setup until its end.
mark="$data/.mude-setup-unfinished"

if [ -e "$mark" ]; then
	# The server never ran on these files after the setup stopped, so they hold no content.
	echo "[mude] The last database setup did not finish. Starting it again." >&2
	find "$data" -mindepth 1 -maxdepth 1 ! -path "$mark" -exec rm -rf {} +
fi

if [ ! -d "$data/mysql" ]; then
	touch "$mark"
	# The image runs this after it has created the database and its user.
	echo "rm '$mark'" > /docker-entrypoint-initdb.d/zz-mude.sh
elif [ ! -d "$data/$MARIADB_DATABASE" ]; then
	# A setup that stopped before this script existed. The image would start it as if it were complete.
	echo "[mude] This database was never set up completely. Delete it: docker compose -p $MUDE_PROJECT down --volumes" >&2
	exit 1
fi

# The image gives up on its temporary server after 30 tries of about a second. A loaded or
# emulated machine needs more, and the entrypoint has no setting for it.
patched=/usr/local/bin/mude-entrypoint.sh
sed 's/{30\.\.0}/{300..0}/' /usr/local/bin/docker-entrypoint.sh > "$patched"
grep -q '{300..0}' "$patched" || echo "[mude] The image changed: its short start limit still applies." >&2
chmod +x "$patched"
exec "$patched" "$@"
