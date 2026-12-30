#!/bin/sh
# Checks the syntax of every PHP file in the theme, the plugin and the must-use plugins.
#
# Usage: bin/check-php.sh        (needs `php` on the PATH)
set -eu
cd "$(dirname "$0")/.."

theme=wp-content/themes/mude
plugin=wp-content/plugins/mude-core
mu=wp-content/mu-plugins
for folder in "$theme" "$plugin" "$mu"; do
	[ -d "$folder" ] || { echo "ERROR: folder not found: $folder" >&2; exit 1; }
done

php -r 'echo "PHP ", PHP_VERSION, "\n";'
# One file per call: `php -l` ignores further files before PHP 8.3.
# `exit 1` keeps xargs going after an error (255 stops it), so all errors are listed.
find "$theme" "$plugin" "$mu" -type f -name '*.php' -print0 | xargs -0 -n 1 -P 4 sh -c 'php -l "$1" || exit 1' sh
