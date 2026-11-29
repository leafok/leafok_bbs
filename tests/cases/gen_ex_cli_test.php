<?php
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// Runs a php invocation in a fixed working directory and captures the
	// streams separately; the scripts chdir() themselves after their guards.
	function genex_php(array $args, string $cwd) : array
	{
		$out_file = tempnam(sys_get_temp_dir(), "genex_out_");
		$err_file = tempnam(sys_get_temp_dir(), "genex_err_");

		$cmd = escapeshellarg(PHP_BINARY);
		foreach ($args as $arg)
		{
			$cmd .= " " . escapeshellarg($arg);
		}
		$cmd = "cd " . escapeshellarg($cwd) . " && " . $cmd .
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

	return array(
		"batch scripts reject invalid argument counts" => function () {
			$cases = array(
				array("gen_ex_list.php"),
				array("gen_ex_list.php", "a", "b", "c"),
				array("gen_ex_section.php"),
				array("gen_ex_section_index.php"),
				array("gen_ex_section_index.php", "x", "y"),
			);

			foreach ($cases as $args)
			{
				$cmd = array_merge(array(BBS_ROOT . "/manage/" . $args[0]), array_slice($args, 1));
				$res = genex_php($cmd, BBS_ROOT . "/manage");
				$label = implode(" ", $args);

				assert_same(0, $res["status"], "$label must exit cleanly");
				assert_same("Invalid usage", trim($res["stdout"]), "$label must print the usage error");
				assert_not_contains("Fatal error", $res["stderr"], "$label must not fail on stderr");
			}
		},
		"gen_ex render mode emits the static article page" => function () {
			$aid = getenv("BBS_TEST_GENEX_AID");
			if ($aid === false || $aid === "")
			{
				// Read-only lookup of a candidate article; anything unexpected
				// (database down, no excerpt yet) turns into a skip so the suite
				// stays usable offline.
				$code = 'chdir(' . var_export(BBS_DIR, true) . '); ' .
					'require ' . var_export(BBS_ROOT . "/lib/db_open.inc.php", true) . '; ' .
					'$rs = mysqli_query($db_conn, "SELECT AID FROM bbs WHERE excerption = 1 AND visible = 1 ORDER BY AID DESC LIMIT 1"); ' .
					'$row = $rs ? mysqli_fetch_row($rs) : null; ' .
					'echo $row ? intval($row[0]) : "NONE";';

				$res = genex_php(array("-r", $code), BBS_DIR);
				$aid = trim($res["stdout"]);
				if ($res["status"] !== 0 || preg_match('/^\d+$/', $aid) !== 1)
				{
					skip_test("no excerpt article available (set BBS_TEST_GENEX_AID to pin one)");
				}
			}
			else
			{
				assert_true(ctype_digit($aid), "BBS_TEST_GENEX_AID must be numeric");
			}

			$res = genex_php(array(BBS_ROOT . "/bbs/view_article.php", "gen_ex", $aid), BBS_DIR);

			assert_same(0, $res["status"], "gen_ex renderer must exit cleanly");
			assert_contains("<html>", $res["stdout"], "rendered page must be complete HTML");
			assert_contains("<title>", $res["stdout"], "rendered page must carry a title");
			assert_contains("<base href=\"/gen_ex/", $res["stdout"], "gen_ex theme must set the static base href");
			assert_contains("article.css", $res["stdout"], "gen_ex theme must link its stylesheet");
			assert_contains("精华区", $res["stdout"], "rendered page must carry the excerpt navigation");

			foreach (array("Warning:", "Deprecated:", "Fatal error", "mysqli") as $marker)
			{
				assert_not_contains($marker, $res["stdout"], "rendered page must not contain $marker");
				assert_not_contains($marker, $res["stderr"], "stderr must not contain $marker");
			}
		},
	);
