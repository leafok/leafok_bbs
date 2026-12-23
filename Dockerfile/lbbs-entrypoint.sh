#!/bin/sh
set -eu

gen_ex_source="${GEN_EX_SOURCE_DIR:-/usr/share/lbbs/gen_ex}"
gen_ex_docroot="${GEN_EX_DOCROOT_DIR:-/var/www/html/gen_ex}"

if [ -d "$gen_ex_source" ] && [ -d "$gen_ex_docroot" ]; then
	if ! cp -a "$gen_ex_source/." "$gen_ex_docroot/" 2>/dev/null; then
		echo "lbbs-entrypoint: warning: failed to update $gen_ex_docroot" >&2
	fi
fi

exec "$@"
