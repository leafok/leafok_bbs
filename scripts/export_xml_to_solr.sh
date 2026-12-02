#!/bin/sh
#
# Export article XML from the database and push it into the Solr index.
#
# The exporter prints integer article ids on stdout; each id maps to
# export_xml/<id>.xml.
#
# The Solr endpoint and credentials are read from conf/solr.conf.sh; copy it
# from TODO/conf/solr.conf.sh and adjust it (they are never hardcoded here).
#
# PHP_BIN / CURL_BIN may be overridden when the binaries are not on cron's PATH.
set -eu

BBS_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
CURL_BIN="${CURL_BIN:-curl}"

SOLR_CONF="$BBS_ROOT/conf/solr.conf.sh"
if [ ! -r "$SOLR_CONF" ]; then
	echo "Missing Solr config: $SOLR_CONF (copy it from TODO/conf/solr.conf.sh)" >&2
	exit 1
fi
# shellcheck source=/dev/null
. "$SOLR_CONF"

# Defaults for the non-secret settings; SOLR_USER/SOLR_PASS must come from the
# config file so credentials are not embedded in the script.
: "${SOLR_URL:=http://localhost:8983/solr}"
: "${SOLR_CORE:=lbbs}"
if [ -z "${SOLR_USER:-}" ] || [ -z "${SOLR_PASS:-}" ]; then
	echo "conf/solr.conf.sh must define SOLR_USER and SOLR_PASS" >&2
	exit 1
fi

export_dir="$BBS_ROOT/export_xml"
id_list="$(mktemp)"

cleanup() {
	rm -f "$id_list"
}
trap cleanup EXIT

# Export first so a failure here is reported as an export error instead of
# being mistaken for a bad Solr update.
if ! "$PHP_BIN" "$BBS_ROOT/manage/export_article.php" > "$id_list"; then
	echo "Export XML data failed!" >&2
	exit 1
fi

while IFS= read -r file; do
	# Only numeric ids name exported files; skip any stray output.
	case "$file" in
		'' | *[!0-9]*) continue ;;
	esac

	printf '%s\n' "$file"
	if ! "$CURL_BIN" --fail --silent --show-error \
		-X POST -H 'Content-type: text/xml' \
		-u "$SOLR_USER:$SOLR_PASS" \
		--data-binary "@$export_dir/$file.xml" \
		"$SOLR_URL/$SOLR_CORE/update"; then
		echo "Solr update failed for article $file" >&2
		exit 2
	fi
done < "$id_list"
