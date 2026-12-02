#!/bin/sh
#
# Regenerate the "best of" (excerpt) pages that were flagged for update.
# Quiet on success so it is suitable for cron.
#
# PHP_BIN may be overridden from the environment when php is not on cron's PATH.
set -eu

BBS_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"

"$PHP_BIN" "$BBS_ROOT/manage/gen_ex_daily.php" > /dev/null
