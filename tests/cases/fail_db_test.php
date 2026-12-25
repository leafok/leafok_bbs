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

	// bbs_fail_db answers and then exits, so the response has to come from a
	// separate process. conf files are read relative to the working directory,
	// which is the entry script's own directory for every page that uses it.
	function faildb_run(string $code, string $mode) : array
	{
		$out_file = tempnam(sys_get_temp_dir(), "faildb_out_");
		$err_file = tempnam(sys_get_temp_dir(), "faildb_err_");

		$cmd = "cd " . escapeshellarg(BBS_DIR) . " && " . escapeshellarg(PHP_BINARY) .
			" -r " . escapeshellarg($code) . " " . escapeshellarg($mode) .
			" > " . escapeshellarg($out_file) . " 2> " . escapeshellarg($err_file);

		exec($cmd, $ignored, $status);

		$result = array(
			"status" => $status,
			"stdout" => file_get_contents($out_file),
			"stderr" => file_get_contents($err_file),
		);
		unlink($out_file);
		unlink($err_file);

		return $result;
	}

	// Only directories the repository carries. www/ holds the legacy site, which is ignored
	// rather than tracked, so a checkout does not have it and a case cannot say anything about
	// files git has never seen
	const DT_DIRS = array("bbs", "lib", "manage", "scripts", "gen_ex", "export_xml", "stat");

	// The statements that read the driver error, with the line breaks flattened so a
	// call wrapped over three lines is still one statement. Both spellings count: the
	// function form the pages use and the property form a connection object answers with,
	// which is what the connection layer used before it was changed.
	const DT_FUNCTION = '/[^;{}]*mysqli_error\s*\([^;{}]*;/';
	const DT_PROPERTY = '/[^;{}]*(->(connect_error|error)\b|getMessage\s*\()[^;{}]*;/';

	function dt_reads(string $text, string $pattern) : array
	{
		// Comments are dropped before the text is flattened, for two reasons: a comment
		// naming a logging helper would otherwise merge into the statement under it and
		// hide a real leak, and a comment above an echo would otherwise read as one
		$clean = preg_replace('/^[ \t]*(\/\/|#)[^\n]*$/m', "", $text);
		$clean = preg_replace('/\/\*.*?\*\//s', "", $clean);

		preg_match_all($pattern, preg_replace('/\s+/', " ", $clean), $found);

		return $found[0];
	}

	function dt_statements(string $text) : array
	{
		return array_merge(dt_reads($text, DT_FUNCTION), dt_reads($text, DT_PROPERTY));
	}

	// Of those, the ones that put the text where a caller can see it: echoed, printed,
	// built into a string, or assigned into the message a client reads. The logging helpers
	// take the text and answer with the fixed wording, and a branch on the error is a
	// condition rather than a report
	function dt_emitters(string $text) : array
	{
		$kept = array();

		foreach (dt_statements($text) as $statement)
		{
			if (str_contains($statement, "bbs_db_error_logged") || str_contains($statement, "bbs_cli_db_error") ||
				str_contains($statement, "error_log(") || str_contains($statement, "trigger_error("))
			{
				continue;
			}

			if (preg_match('/(^|[\s(])(echo|print)\b|=\s*"|\["message"\]\s*=/', $statement))
			{
				$kept[] = $statement;
			}
		}

		return $kept;
	}

	function dt_files() : array
	{
		static $files = null;

		if ($files == null)
		{
			$files = array();
			foreach (DT_DIRS as $dir)
			{
				if (!is_dir(BBS_ROOT . "/" . $dir))
				{
					continue;
				}

				foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BBS_ROOT . "/" . $dir)) as $fi)
				{
					if (!$fi->isDir() && strcasecmp(substr($fi->getFilename(), -4), ".php") == 0)
					{
						array_push($files, $fi->getPathname());
					}
				}
			}
			sort($files);
		}

		return $files;
	}

	// The statement is deliberately shaped like a real failure: it names a table,
	// quotes the statement and carries a submitted value
	$code = <<<'CODE'
		$_SERVER["REQUEST_METHOD"] = "GET";
		$_SERVER["SCRIPT_NAME"] = "/bbs/list.php";
		require "bootstrap.inc.php";

		$e = new BbsDbError("Table 'fenglin.section_hidden' doesn't exist");
		if (($argv[1] ?? "") !== "nosql")
		{
			$e->sql = "SELECT * FROM section_hidden WHERE UID = 1 AND title = 'a submitted value'";
		}

		bbs_fail_db(bbs_result_set(), "Query article list error: ", $e);
		CODE;

	return array(
		"a query failure answers a generic message and never the driver text" => function () use ($code) {
			$run = faildb_run($code, "withsql");

			assert_same(0, $run["status"], "the process ends through bbs_json");

			$body = json_decode($run["stdout"], true);
			assert_true(is_array($body), "the response is the json envelope: " . $run["stdout"]);
			assert_same(-2, $body["return"]["code"], "the failure code is unchanged");
			assert_same("数据库操作失败，请稍后重试", $body["return"]["message"],
				"the message says only that the operation failed");

			foreach (array("doesn", "fenglin", "SELECT", "section_hidden", "Mysqli", "submitted") as $leak)
			{
				assert_not_contains($leak, $run["stdout"], "the response hides " . $leak);
			}
		},
		"the same failure is written to the error log with what went wrong" => function () use ($code) {
			$run = faildb_run($code, "withsql");

			assert_contains("Query article list error:", $run["stderr"], "the step that failed is named");
			assert_contains("doesn't exist", $run["stderr"], "the driver text is kept for the log");
			assert_contains("SELECT * FROM section_hidden", $run["stderr"], "the statement is kept for the log");
		},
		"a failure without a statement still answers and logs" => function () use ($code) {
			// bbs_tx_begin and bbs_tx_commit raise BbsDbError with no statement set
			$run = faildb_run($code, "nosql");

			$body = json_decode($run["stdout"], true);
			assert_same(-2, $body["return"]["code"], "the transaction failure keeps the same code");
			assert_same("数据库操作失败，请稍后重试", $body["return"]["message"], "and the same message");
			assert_contains("Query article list error:", $run["stderr"], "and is still logged");
		},

		// Whole statements, not lines: the helper name can sit on the line above the
		// mysqli_error() argument, and a per-line scan reads that as a leak
		"the driver-text scanner reads the shape it claims to read" => function () {
			$shapes = array(
				'echo ("Query section error: " . mysqli_error($db_conn));' => 1,
				'echo "Query article list error: " . mysqli_error($db_conn);' => 1,
				'print mysqli_error($db_conn);' => 1,
				'$result_set["return"]["message"] = "Mysqli error: " . mysqli_error($db_conn);' => 1,
				// the property and exception forms, which is how the connection layer
				// used to answer before it was changed
				'echo ("Mysqli connection error: " . $mysqli->connect_error);' => 1,
				'echo ("Mysqli error: " . $mysqli->error . "\\n");' => 1,
				'$result_set["return"]["message"] = $e->getMessage();' => 1,
				// the two forms the tree uses instead
				'bbs_cli_db_error("Query section error: ", $db_conn);' => 0,
				'$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn), $sql);' => 0,
				'error_log("bbs: Set session time zone error: " . $e->getMessage());' => 0,
				'$e = new BbsDbError($stmt->error);' => 0,
				// a failure the script branches on rather than reporting
				'if ($rs == false && mysqli_error($db_conn) != "")' => 0,
				// the comment cases, which is what the stripping step is for: a note that
				// spells out a logging call must not speak for the statement under it
				'// the intended path is bbs_db_error_logged("Mysqli error: ", $e, $sql)' . "\n\t\t\techo mysqli_error(\$db_conn);" => 1,
				'/* the caller keeps it in error_log($text) */' . "\n\t\t\tprint mysqli_error(\$db_conn);" => 1,
				"// the helper keeps the driver text out of the response\n\t\t\tbbs_cli_db_error(\"Query section error: \", \$db_conn);" => 0,
			);

			foreach ($shapes as $source => $expected)
			{
				assert_same($expected, count(dt_emitters($source)), "scanner shape: " . substr($source, 0, 46));
			}
		},
		"no shipped script sends driver text to its output" => function () {
			$hits = array();
			$statements = 0;
			$properties = 0;

			foreach (dt_files() as $file)
			{
				$text = (string) file_get_contents($file);
				$statements += count(dt_reads($text, DT_FUNCTION));
				$properties += count(dt_reads($text, DT_PROPERTY));

				foreach (dt_emitters($text) as $statement)
				{
					$hits[] = substr($file, strlen(BBS_ROOT) + 1) . ": " . substr($statement, 0, 90);
				}
			}

			// Guards the scan against its own scope: the tree still asks the driver for
			// an error string hundreds of times, all of them inside a logging helper, and
			// the property form carries its own population that a function-only pattern
			// would report as covered while never reading it
			assert_true($statements > 250, "the scan covers the calls that read the driver: " . $statements);
			assert_true($properties > 50, "the scan covers the object and exception forms: " . $properties);
			assert_same(array(), $hits, implode(" | ", $hits));
		},
		// A batch file that calls the helper without the module reaches a fatal on the
		// failure path, which is the one path this change is about
		"every batch file that reports a database failure loads the query layer first" => function () {
			$checked = 0;

			foreach (dt_files() as $file)
			{
				$lines = file($file);
				$require = $call = 0;

				foreach ($lines as $no => $line)
				{
					if ($require == 0 && preg_match('#require_once __DIR__ \. "/(\.\./)?lib/db_query\.inc\.php"#', $line))
					{
						$require = $no + 1;
					}
					if ($call == 0 && preg_match('/\bbbs_cli_db_error\s*\(/', $line) &&
						!preg_match('/\bfunction\s+bbs_cli_db_error\b/', $line))
					{
						$call = $no + 1;
					}
				}

				if ($call == 0)
				{
					continue;
				}

				$checked++;
				assert_true($require > 0 && $require < $call,
					substr($file, strlen(BBS_ROOT) + 1) . " calls the helper at line $call" .
					($require == 0 ? " without requiring the query layer" : " after requiring it at line $require"));
			}

			assert_true($checked >= 6, "the batch files are covered: " . $checked);
		},
	);
