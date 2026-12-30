#!/bin/sh
# Runs in the cli container, called by bin/start.sh. Every step skips what is already done.
set -eu

POLYLANG=3.9.3

# Before the installation WordPress guesses its address from HTTP_HOST, which PHP logs as missing.
export HTTP_HOST="${MUDE_URL#http://}"

files_ready() {
	grep -qs "Version: *$POLYLANG\$" wp-content/plugins/polylang/polylang.php &&
		[ -e wp-content/languages/id_ID.mo ] &&
		[ -e wp-content/languages/de_DE.mo ] &&
		[ -e wp-content/languages/en_GB.mo ]
}

install_site() {
	wp core is-installed || wp core install \
		--url="$MUDE_URL" \
		--title='Muhammadiyah Deutschland e.V.' \
		--admin_user=admin \
		--admin_password="$MUDE_ADMIN_PASSWORD" \
		--admin_email=admin@example.com \
		--skip-email
	# One after the other: each installer first empties the shared wp-content/upgrade.
	if ! files_ready; then
		wp plugin install polylang --version="$POLYLANG" --force
		wp language core install id_ID de_DE en_GB
	fi
	wp plugin activate polylang mude-core
	# Polylang now wants to redirect to its wizard. WP-CLI fakes an admin request for some commands,
	# such as theme activate, and the redirect would end such a command without a message.
	wp transient delete pll_activation_redirect
	wp theme activate mude
	wp eval-file /scripts/configure.php
}

# On a finished site one WP-CLI call is enough. configure.php fails when the site is not installed or not activated.
if ! files_ready || ! wp eval-file /scripts/configure.php >/dev/null 2>&1; then
	install_site
fi

echo "Ready: $MUDE_URL (wp-admin users: admin, editor; passwords are in .env)"
