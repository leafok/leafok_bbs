<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// A view is included after the entry script has rolled back its read transaction and closed the
	// connection, so a view that queries is not a slow path - it is a bug, and it is a bug whose
	// symptom would otherwise be a "server has gone away" failure of whatever statement happened to
	// come first. Two things hold that line: the query layer refuses once a view key has been
	// resolved, and this case reads every shipped view for a query call, so a new view fails here
	// without anyone having to reach it over HTTP first.

	chdir(BBS_DIR);

	require_once BBS_ROOT . "/lib/db_query.inc.php";
	require_once BBS_ROOT . "/lib/db_open.inc.php";
	require_once BBS_ROOT . "/bbs/theme.inc.php";

	mysqli_report(MYSQLI_REPORT_OFF);

	// the calls that reach the database, in the form a view would write them
	const VIEW_QUERY_CALLS = array("bbs_q(", "bbs_q_one(", "bbs_q_value(", "bbs_q_exec(", "bbs_stmt(",
		"bbs_insert_id(", "mysqli_query(", "mysqli_multi_query(", "->query(", "->multi_query(",
		"->prepare(", "->real_query(", "bbs_tx_begin(", "bbs_tx_commit(");

	function view_query_files() : array
	{
		$files = glob(BBS_DIR . "/themes/*/*.view.php");

		// the footers are included by views and run in the same scope, so the same rule covers them
		array_push($files, BBS_DIR . "/foot.inc.php");
		$files = array_merge($files, glob(BBS_DIR . "/themes/*/foot.inc.php"));

		return $files;
	}

	return array(
		"no shipped view reaches the database" => function () {
			$files = view_query_files();

			assert_true(count($files) >= 30, "the scan found the views to judge: " . count($files));

			$offenders = array();

			foreach ($files as $file)
			{
				$src = (string) file_get_contents($file);

				// comments are not calls, and the shipped views carry the rule as a comment
				$code = preg_replace("/\\/\\/[^\\n]*|#[^\\n]*|\\/\\*.*?\\*\\//s", "", $src);

				foreach (VIEW_QUERY_CALLS as $call)
				{
					if (str_contains($code, $call))
					{
						array_push($offenders, basename(dirname($file)) . "/" . basename($file) . " -> " . $call);
					}
				}
			}

			assert_same(array(), $offenders, "views that query: " . implode("; ", $offenders));
		},

		// the runtime half: the same rule enforced where it cannot be missed
		"the query layer refuses once a view has been resolved" => function () {
			global $db_conn;

			assert_true(!bbs_db_view_only(), "the flag is clear when the case starts");

			$path = get_theme_file("view/list", "default");
			assert_true(is_string($path) && str_contains($path, "/list.view.php"),
				"the view key still resolves: " . var_export($path, true));
			assert_true(bbs_db_view_only(), "and resolving it tells the query layer a view follows");

			$thrown = null;

			try
			{
				bbs_q($db_conn, "SELECT 1", array());
			}
			catch (Throwable $e)
			{
				$thrown = $e;
			}

			assert_true($thrown !== null, "a statement after that point must not be attempted");

			// LogicException, not BbsDbError: the entry scripts catch BbsDbError 73 times and would
			// turn a programming error into the retryable "database operation failed" envelope
			assert_true($thrown instanceof LogicException && !($thrown instanceof BbsDbError),
				"and it is a programming error, not a data error: " . get_class($thrown));
			assert_contains("a view must not query the database", $thrown->getMessage(),
				"said in terms of the rule it broke: " . $thrown->getMessage());
		},

		// and the guard is per request: the runner clears it, so a case that resolved a view cannot
		// leave the next one unable to query
		"the guard does not outlive the request that raised it" => function () {
			global $db_conn;

			assert_true(!bbs_db_view_only(), "the flag is clear when the case starts");

			$rows = bbs_q($db_conn, "SELECT 1 AS one", array());
			assert_same(1, intval($rows[0]["one"]), "a fresh request can still query");
		},
	);
