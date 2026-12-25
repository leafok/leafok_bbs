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
			$atta = "";

			if ($aid === false || $aid === "")
			{
				// Read-only lookup of a candidate article; anything unexpected
				// (database down, no excerpt yet) turns into a skip so the suite
				// stays usable offline.
				//
				// The candidate is picked by property rather than by recency: an excerpt that
				// still has a live attachment is the only kind that walks the copy path below,
				// and "newest" would let an unrelated post silently change what this case
				// measures from one day to the next.
				$code = 'chdir(' . var_export(BBS_DIR, true) . '); ' .
					'require ' . var_export(BBS_ROOT . "/lib/db_open.inc.php", true) . '; ' .
					'$rs = mysqli_query($db_conn, "SELECT bbs.AID, MIN(u.AID) FROM bbs ' .
					'INNER JOIN upload_file u ON u.ref_AID = bbs.AID AND u.deleted = 0 AND u.check ' .
					'WHERE bbs.excerption = 1 AND bbs.visible = 1 GROUP BY bbs.AID ' .
					'ORDER BY bbs.AID DESC LIMIT 1"); ' .
					'$row = $rs ? mysqli_fetch_row($rs) : null; ' .
					'echo $row ? intval($row[0]) . ":" . intval($row[1]) : "NONE";';

				$res = genex_php(array("-r", $code), BBS_DIR);
				$found = trim($res["stdout"]);
				if ($res["status"] !== 0 || preg_match('/^\d+:\d+$/', $found) !== 1)
				{
					skip_test("no excerpt article with a live attachment (set BBS_TEST_GENEX_AID to pin one)");
				}

				list($aid, $atta) = explode(":", $found);
			}
			else
			{
				assert_true(ctype_digit($aid), "BBS_TEST_GENEX_AID must be numeric");
			}

			$res = genex_php(array(BBS_ROOT . "/bbs/view_article.php", "gen_ex", $aid), BBS_DIR);

			assert_same(0, $res["status"], "gen_ex renderer must exit cleanly for article $aid");
			assert_contains("<html>", $res["stdout"], "rendered page must be complete HTML ($aid)");
			assert_contains("<title>", $res["stdout"], "rendered page must carry a title ($aid)");
			assert_contains("<base href=\"/gen_ex/", $res["stdout"], "gen_ex theme must set the static base href ($aid)");
			assert_contains("article.css", $res["stdout"], "gen_ex theme must link its stylesheet ($aid)");
			assert_contains("精华区", $res["stdout"], "rendered page must carry the excerpt navigation ($aid)");

			foreach (array("Warning:", "Deprecated:", "Fatal error", "mysqli") as $marker)
			{
				assert_not_contains($marker, $res["stdout"], "rendered page must not contain $marker ($aid)");
				assert_not_contains($marker, $res["stderr"], "stderr must not contain $marker ($aid)");
			}

			// the generated page is a file that stays on the site until the next rebuild, so an
			// unavailable attachment has to be reported to the batch log instead of printed into
			// it; this holds whenever the copy cannot happen for the account running the tests
			if ($atta !== "" && !is_writable(BBS_ROOT . "/gen_ex/attachment"))
			{
				assert_contains("gen_ex: attachment $atta of article $aid", $res["stderr"],
					"an attachment that cannot be carried is logged, not printed");
			}
		},
	);
