<?php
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
	);
