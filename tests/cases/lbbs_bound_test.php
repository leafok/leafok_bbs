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

	// The statements the auth and write paths use, executed on the lbbs schema, which
	// is the one database a case may write to. Nothing is committed: the connection
	// opens a single transaction that the last case rolls back, and each case also
	// rolls back to its own savepoint, so a case can seed what it needs without
	// depending on the order the cases run in.
	//
	// The board database is never opened here. lib/db_open.inc.php connects to it as
	// soon as it is included, so the credentials are read from conf and the schema
	// name is the constant below.

	chdir(BBS_DIR);

	require_once BBS_ROOT . "/lib/db_query.inc.php";
	require_once BBS_ROOT . "/bbs/article_op.inc.php";
	require_once BBS_ROOT . "/conf/db_conn.conf.php";

	const BOUND_DB = "lbbs";
	const BOUND_MARK = "zzbind";
	const BOUND_SID = "zzbindsid";
	const BOUND_TABLES = array("user_list", "user_pubinfo", "user_err_login_log", "bbs_msg",
		"user_modify_email_verify", "ex_dir", "user_online", "bbs_article_op");

	// The driver must stay quiet on failure: bbs_stmt turns a failed prepare or
	// execute into BbsDbError, which is what lib/db_open.inc.php sets this up for
	mysqli_report(MYSQLI_REPORT_OFF);

	function bound_norm(string $text) : string
	{
		return trim(preg_replace("/\s+/", " ", $text));
	}

	function bound_source(string $rel) : string
	{
		static $sources = array();

		if (!isset($sources[$rel]))
		{
			$text = file_get_contents(BBS_ROOT . "/" . $rel);
			if ($text === false)
			{
				fail_test("cannot read $rel");
			}
			$sources[$rel] = bound_norm($text);
		}

		return $sources[$rel];
	}

	// Returns the statement to execute and first proves that the page still carries
	// it, plus the parameter expression, in the shape the case reproduces. Without
	// that check a conversion that reordered placeholders, or moved a value back into
	// the literal, would leave the case passing on its own private copy of the SQL.
	function bound_shipped(string $rel, string $params, array $pieces) : string
	{
		foreach (array_merge($pieces, array($params)) as $needle)
		{
			$needle = bound_norm($needle);
			assert_true(str_contains(bound_source($rel), $needle),
				$rel . " no longer carries: " . $needle);
		}

		return implode(" ", $pieces);
	}

	function bound_run(mysqli $db, string $sql) : array
	{
		$rs = $db->query($sql);
		if ($rs === false)
		{
			fail_test("statement failed: " . $db->error . " | " . bound_norm($sql));
		}

		return is_bool($rs) ? array() : $rs->fetch_all(MYSQLI_ASSOC);
	}

	function bound_db() : mysqli
	{
		static $db = null;

		if ($db == null)
		{
			global $DB_hostname, $DB_username, $DB_password;

			$conn = @new mysqli($DB_hostname, $DB_username, $DB_password, BOUND_DB);
			if ($conn->connect_errno)
			{
				skip_test("no " . BOUND_DB . " test schema: " . $conn->connect_error);
			}
			if (BOUND_DB != $conn->query("SELECT DATABASE()")->fetch_row()[0])
			{
				fail_test("the case connection is not on " . BOUND_DB);
			}

			// The board pages set this charset too, so the byte-exactness asserted
			// below is the byte-exactness of a real request
			$conn->set_charset("utf8");

			$GLOBALS["bound_baseline"] = array();
			foreach (BOUND_TABLES as $table)
			{
				$GLOBALS["bound_baseline"][$table] =
					(int) $conn->query("SELECT COUNT(*) c FROM `$table`")->fetch_assoc()["c"];
			}

			$conn->query("SET autocommit=0");
			$conn->query("BEGIN");

			$db = $conn;
		}

		return $db;
	}

	function bound_seed(mysqli $db) : array
	{
		bound_run($db, "INSERT INTO user_list(username, password, temp_password, enable, verified, p_login) VALUES
				('" . BOUND_MARK . "', MD5('pw123456'), SHA2('tmp654321', 256), 1, 0, 1)");
		$uid = (int) $db->insert_id;

		bound_run($db, "INSERT INTO user_pubinfo(UID, email, life, exp) VALUES
				($uid, '" . BOUND_MARK . "@example.invalid', 100, 5)");

		// two recent failures from one /24 and an older one from elsewhere, so both
		// err_count statements have something to count and something to exclude
		bound_run($db, "INSERT INTO user_err_login_log(username, password, login_dt, login_ip) VALUES
				('" . BOUND_MARK . "', 'nope', NOW(), '10.20.30.44'),
				('" . BOUND_MARK . "', 'nope', NOW(), '10.20.30.44'),
				('" . BOUND_MARK . "', 'nope', SUBDATE(NOW(), INTERVAL 2 HOUR), '10.99.99.99')");

		bound_run($db, "INSERT INTO user_modify_email_verify(UID, email, verify_code, complete, dt, ip) VALUES
				($uid, '" . BOUND_MARK . "@example.invalid', 'Zz9Code007', 0, NOW(), '10.20.30.44')");

		bound_run($db, "INSERT INTO ex_dir(SID, dir, name, enable, dt) VALUES
				(911, 'top/', 'Top', 1, NOW()),
				(911, 'top/sub/', 'Sub', 1, NOW()),
				(911, 'top/sub/deep/', 'Deep', 1, NOW())");
		$fid_deep = (int) bound_run($db, "SELECT FID FROM ex_dir WHERE dir = 'top/sub/deep/'")[0]["FID"];

		bound_run($db, "INSERT INTO user_online(SID, UID, ip, current_action, login_tm, last_tm) VALUES
				('" . BOUND_SID . "', $uid, '10.20.30.44', 'exit', NOW(), NOW())");

		return array("uid" => $uid, "fid_deep" => $fid_deep);
	}

	// The seeds are part of the case, so they go back with it
	function bound_case(callable $fn) : void
	{
		$db = bound_db();

		bound_run($db, "SAVEPOINT case_start");
		try
		{
			$fn($db, bound_seed($db));
		}
		finally
		{
			bound_run($db, "ROLLBACK TO SAVEPOINT case_start");
		}
	}

	return array(
		"the login SELECT keeps the credential and the name in their bound positions" => function () {
			$sql = bound_shipped("bbs/user_service_login.php",
				'array($password, $password, $username,
					$password, $password, $password)',
				array(
					"SELECT UID, username, p_login, verified, temp_password,",
					"password = MD5(?) AS old_pass,",
					"temp_password = SHA2(?, 256) AS temp_pass",
					"FROM user_list WHERE username = ? AND",
					"(password = MD5(?) OR password = SHA2(?, 256) OR temp_password = SHA2(?, 256))",
					"AND enable FOR UPDATE",
				));

			bound_case(function (mysqli $db, array $seed) use ($sql) {
				$hit = function (string $name, string $password) use ($db, $sql) : array
				{
					$rows = bbs_q($db, $sql, array($password, $password, $name,
						$password, $password, $password));

					return (count($rows) == 0 ? array("none") : array(
						"uid" => $rows[0]["UID"],
						"old_pass" => $rows[0]["old_pass"],
						"temp_pass" => $rows[0]["temp_pass"],
					));
				};

				$found = array("uid" => (string) $seed["uid"]);

				assert_same($found + array("old_pass" => "1", "temp_pass" => "0"),
					$hit(BOUND_MARK, "pw123456"), "the stored password selects the account");
				assert_same($found + array("old_pass" => "0", "temp_pass" => "1"),
					$hit(BOUND_MARK, "tmp654321"), "the temp password selects the account");
				assert_same(array("none"), $hit(BOUND_MARK, "nope12345"), "a wrong credential selects nobody");

				// Nothing stores a temp password in the clear: user_service_reset_pass.php:165 and
				// user_service_reg.php:230 hash it, login clears it back to '', and LBBS never reads
				// the column at all. A row that somehow holds the submitted text has to be refused -
				// the statement before this change signed that account straight in.
				assert_same(1, bbs_q_exec($db, "UPDATE user_list SET temp_password = ? WHERE UID = ?",
					array("tmp654321", $seed["uid"])), "the column set to a value no writer produces");
				assert_same(array("none"), $hit(BOUND_MARK, "tmp654321"),
					"clear text in temp_password matches nobody");
				assert_same(1, bbs_q_exec($db, "UPDATE user_list SET temp_password = SHA2(?, 256) WHERE UID = ?",
					array("tmp654321", $seed["uid"])), "stored the way the pages store it");
				assert_same($found + array("old_pass" => "0", "temp_pass" => "1"),
					$hit(BOUND_MARK, "tmp654321"), "the hashed temp credential selects the account again");

				// Interpolated into the literal, both of these closed the quote and
				// matched every row of user_list; the whitelist is what stops them
				// arriving, and the placeholders are what stops them mattering
				assert_same(array("none"), $hit(BOUND_MARK, "' OR 1=1 --"), "a quote in the password is data");
				assert_same(array("none"), $hit("' OR 1=1 --", "pw123456"), "a quote in the name is data");
				assert_same(array("none"), $hit("pw123456", BOUND_MARK), "the name never sits in a credential slot");
			});
		},
		"the source err_count binds the masked address as a pattern" => function () {
			$sql = bound_shipped("bbs/user_service_login.php", "array(client_addr(1))",
				array(
					"SELECT COUNT(*) AS err_count FROM user_err_login_log",
					"WHERE login_dt >= SUBDATE(NOW(), INTERVAL 10 MINUTE)",
					"AND login_ip LIKE ?",
				));

			bound_case(function (mysqli $db) use ($sql) {
				assert_same("2", bbs_q_value($db, $sql, array("10.20.30.%")),
					"the recent failures from that subnet are counted");
				assert_same("0", bbs_q_value($db, $sql, array("10.99.99.99")),
					"the ten minute window comes from the statement, not from the value");
				assert_same("0", bbs_q_value($db, $sql, array("10.20.30.%' OR 1=1 --")),
					"a quote in the pattern counts nothing");
			});
		},
		"the account err_count binds the submitted name" => function () {
			$sql = bound_shipped("bbs/user_service_login.php", 'array($username)',
				array(
					"SELECT COUNT(*) AS err_count FROM user_err_login_log",
					"LEFT JOIN user_list ON user_err_login_log.username = user_list.username",
					"LEFT JOIN user_pubinfo ON user_list.UID = user_pubinfo.UID",
					"WHERE user_err_login_log.username = ?",
					"AND (user_err_login_log.login_dt >= user_pubinfo.last_login_dt",
					"OR user_pubinfo.last_login_dt IS NULL)",
				));

			bound_case(function (mysqli $db) use ($sql) {
				assert_same("3", bbs_q_value($db, $sql, array(BOUND_MARK)),
					"every failure since the last login is counted");
				assert_same("0", bbs_q_value($db, $sql, array(BOUND_MARK . "' OR 1=1 --")),
					"a quote in the name counts nothing");
			});
		},
		"the failed login log keeps the attempted credential byte for byte" => function () {
			$sql = bound_shipped("bbs/user_service_login.php", 'array($username, $password, client_addr())',
				array(
					"INSERT INTO user_err_login_log(username, password, login_dt, login_ip)",
					"VALUES(?, ?, NOW(), ?)",
				));

			bound_case(function (mysqli $db) use ($sql) {
				assert_same(1, bbs_q_exec($db, $sql, array("zz'bind", "a' OR 1=1 --", "10.20.30.99")),
					"one row is added whatever the value looks like");

				// The clear text is deliberate: the log is what shows a password being
				// tried against other accounts. A cleanup must not hash it away.
				assert_same(array("username" => "zz'bind", "password" => "a' OR 1=1 --", "login_ip" => "10.20.30.99"),
					bbs_q_one($db, "SELECT username, password, login_ip FROM user_err_login_log WHERE login_ip = ?",
						array("10.20.30.99")),
					"and each column holds what it was given");
			});
		},
		"article_op_log writes the operation and keeps the bool contract callers test" => function () {
			bound_shipped("bbs/article_op.inc.php", 'array($aid, $uid, $op_type, $ip_addr)',
				array(
					"INSERT INTO bbs_article_op(AID, UID, type, op_dt, op_ip)",
					"VALUES(?, ?, ?, NOW(), ?)",
				));

			bound_case(function (mysqli $db) {
				assert_true(article_op_log(777901, 777902, "A", "zz'bind ip", $db),
					"a write through the page helper reports true");
				assert_same(array("AID" => "777901", "UID" => "777902", "type" => "A", "op_ip" => "zz'bind ip"),
					bbs_q_one($db, "SELECT AID, UID, type, op_ip FROM bbs_article_op WHERE AID = ?", array(777901)),
					"the columns are the arguments, in order");

				// type is char(1): the callers report false and their own message, so a
				// driver failure must not escape the helper as an exception
				assert_same(false, article_op_log(777903, 777902, "AB", "10.20.30.1", $db),
					"a value the column cannot hold reports false");
				assert_same(null, bbs_q_one($db, "SELECT MID FROM bbs_article_op WHERE AID = ?", array(777903)),
					"and nothing is written");
			});
		},
		"ex_dir lookup, cascade and rename treat the directory as a value" => function () {
			$share = bound_shipped("bbs/section_service_dir.php", 'array($current_dir)',
				array("SELECT FID, name FROM ex_dir WHERE dir = ? AND enable FOR SHARE"));
			$list = bound_shipped("bbs/section_service_dir.php", 'array($sid, $current_dir . "%")',
				array("SELECT FID, dir FROM ex_dir WHERE SID = ? AND dir LIKE ? FOR UPDATE"));
			$rename = bound_shipped("bbs/section_service_dir.php",
				'array($parent_dir . $dir . "/" . $child_dir, $row["FID"])',
				array("UPDATE ex_dir SET dir = ? WHERE FID = ?"));

			bound_case(function (mysqli $db, array $seed) use ($share, $list, $rename) {
				$row = bbs_q_one($db, $share, array("top/sub/"));
				assert_true(is_array($row) && $row["name"] == "Sub", "the seeded directory is found by its path");
				assert_same(null, bbs_q_one($db, $share, array("top/' OR 1=1 --")),
					"a quote in the path finds nothing");

				assert_same(2, count(bbs_q($db, $list, array(911, "top/sub/%"))),
					"the rename cascade matches the two children");
				assert_same(0, count(bbs_q($db, $list, array(911, "top/sub/%' OR 1=1 --"))),
					"a quote in the pattern matches nothing");
				assert_same(0, count(bbs_q($db, $list, array(912, "top/%"))),
					"the section is part of the match, not only the path");

				assert_same(1, bbs_q_exec($db, $rename, array("renamed/x/deep/", $seed["fid_deep"])),
					"the rename rewrites the one child row");
				assert_same("renamed/x/deep/",
					bbs_q_value($db, "SELECT dir FROM ex_dir WHERE FID = ?", array($seed["fid_deep"])),
					"parent, new name and remaining path compose into the stored path");
			});
		},
		"the email verify SELECT keys on the account then the code" => function () {
			$select = bound_shipped("bbs/user_email_verify.php",
				'array(intval($_SESSION["BBS_uid"]), $verify_code)',
				array("SELECT email FROM user_modify_email_verify WHERE UID = ? AND complete = 0 AND verify_code = ?"));

			bound_case(function (mysqli $db, array $seed) use ($select) {
				assert_same(BOUND_MARK . "@example.invalid",
					bbs_q_value($db, $select, array($seed["uid"], "Zz9Code007")),
					"the code completes the pending change for that account");
				assert_same(null, bbs_q_value($db, $select, array($seed["uid"], "Zz9Code007' OR 1=1 --")),
					"a quote in the code matches nothing");
				assert_same(null, bbs_q_value($db, $select, array("Zz9Code007", $seed["uid"])),
					"the code never sits in the account slot");
			});
		},
		"the email verify UPDATE closes the row only for the matching code and account" => function () {
			$complete = bound_shipped("bbs/user_email_verify.php",
				'array($verify_code, intval($_SESSION["BBS_uid"]))',
				array("UPDATE user_modify_email_verify set complete = 1", "WHERE verify_code = ? AND UID = ?"));

			bound_case(function (mysqli $db, array $seed) use ($complete) {
				assert_same(1, bbs_q_exec($db, $complete, array("Zz9Code007", $seed["uid"])),
					"the shipped order closes the row");
				assert_same("1", bbs_q_value($db, "SELECT complete FROM user_modify_email_verify WHERE UID = ?",
					array($seed["uid"])), "and the flag reads back set");
			});

			bound_case(function (mysqli $db, array $seed) use ($complete) {
				// Swapped, the code reaches the integer UID column and the driver
				// refuses the comparison, so a future mix-up fails here instead of
				// quietly closing whichever row happens to match
				try
				{
					bbs_q_exec($db, $complete, array($seed["uid"], "Zz9Code007"));
					fail_test("the swapped order must not be accepted");
				}
				catch (BbsDbError $e)
				{
					assert_contains("Truncated", $e->getMessage(), "the swapped order is a driver failure");
					assert_same("0", bbs_q_value($db, "SELECT complete FROM user_modify_email_verify WHERE UID = ?",
						array($seed["uid"])), "and it leaves the flag alone");
				}
			});
		},
		"the keep-alive update writes the reported fields to the row keyed by the session" => function () {
			$sql = bound_shipped("bbs/session_init.inc.php",
				'array(intval($_SESSION["BBS_uid"]), client_addr(),
					date("Y-m-d H:i:s", $_SESSION["BBS_login_tm"]), session_sid())',
				array(
					"UPDATE user_online SET UID = ?, ip = ?, current_action = 'WWW', login_tm = ?,",
					"last_tm = NOW() WHERE SID = ?",
				));

			bound_case(function (mysqli $db, array $seed) use ($sql) {
				assert_same(1, bbs_q_exec($db, $sql, array($seed["uid"] + 7, "10.11.12.13", "2026-01-02 03:04:05", BOUND_SID)),
					"the seeded session is the row that moves");
				assert_same(array(
						"UID" => (string) ($seed["uid"] + 7),
						"ip" => "10.11.12.13",
						"current_action" => "WWW",
						"login_tm" => "2026-01-02 03:04:05",
					),
					bbs_q_one($db, "SELECT UID, ip, current_action, login_tm FROM user_online WHERE SID = ?",
						array(BOUND_SID)),
					"and every field lands on the column its placeholder names");

				assert_same(0, bbs_q_exec($db, $sql, array($seed["uid"], BOUND_SID, "2026-01-02 03:04:05", "10.11.12.13")),
					"an address in the session slot updates nothing");
			});
		},
		"a new session row is findable and removable by the id it was stored with" => function () {
			$insert = bound_shipped("bbs/session_init.inc.php",
				'array(session_sid(), intval($_SESSION["BBS_uid"]), client_addr())',
				array("INSERT INTO user_online(SID, UID, ip, login_tm, last_tm) VALUES(?, ?, ?, NOW(), NOW())"));
			$delete = bound_shipped("bbs/session_init.inc.php", "array(session_sid())",
				array("DELETE FROM user_online WHERE SID = ?"));

			bound_case(function (mysqli $db, array $seed) use ($insert, $delete) {
				$sid = "zz'bind-sid";

				assert_same(1, bbs_q_exec($db, $insert, array($sid, $seed["uid"], "10.11.12.13")),
					"the row is added");
				assert_same(1, count(bbs_q($db, "SELECT SID FROM user_online WHERE SID = ?", array($sid))),
					"an id carrying a quote round-trips through the bound statements");
				assert_same(1, bbs_q_exec($db, $delete, array($sid)),
					"and removes exactly that row");
			});
		},
		"the search lookup finds the name without regard to case and without syntax" => function () {
			$sql = bound_shipped("bbs/search_article.php", 'array($username)',
				array("SELECT UID FROM user_list WHERE LOWER(username) = LOWER(?)"));

			bound_case(function (mysqli $db, array $seed) use ($sql) {
				assert_same((string) $seed["uid"], bbs_q_value($db, $sql, array(strtoupper(BOUND_MARK))),
					"the name matches in another case");
				assert_same(null, bbs_q_value($db, $sql, array(BOUND_MARK . "' OR 1=1 --")),
					"a quote in the name matches nobody");
			});
		},
		// The id is replaced only after every step that makes the client submit again, and
		// the online row is moved rather than renamed. Both halves are what the first attempt
		// (added 149ff72, reverted cb13288 the next day) got wrong around the EULA and the
		// forced password change, so the order of these markers in the shipped file is the
		// thing under test, not a detail of it.
		"the session id is replaced only once the login has nothing left to ask for" => function () {
			$src = file_get_contents(BBS_ROOT . "/bbs/user_service_login.php");
			assert_true($src !== false, "cannot read bbs/user_service_login.php");

			assert_same(1, substr_count($src, "session_regenerate_id(true)"),
				"the id is replaced on exactly one path, the one that finishes the login");
			$rotate = strpos($src, "session_regenerate_id(true)");

			foreach (array(
				'使用临时密码登录需设置新密码' => "the temp password prompt",
				'密码已修改，请重新登陆' => "the new password round",
				'$result_set["return"]["code"] = 4;' => "the EULA step",
				'您已被封禁全站登陆权限！' => "the banned account reply",
				'用户名或密码不正确' => "the failed credential reply",
			) as $needle => $label)
			{
				$at = strpos($src, $needle);
				assert_true($at !== false, "the login still answers " . $label . " with its own message");
				assert_true($at < $rotate, $label . " leaves before the id is replaced");
			}

			$alive = strpos($src, "if (!keep_alive(\$db_conn))");
			assert_true($alive !== false, "and the page still ends through keep_alive");
			assert_true($rotate < $alive, "the id is replaced before keep_alive looks the session up");

			// Renaming the row in place collides on user_online's primary key, which is why
			// the reverted attempt had to delete the target id first
			assert_not_contains("UPDATE user_online SET SID", $src,
				"the row follows the id by delete and insert, not by an update of the key");
		},
		// keep_alive() ends any session whose online row is missing, so the move has to land
		// before it runs - and it has to survive a row already sitting on the new id.
		"the online row follows the new id, and keep_alive still finds a row to mark" => function () {
			$clear = bound_shipped("bbs/user_service_login.php", 'array($sid_last, session_sid())',
				array("DELETE FROM user_online WHERE SID IN (?, ?)"));
			$take = bound_shipped("bbs/user_service_login.php", 'array(session_sid(), $uid, client_addr())',
				array("INSERT INTO user_online(SID, UID, ip, login_tm, last_tm) VALUES(?, ?, ?, NOW(), NOW())"));
			$mark = bound_shipped("bbs/session_init.inc.php",
				'array(intval($_SESSION["BBS_uid"]), client_addr(),
					date("Y-m-d H:i:s", $_SESSION["BBS_login_tm"]), session_sid())',
				array(
					"UPDATE user_online SET UID = ?, ip = ?, current_action = 'WWW', login_tm = ?,",
					"last_tm = NOW() WHERE SID = ?",
				));

			bound_case(function (mysqli $db, array $seed) use ($clear, $take, $mark) {
				$sid_last = "zzbind-old";
				$sid_new = "zzbind-new";

				bound_run($db, "INSERT INTO user_online(SID, UID, ip, current_action, login_tm, last_tm) VALUES
						('$sid_last', " . $seed["uid"] . ", '10.20.30.44', 'WWW', NOW(), NOW()),
						('$sid_new', 424242, '10.99.99.99', 'exit', NOW(), NOW())");

				// the statement pair the login runs, in order, with the new id already taken
				assert_same(2, bbs_q_exec($db, $clear, array($sid_last, $sid_new)),
					"the clear takes both ids, which is what keeps the insert off the primary key");
				assert_same(1, bbs_q_exec($db, $take, array($sid_new, $seed["uid"], "10.20.30.60")),
					"and the row is created under the id the session now carries");

				assert_same(array("SID" => $sid_new, "UID" => (string) $seed["uid"], "ip" => "10.20.30.60"),
					bbs_q_one($db, "SELECT SID, UID, ip FROM user_online WHERE SID IN (?, ?) ORDER BY SID",
						array($sid_last, $sid_new)),
					"only the new id has a row, and it holds the signed-in account");

				// keep_alive() runs the update the page's own session row needs, and ends the
				// session when it finds nothing: this is the call the ordering exists for
				assert_same(1, bbs_q_exec($db, $mark, array($seed["uid"], "10.11.12.13", "2026-01-02 03:04:05", $sid_new)),
					"keep_alive's update finds the row under the new id");
				assert_same(array("current_action" => "WWW", "UID" => (string) $seed["uid"], "ip" => "10.11.12.13"),
					bbs_q_one($db, "SELECT current_action, UID, ip FROM user_online WHERE SID = ?", array($sid_new)),
					"and marks the signed-in session alive");

				assert_same(0, count(bbs_q($db, "SELECT SID FROM user_online WHERE SID = ?", array($sid_last))),
					"the id the login left behind carries no online row");
			});
		},
		// A letter outlives whichever account is purged, so the person reading the other half of
		// the thread is gone: the list names that counterpart instead of leaving the column blank
		"the mail list names a counterpart whose account was purged" => function () {
			// the whole list statement as one needle: its parts occur in the two count queries too,
			// and an assertion that any of them matches somewhere in the file proves nothing
			// the fallback wording is user-visible copy, so it is read out of the page rather than
			// restated here: what this case pins is that a fallback exists and is applied on both
			// sides of the join, not which phrase the site happens to use for it
			$src = bound_source("bbs/msg_read.php");
			assert_true(preg_match('/IFNULL\(nickname, \'([^\']+)\'\) AS nickname FROM bbs_msg LEFT JOIN user_pubinfo ON/',
				$src, $fallback) == 1, "the mail list falls back when the counterpart has no row");

			$gone_name = $fallback[1];
			assert_true($gone_name !== "", "and the fallback is a name, not an empty column");

			// the rest of the statement, as one needle: its parts occur in the two count queries
			// too, and an assertion that a fragment matches somewhere in the file proves nothing
			$statement = $fallback[0] . ' " . ($sent ? "toUID" : "fromUID") . " = user_pubinfo.UID WHERE " .'
				. ' ($sent ? "fromUID" : "toUID") . " = " . $_SESSION["BBS_uid"] . " AND "'
				. ' . ($sent ? "s_deleted" : "deleted") . " = 0 ORDER BY MID DESC LIMIT "';
			assert_contains($statement, $src,
				"the list falls back when the counterpart has no row, and still joins and filters by the viewer's side");

			bound_case(function (mysqli $db, array $seed) use ($gone_name) {
				bbs_q_exec($db, "INSERT INTO user_list(username, password, temp_password, enable, verified, p_login)
						VALUES('zzbindgone', MD5('pw123456'), '', 1, 1, 1)", array());
				$gone = (int) $db->insert_id;

				// bound_seed already gave the live account its public record, so only the nickname
				// and the doomed account's own row are added here
				bbs_q_exec($db, "UPDATE user_pubinfo SET nickname = 'zzbind-live' WHERE UID = ?", array($seed["uid"]));
				bbs_q_exec($db, "INSERT INTO user_pubinfo(UID, nickname, email, life) VALUES
						(?, 'zzbind-gone', 'zzbindgone@example.invalid', 100)", array($gone));

				// the purge takes the account and its own record with it, and leaves the letters
				bbs_q_exec($db, "DELETE FROM user_list WHERE UID = ?", array($gone));
				bbs_q_exec($db, "DELETE FROM user_pubinfo WHERE UID = ?", array($gone));

				bbs_q_exec($db, "INSERT INTO bbs_msg(fromUID, toUID, subject, content, type, send_dt, send_ip, new, deleted, s_deleted) VALUES
						(?, ?, '', 'zzbind-inbox', 'private', NOW(), '10.20.30.7', 1, 0, 0),
						(?, ?, '', 'zzbind-sent', 'private', NOW(), '10.20.30.8', 0, 0, 0),
						(?, ?, '', 'zzbind-self', 'private', NOW(), '10.20.30.6', 0, 0, 0)",
						array($gone, $seed["uid"], $seed["uid"], $gone, $seed["uid"], $seed["uid"]));

				$read = function (string $sql) use ($db, $seed) : array
				{
					return bbs_q_one($db, $sql, array($seed["uid"]));
				};

				$inbox = "SELECT bbs_msg.*, IFNULL(nickname, '$gone_name') AS nickname
						FROM bbs_msg LEFT JOIN user_pubinfo ON fromUID = user_pubinfo.UID
						WHERE toUID = ? AND content = 'zzbind-inbox' AND deleted = 0";
				$sent = "SELECT bbs_msg.*, IFNULL(nickname, '$gone_name') AS nickname
						FROM bbs_msg LEFT JOIN user_pubinfo ON toUID = user_pubinfo.UID
						WHERE fromUID = ? AND content = 'zzbind-sent' AND s_deleted = 0";
				$mine = "SELECT bbs_msg.*, IFNULL(nickname, '$gone_name') AS nickname
						FROM bbs_msg LEFT JOIN user_pubinfo ON toUID = user_pubinfo.UID
						WHERE fromUID = ? AND content = 'zzbind-self' AND s_deleted = 0";

				$row = $read($inbox);
				assert_same($gone_name, $row["nickname"], "a letter from a purged account says so");
				assert_same((string) $gone, $row["fromUID"], "and it still carries the id it came from");

				assert_same($gone_name, $read($sent)["nickname"],
					"a letter sent to a purged account says so in the 已发送 view");

				assert_same('zzbind-live', $read($mine)["nickname"],
					"while a counterpart that is still here keeps their own nickname");
			});
		},

		// last, because it ends the transaction every case above ran inside
		"the transaction is rolled back, so lbbs keeps the rows it had" => function () {
			$db = bound_db();

			$db->query("ROLLBACK");

			foreach (BOUND_TABLES as $table)
			{
				$after = (int) $db->query("SELECT COUNT(*) c FROM `$table`")->fetch_assoc()["c"];
				assert_same($GLOBALS["bound_baseline"][$table], $after, "row count of $table is unchanged");
			}

			foreach (array(
				"user_list" => "username LIKE '" . BOUND_MARK . "%'",
				"user_pubinfo" => "email LIKE '" . BOUND_MARK . "%'",
				"user_err_login_log" => "username LIKE 'zz\\'bind%' OR login_ip = '10.20.30.99'",
				"user_modify_email_verify" => "email LIKE '" . BOUND_MARK . "%'",
				"ex_dir" => "SID = 911",
				"user_online" => "SID LIKE 'zzbind%' OR SID = 'zz\\'bind-sid'",
				"bbs_article_op" => "AID IN (777901, 777903)",
			"bbs_msg" => "content LIKE 'zzbind%'",
			) as $table => $cond)
			{
				assert_same(0, (int) $db->query("SELECT COUNT(*) c FROM `$table` WHERE $cond")->fetch_assoc()["c"],
					"no seeded row survived in $table");
			}
		},
	);
