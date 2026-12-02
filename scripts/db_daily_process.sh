#!/bin/sh
#
# Daily database maintenance: purge stale data, repair counters, recalculate
# scores and lift expired bans. Intended for cron.
#
# PHP_BIN may be overridden from the environment when php is not on cron's PATH.
set -eu

# Resolve the application root from this script's location so the job keeps
# working regardless of where the project is deployed.
BBS_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"

"$PHP_BIN" "$BBS_ROOT/manage/db_cleanup.php"
"$PHP_BIN" "$BBS_ROOT/manage/db_repair.php"
"$PHP_BIN" "$BBS_ROOT/manage/score_calculate.php"
"$PHP_BIN" "$BBS_ROOT/manage/unban_user.php"
