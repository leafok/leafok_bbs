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

	// A password reset mails a secret, so repeating it has to cost something. The page
	// counts rows in send_pass_log, which every reset already writes. These cases take the
	// counting statements out of the shipped page and run them on the lbbs copy of that
	// table inside one rolled back transaction, so what is proven is the statement the page
	// executes rather than a paraphrase of it.

	chdir(BBS_DIR);

	require_once BBS_ROOT . "/lib/db_query.inc.php";
	require_once BBS_ROOT . "/lib/client_addr.inc.php";
	require_once BBS_ROOT . "/conf/db_conn.conf.php";

	const RT_DB = "lbbs";
	const RT_PAGE = "bbs/user_service_reset_pass.php";

	const RT_NEAR = "203.0.113.";	// TEST-NET-3, so a seeded address cannot belong to a real visitor
	const RT_FAR = "198.51.100.";	// TEST-NET-2, the /24 a counter has to ignore

	// The page turns a failed prepare into BbsDbError through bbs_stmt, which is what the
	// application's own connection setup arranges for
	mysqli_report(MYSQLI_REPORT_OFF);

	function rt_norm(string $text) : string
	{
		return preg_replace('/\s+/', " ", $text);
	}

	function rt_source() : string
	{
		static $text = null;

		if ($text == null)
		{
			$body = file_get_contents(BBS_ROOT . "/" . RT_PAGE);
			if ($body === false)
			{
				fail_test("cannot read " . RT_PAGE);
			}

			$text = rt_norm($body);
		}

		return $text;
	}

	// One counter statement, found by the tail that tells the two apart. The statement ends
	// where its string literal does, which is why the scan cannot cross a quote.
	function rt_gate_sql(string $tail) : string
	{
		$found = preg_match_all('/SELECT COUNT\(\*\) AS sent_count FROM send_pass_log[^"]*' .
			preg_quote($tail, "/") . '[^"]*/', rt_source(), $matches);

		assert_same(1, $found, "the page carries exactly one counter ending in: " . $tail);

		return $matches[0][0];
	}

	function rt_write_sql() : string
	{
		$found = preg_match_all('/INSERT INTO send_pass_log[^"]*/', rt_source(), $matches);
		assert_same(1, $found, "the page still writes the reset log once");

		return $matches[0][0];
	}

	// The limits come from the page, so a change there is a change these cases notice
	// rather than a number the test quietly keeps asserting about a gate that moved
	function rt_limits() : array
	{
		preg_match_all('/\$sent_count >= (\d+)/', rt_source(), $found);

		assert_same(2, count($found[1]), "one limit per counter: " . implode(", ", $found[1]));

		return array((int) $found[1][0], (int) $found[1][1]);
	}

	function rt_db() : mysqli
	{
		static $db = null;

		if ($db == null)
		{
			global $DB_hostname, $DB_username, $DB_password;

			$conn = @new mysqli($DB_hostname, $DB_username, $DB_password, RT_DB);
			if ($conn->connect_errno)
			{
				skip_test("no " . RT_DB . " test schema");
			}
			if (RT_DB != $conn->query("SELECT DATABASE()")->fetch_row()[0])
			{
				fail_test("the case connection is not on " . RT_DB);
			}

			$conn->set_charset("utf8");

			$GLOBALS["rt_baseline"] = (int) $conn->query("SELECT COUNT(*) c FROM send_pass_log")->fetch_assoc()["c"];

			$conn->query("SET autocommit=0");
			$conn->query("BEGIN");

			$db = $conn;
		}

		return $db;
	}

	// The seeds are part of the case, so they go back with it
	function rt_case(callable $fn) : void
	{
		$db = rt_db();

		$db->query("SAVEPOINT case_start");
		try
		{
			$fn($db);
		}
		finally
		{
			$db->query("ROLLBACK TO SAVEPOINT case_start");
		}
	}

	return array(
		// Without this case an extraction that matched nothing would leave every count
		// below asserting about an empty string, which is a green suite for the wrong reason
		"the counter extraction reads the shape it claims to read" => function () {
			$source = 'SELECT COUNT(*) AS sent_count FROM send_pass_log' .
				' WHERE dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE) AND ip LIKE ?';
			$account = 'SELECT COUNT(*) AS sent_count FROM send_pass_log' .
				' WHERE UID = ? AND dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE)';

			assert_same($source, rt_gate_sql("AND ip LIKE ?"), "the source counter is found whole");
			assert_same($account, rt_gate_sql("AND dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE)"), "and so is the account counter");
			assert_same("INSERT INTO send_pass_log(UID, dt, ip) VALUES(?, NOW(), ?)", rt_write_sql(),
				"and so is the write both counters read back");

			// The shape a gate would have if a value moved back into the text, so the
			// placeholder test below is known to be able to fail
			$built = 'SELECT COUNT(*) AS sent_count FROM send_pass_log WHERE ip LIKE \'$subnet\'';

			assert_same(0, substr_count($built, "?"), "a built pattern carries no placeholder");
			assert_same(1, substr_count($source, "?"), "the shipped one carries exactly one");
		},
		// The reset stores client_addr() and the gate matches client_addr(1). Those agree
		// only because the mask character passed in is the LIKE wildcard, which is not
		// ip_mask()'s own default, so the pairing is pinned instead of assumed
		"the address a reset stores is the address the counter matches" => function () {
			$_SERVER["REMOTE_ADDR"] = RT_NEAR . "7";

			$stored = client_addr();
			$pattern = client_addr(1);

			assert_same(RT_NEAR . "7", $stored, "a level zero address is stored whole");
			assert_same(RT_NEAR . "%", $pattern, "the /24 counter ends in the wildcard LIKE understands");
			assert_same(1, (int) preg_match('/^' . preg_quote(rtrim($pattern, "%"), "/") . '/', $stored),
				"so the pattern matches the address the same request stored");

			// The two ends of that pairing live in the page, so the page is what has to
			// keep agreeing: the write takes the whole address, the counter asks for a /24
			assert_contains('VALUES(?, NOW(), ?)", array($uid, client_addr())', rt_source(),
				"the reset stores the whole address");
			assert_contains('array(client_addr(1))', rt_source(),
				"and the source counter asks with the masked form");
		},
		"the source counter counts the window and the prefix it should" => function () {
			$limits = rt_limits();
			$uid = 424242;

			rt_case(function (mysqli $db) use ($uid, $limits) {
				$insert = rt_write_sql();
				$gate = rt_gate_sql("AND ip LIKE ?");

				// three recent in this /24, one recent elsewhere, one past the window
				bbs_q_exec($db, $insert, array($uid, RT_NEAR . "7"));
				bbs_q_exec($db, $insert, array($uid, RT_NEAR . "8"));
				bbs_q_exec($db, $insert, array($uid + 1, RT_NEAR . "9"));
				bbs_q_exec($db, $insert, array($uid, RT_FAR . "5"));
				bbs_q_exec($db, "INSERT INTO send_pass_log(UID, dt, ip) VALUES(?, SUBDATE(NOW(), INTERVAL 30 MINUTE), ?)",
					array($uid, RT_NEAR . "6"));

				assert_same($limits[0] - 2, (int) bbs_q_value($db, $gate, array(RT_NEAR . "%")),
					"the window and the /24 each take something off the count");
				assert_same(1, (int) bbs_q_value($db, $gate, array(RT_FAR . "%")),
					"a different source sees only its own row");

				bbs_q_exec($db, $insert, array($uid, RT_NEAR . "10"));
				bbs_q_exec($db, $insert, array($uid + 1, RT_NEAR . "11"));
				assert_same($limits[0], (int) bbs_q_value($db, $gate, array(RT_NEAR . "%")),
					"and a burst of real resets reaches the limit");
			});
		},
		"the account counter ignores other accounts and the old rows" => function () {
			$limits = rt_limits();
			$uid = 424242;

			rt_case(function (mysqli $db) use ($uid, $limits) {
				$insert = rt_write_sql();
				$gate = rt_gate_sql("AND dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE)");

				bbs_q_exec($db, $insert, array($uid, RT_NEAR . "7"));
				bbs_q_exec($db, $insert, array($uid, RT_NEAR . "8"));
				bbs_q_exec($db, $insert, array($uid, RT_NEAR . "12"));
				bbs_q_exec($db, $insert, array($uid + 1, RT_NEAR . "9"));
				bbs_q_exec($db, "INSERT INTO send_pass_log(UID, dt, ip) VALUES(?, SUBDATE(NOW(), INTERVAL 30 MINUTE), ?)",
					array($uid, RT_NEAR . "6"));

				assert_same($limits[1] + 1, (int) bbs_q_value($db, $gate, array($uid)),
					"this account is past its own limit, with another account and an old row excluded");
				assert_same(1, (int) bbs_q_value($db, $gate, array($uid + 1)), "the other account is under it");
			});
		},
		// A gate that runs after the password has been replaced has nothing left to prevent.
		// The gates are found by the line that opens them, because the predicate that tells
		// the two counters apart is carried on the following line.
		"the counters are consulted before the account is touched" => function () {
			$lines = file(BBS_ROOT . "/" . RT_PAGE);

			$gates = array();
			$write = $mail = 0;

			foreach ($lines as $no => $line)
			{
				if (str_contains($line, "AS sent_count FROM send_pass_log"))
				{
					array_push($gates, $no + 1);
				}
				if ($write == 0 && str_contains($line, "UPDATE user_list SET temp_password"))
				{
					$write = $no + 1;
				}
				if ($mail == 0 && str_contains($line, "send_mail_do("))
				{
					$mail = $no + 1;
				}
			}

			assert_same(2, count($gates), "both counters were located: " . implode(", ", $gates));
			assert_true($write > 0 && $mail > 0, "the write and the mail were located: $write, $mail");

			$first = rt_norm(implode(" ", array_slice($lines, $gates[0] - 1, 3)));
			$second = rt_norm(implode(" ", array_slice($lines, $gates[1] - 1, 3)));

			assert_contains("ip LIKE ?", $first, "the first gate is the one that reads the source");
			assert_contains("UID = ?", $second, "the second is the one that reads the account");

			assert_true($gates[0] < $gates[1],
				"the source is checked first (line {$gates[0]} before {$gates[1]})");
			assert_true($gates[1] < $write,
				"the account before the password is replaced (line {$gates[1]} before $write)");
			assert_true($write < $mail,
				"and the mail goes out after the write (line $write before $mail)");
		},
		// The refusal has to be visible without touching the form, which renders the two
		// fields it has always rendered
		"a refusal answers in a field the reset form already shows" => function () {
			preg_match_all('/"id" => "(\w+)"/', rt_source(), $found);

			$ids = array_values(array_unique($found[1]));
			sort($ids);

			assert_same(array("email", "username"), $ids,
				"no new field is reported to the client: " . implode(", ", $ids));

			$limits = rt_limits();

			assert_same(2, substr_count(rt_source(), '"errMsg" => "操作过于频繁，请稍后再试"'),
				"both counters answer with the same wording");
			assert_same(1, substr_count(rt_source(), 'if ($sent_count >= ' . $limits[0] . ')'),
				"the source limit is the one the first gate applies");
			assert_same(1, substr_count(rt_source(), 'if ($sent_count >= ' . $limits[1] . ')'),
				"and the account limit is tighter");
		},
		// Over http both statements run on the real path. A wrong column or a mismatched
		// parameter count answers as the internal error rather than the validation one, and
		// nothing is written because the account lookup fails before the update
		"the live endpoint still answers validation after the counters run" => function () {
			$origin = parse_url(BBS_TEST_BASE, PHP_URL_SCHEME) . "://" . parse_url(BBS_TEST_BASE, PHP_URL_HOST);

			$res = bbs_post("user_service_reset_pass.php",
				json_encode(array("username" => "zznorowsuser", "email" => "nobody@example.invalid")),
				array("Content-Type: application/json", "Origin: " . $origin));

			$body = json_encode(json_decode($res["body"], true), JSON_UNESCAPED_UNICODE);

			assert_contains("用户名和邮件地址不匹配", $body,
				"the counters ran and the lookup still answers: " . substr($body, 0, 120));
			assert_not_contains("send_pass_log", $res["body"], "and the table behind them stays out of the answer");
			assert_not_contains("Mysqli", $res["body"], "with no driver wording either");
		},
		// The open transaction is the only reason the writes above were allowed
		"nothing is left behind in the test schema" => function () {
			$db = rt_db();

			$db->query("ROLLBACK");

			$after = (int) $db->query("SELECT COUNT(*) c FROM send_pass_log")->fetch_assoc()["c"];
			assert_same($GLOBALS["rt_baseline"], $after, "send_pass_log holds what it held before the cases ran");
		},
	);
