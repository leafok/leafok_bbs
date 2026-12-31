<?php
/*
 * SPDX-FileCopyrightText: 2001-2027 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	if (PHP_SAPI !== "cli")
	{
		http_response_code(404);
		exit();
	}

	// manage/db_cleanup.php ends an account's records with the account. This case holds the
	// list of what it covers, and runs those same statements on the lbbs schema, which is the
	// one database a case may write to. Nothing is committed: the connection opens a single
	// transaction that the last case rolls back, and each case rolls back to its own savepoint.
	//
	// The board database is opened only to read its schema, because that is the schema the
	// script runs against. No statement here writes to it.

	chdir(BBS_DIR);

	require_once BBS_ROOT . "/lib/db_query.inc.php";
	require_once BBS_ROOT . "/lib/db_open.inc.php";
	require_once BBS_ROOT . "/conf/db_conn.conf.php";

	const PURGE_DB = "lbbs";
	const PURGE_MARK = "zzpurge";

	mysqli_report(MYSQLI_REPORT_OFF);

	// What the script deletes, read out of the shipped file rather than restated here, so a
	// table dropped from the map fails instead of quietly narrowing the test
	function purge_source() : string
	{
		static $text = null;

		if ($text === null)
		{
			$read = file_get_contents(BBS_ROOT . "/manage/db_cleanup.php");
			assert_true($read !== false, "manage/db_cleanup.php is readable");
			$text = $read;
		}

		return $text;
	}

	function purge_flat(string $text) : string
	{
		return preg_replace('/\s+/', " ", $text);
	}

	function purge_map_of(string $text) : array
	{
		$head = '$user_db = array(';
		$at = strpos($text, $head);
		assert_true($at !== false, "the purge map is still built in manage/db_cleanup.php");

		$end = strpos($text, ");", $at);
		assert_true($end !== false, "and its literal still ends");

		$literal = substr($text, $at + strlen($head), $end - $at - strlen($head));

		$map = array();
		preg_match_all('/"([a-z_]+)"\s*=>\s*(array\([^)]*\)|"[A-Za-z_]+")/', $literal, $found, PREG_SET_ORDER);
		foreach ($found as $entry)
		{
			preg_match_all('/"([A-Za-z_]+)"/', $entry[2], $columns);
			$map[$entry[1]] = $columns[1];
		}

		assert_true(count($map) >= 13, "the map was parsed, not lost: " . count($map) . " tables");

		return $map;
	}

	function purge_map() : array
	{
		return purge_map_of(purge_source());
	}

	function purge_pairs(array $map) : array
	{
		$pairs = array();

		foreach ($map as $table => $columns)
		{
			foreach ((array) $columns as $column)
			{
				$pairs[] = "$table.$column";
			}
		}

		sort($pairs);

		return $pairs;
	}

	// The columns that are deliberately left behind, with the reason. A new account column in
	// the schema has to appear here or in the map, so the choice cannot be missed by accident.
	const PURGE_EXEMPT = array(
		// moderation and privilege history outlives the account on purpose: an appointment or a
		// ban is a record of what happened, not a grant that is still in force. 版主一览 and the
		// section settings list the current holders by joining user_list, so a row whose account
		// was purged shows up nowhere without anyone having to delete it
		"ban_user_list.UID", "ban_user_list.ban_UID", "ban_user_list.unban_UID",
		"section_master.UID", "admin_config.UID",
		// attributed to the article, not the author: the section retention path removes them
		"bbs.UID", "bbs.last_reply_UID", "upload_file.UID",
		// a letter belongs to both sides: each of them lets go by trashing it or by ceasing to
		// exist, and the nightly sweep takes it once both have let go and it is old
		"bbs_msg.fromUID", "bbs_msg.toUID",
		// audit trails that the nightly time based sweeps do eventually remove
		"bbs_article_op.UID", "user_login_log.UID", "section_config.set_UID", "user_life_log.set_UID",
		// expires on its own, keyed by session
		"user_online.UID",
	);

	function purge_schema_columns() : array
	{
		$found = array();

		foreach (bbs_q($GLOBALS["db_conn"], "SHOW TABLES") as $row)
		{
			$table = array_values($row)[0];

			foreach (bbs_q($GLOBALS["db_conn"], "SHOW COLUMNS FROM `$table`") as $column)
			{
				// the account reference is the column name suffix; user_err_login_log keys on
				// username instead and keeps its rows by design
				if (substr($column["Field"], -3) == "UID")
				{
					$found[] = $table . "." . $column["Field"];
				}
			}
		}

		sort($found);

		return $found;
	}

	function purge_db() : mysqli
	{
		static $db = null;

		if ($db == null)
		{
			global $DB_hostname, $DB_username, $DB_password;

			$conn = @new mysqli($DB_hostname, $DB_username, $DB_password, PURGE_DB);
			if ($conn->connect_errno)
			{
				skip_test("no " . PURGE_DB . " test schema: " . $conn->connect_error);
			}
			if (PURGE_DB != $conn->query("SELECT DATABASE()")->fetch_row()[0])
			{
				fail_test("the case connection is not on " . PURGE_DB);
			}

			$conn->set_charset("utf8");

			$GLOBALS["purge_baseline"] = array();
			// bbs_msg is no longer in the map, but the cases still write it, so it is baselined
			// by name
			foreach (array_merge(array_keys(purge_map()), array("bbs_msg")) as $table)
			{
				$GLOBALS["purge_baseline"][$table] =
					(int) $conn->query("SELECT COUNT(*) c FROM `$table`")->fetch_assoc()["c"];
			}

			$conn->query("SET autocommit=0");
			$conn->query("BEGIN");

			$db = $conn;
		}

		return $db;
	}

	function purge_run(mysqli $db, string $sql) : array
	{
		$rs = $db->query($sql);
		if ($rs === false)
		{
			fail_test("statement failed: " . $db->error . " | " . purge_flat($sql));
		}

		return is_bool($rs) ? array() : $rs->fetch_all(MYSQLI_ASSOC);
	}

	function purge_count(mysqli $db, string $table, string $column, int $uid) : int
	{
		return (int) purge_run($db, "SELECT count(*) AS c FROM `$table` WHERE `$column` = $uid")[0]["c"];
	}

	// Three accounts, because two invariants are in play. The first is the one being purged.
	// The second keeps a relation to it, which is what the fUID entry in the map exists to
	// remove. The third never touches the purged account at all, so every row of its own must
	// come through the purge untouched.
	function purge_seed(mysqli $db) : array
	{
		$ids = array();

		foreach (array("dying" => "d", "other" => "o", "clean" => "c") as $role => $short)
		{
			bbs_q_exec($db, "INSERT INTO user_list(username, password, temp_password, enable, verified, p_login, p_post, p_msg)
					VALUES(?, MD5(?), '', 1, 1, 1, 1, 1)", array(PURGE_MARK . $short, "pw123456"));
			$ids[$role] = (int) $db->insert_id;
		}

		bbs_q_exec($db, "INSERT INTO user_pubinfo(UID, nickname, email, life) VALUES
				(?, ?, ?, 100), (?, ?, ?, 100), (?, ?, ?, 100)",
			array($ids["dying"], PURGE_MARK . "nd", PURGE_MARK . "d@example.invalid",
				$ids["other"], PURGE_MARK . "no", PURGE_MARK . "o@example.invalid",
				$ids["clean"], PURGE_MARK . "nc", PURGE_MARK . "c@example.invalid"));

		bbs_q_exec($db, "INSERT INTO article_favorite(UID, AID) VALUES (?, 779001), (?, 779001)",
			array($ids["dying"], $ids["clean"]));

		// one message each way, one between the two accounts that stay, and one the purged
		// account sent to itself: that last one is the only letter with no reader left once the
		// account is gone, which is the case the unreachable sweep exists for
		bbs_q_exec($db, "INSERT INTO bbs_msg(fromUID, toUID, subject, content, type, send_dt, send_ip, new, deleted, s_deleted) VALUES
				(?, ?, '', 'zzpurge-out', 'private', SUBDATE(NOW(), INTERVAL 1 DAY), '10.20.30.1', 0, 0, 0),
				(?, ?, '', 'zzpurge-in', 'private', SUBDATE(NOW(), INTERVAL 1 DAY), '10.20.30.2', 0, 0, 0),
				(?, ?, '', 'zzpurge-keep', 'private', SUBDATE(NOW(), INTERVAL 1 DAY), '10.20.30.3', 0, 0, 0),
				(?, ?, '', 'zzpurge-self', 'private', SUBDATE(NOW(), INTERVAL 1 DAY), '10.20.30.4', 0, 0, 0)",
			array($ids["dying"], $ids["other"], $ids["other"], $ids["dying"],
				$ids["clean"], $ids["clean"], $ids["dying"], $ids["dying"]));

		// two rows pointing at the purged account from either side, the relation from the
		// purged account to a survivor, and one row that touches neither
		bbs_q_exec($db, "INSERT INTO friend_list(UID, fUID) VALUES (?, ?), (?, ?), (?, ?), (?, ?)",
			array($ids["dying"], $ids["other"], $ids["other"], $ids["dying"],
				$ids["dying"], $ids["dying"], $ids["clean"], $ids["clean"]));

		bbs_q_exec($db, "INSERT INTO section_favorite(UID, SID) VALUES (?, 911), (?, 912)",
			array($ids["dying"], $ids["clean"]));
		bbs_q_exec($db, "INSERT INTO user_nickname(UID, nickname, begin_dt) VALUES
				(?, ?, '2026-11-01 08:00:00'), (?, ?, '2026-11-01 08:00:00')",
			array($ids["dying"], PURGE_MARK . "nd1", $ids["clean"], PURGE_MARK . "nc1"));
		bbs_q_exec($db, "INSERT INTO user_modify_log(UID, modify_dt, modify_ip, complete) VALUES
				(?, '2026-11-01 08:00:00', '10.20.30.1', 1), (?, '2026-11-01 08:00:00', '10.20.30.2', 1)",
			array($ids["dying"], $ids["clean"]));
		bbs_q_exec($db, "INSERT INTO user_reginfo(UID, name, signup_dt, signup_ip) VALUES
				(?, 'dying', '2026-11-01 08:00:00', '10.20.30.1'),
				(?, 'clean', '2026-11-01 08:00:00', '10.20.30.2')", array($ids["dying"], $ids["clean"]));
		bbs_q_exec($db, "INSERT INTO user_score(UID, score, last_exp, exp_left) VALUES (?, 9, 0, 0), (?, 9, 0, 0)",
			array($ids["dying"], $ids["clean"]));
		bbs_q_exec($db, "INSERT INTO user_score_log(UID, score_change, reason, dt) VALUES
				(?, 5, 'test', '2026-11-01 08:00:00'), (?, 5, 'test', '2026-11-01 08:00:00')",
			array($ids["dying"], $ids["clean"]));
		bbs_q_exec($db, "INSERT INTO user_modify_email_verify(UID, email, verify_code, complete, dt, ip) VALUES
				(?, ?, 'zzpurgevc1', 0, '2026-11-01 08:00:00', '10.20.30.1'),
				(?, ?, 'zzpurgevc2', 0, '2026-11-01 08:00:00', '10.20.30.2')",
			array($ids["dying"], PURGE_MARK . "d@example.invalid", $ids["clean"], PURGE_MARK . "c@example.invalid"));
		bbs_q_exec($db, "INSERT INTO view_article_log(AID, UID, dt) VALUES
				(779101, ?, '2026-11-01 08:00:00'), (779103, ?, '2026-11-01 08:00:00')",
			array($ids["dying"], $ids["clean"]));
		// set_UID is the one who made the change, and stays when that account is gone; here it
		// is the survivor in both rows so only the account column is under test
		bbs_q_exec($db, "INSERT INTO user_life_log(UID, set_UID, life, dt, ip) VALUES
				(?, ?, 100, '2026-11-01 08:00:00', '10.20.30.1'),
				(?, ?, 100, '2026-11-01 08:00:00', '10.20.30.2')",
			array($ids["dying"], $ids["clean"], $ids["clean"], $ids["clean"]));
		bbs_q_exec($db, "INSERT INTO send_pass_log(UID, dt, ip) VALUES
				(?, '2026-11-01 08:00:00', '10.20.30.1'), (?, '2026-11-01 08:00:00', '10.20.30.2')",
			array($ids["dying"], $ids["clean"]));

		return $ids;
	}

	// The statement the script builds, with the sentinel the script puts in the list so an
	// empty purge can never match a row
	function purge_delete(string $table, string $column, string $uid_list_str) : string
	{
		assert_contains('DELETE FROM $table WHERE $column IN ($uid_list_str)', purge_source(),
			"the purge still builds its delete from the mapped table and column");

		return "DELETE FROM `$table` WHERE `$column` IN ($uid_list_str)";
	}

	function purge_mail_retention() : int
	{
		static $retention = null;
		if ($retention !== null)
		{
			return $retention;
		}

		// lib/common.inc.php assigns at file scope, so including it from here would either keep
		// its defaults out of the case's reach, or re-run the site config over the copy the
		// runner already loaded. Read the one number back out of a process of its own.
		$code = "chdir(" . var_export(BBS_DIR, true) . ");"
			. "include " . var_export(BBS_ROOT . "/lib/common.inc.php", true) . ";"
			. 'echo $BBS_user_msg_retention;';

		$out = array();
		exec(escapeshellarg(PHP_BINARY) . " -r " . escapeshellarg($code) . " 2>&1", $out);

		$text = trim(implode("", $out));
		assert_true(preg_match("/^[1-9][0-9]*$/", $text) == 1,
			"the retention knob reads back as a day count, got: " . $text);

		$retention = (int) $text;

		return $retention;
	}

	// The sweep, taken out of the shipped file rather than restated, with only the retention knob
	// filled in. Running the page's own text is what lets the matrix below say that a particular
	// clause has teeth instead of only that the text is still there.
	function purge_mail_sweep() : string
	{
		$src = purge_source();
		$head = '"DELETE bbs_msg FROM bbs_msg';
		$at = strpos($src, $head);
		assert_true($at !== false, "the letter sweep is still built in manage/db_cleanup.php");

		$end = strpos($src, '";', $at);
		assert_true($end !== false, "and its literal still ends");

		// the page's own text, so a clause removed from it changes what the matrix measures
		$sql = substr($src, $at + 1, $end - $at - 1);

		assert_contains('LEFT JOIN user_list AS sender', $sql, "a side is released when its account is gone");
		assert_contains('LEFT JOIN user_list AS recipient', $sql, "on both sides of the letter");
		assert_contains('$BBS_user_msg_retention', $sql, "the sweep is keyed on the retention knob");
		assert_not_contains("bbs_msg.new", $sql, "whether a letter was read is not a claim, so it is not in the rule");

		// it has to run after the purge, or an account this same pass deleted still looks live
		$purge = strpos($src, 'foreach($user_db as $table => $columns)');
		assert_true($purge !== false && $at > $purge, "and the sweep runs after the purge, not before it");

		return str_replace('$BBS_user_msg_retention', (string) purge_mail_retention(), $sql);
	}

	function purge_case(callable $fn) : void
	{
		$db = purge_db();

		purge_run($db, "SAVEPOINT case_start");
		try
		{
			$fn($db, purge_seed($db));
		}
		finally
		{
			purge_run($db, "ROLLBACK TO SAVEPOINT case_start");
		}
	}

	return array(
		// The denominator this whole case rests on: every account reference in the schema is
		// either deleted with the account or excused here, by name
		"every account column in the schema is purged or excused" => function () {
			$purged = purge_pairs(purge_map());
			$excused = PURGE_EXEMPT;
			sort($excused);

			$expected = $purged;
			foreach ($excused as $pair)
			{
				array_push($expected, $pair);
			}
			sort($expected);

			$actual = purge_schema_columns();

			assert_true(count($actual) >= 25, "the schema scan found the account columns: " . count($actual));
			assert_same(array(), array_diff($actual, $expected),
				"account columns neither purged nor excused: " . implode(", ", array_diff($actual, $expected)));
			assert_same(array(), array_diff($expected, $actual),
				"purged or excused columns the schema no longer has: " . implode(", ", array_diff($expected, $actual)));
			assert_same(array(), array_intersect($purged, $excused),
				"no column is both deleted and excused: " . implode(", ", array_intersect($purged, $excused)));

			assert_same(15, count($purged), "the map covers fifteen references");

			// The comparison has to be able to miss something for the green above to mean
			// anything, so the map is parsed once with a table taken out
			$broken = purge_pairs(purge_map_of(str_replace('"friend_list" => array("UID", "fUID"),',
				"", purge_source())));

			assert_same(array("friend_list.UID", "friend_list.fUID"),
				array_values(array_diff($purged, $broken)), "removing a table from the map does change the comparison");
		},
		// The two log tables have no time based sweep anywhere in the script, so without these
		// entries the rows of an account that was purged stayed in the database forever
		"the reset and lifetime logs go with the account they describe" => function () {
			$map = purge_map();

			assert_same(array("UID"), $map["user_life_log"], "the lifetime log is purged by its account column");
			assert_same(array("UID"), $map["send_pass_log"], "and so is the password reset log");
			assert_same(array("UID", "fUID"), $map["friend_list"],
				"the friend relation is purged from both sides, because either side can name the account");

			// The letter table is the one table the map must not carry: purging either side of
			// a letter would erase mail the other side still lists in bbs/msg_read.php
			assert_true(!isset($map["bbs_msg"]),
				"bbs_msg is not purged by either of its account columns");

			// the sweep itself: its text, its place after the purge, and each of its three clauses
			purge_mail_sweep();

			// Without the cast the loop hands an array to the statement and the column name
			// becomes the word Array
			assert_contains('foreach ((array) $columns as $column)', purge_flat(purge_source()),
				"the loop flattens a table that names several columns");
			assert_contains('echo (bbs_db_error_logged("Delete $table.$column error: ", mysqli_error($db_conn)));',
				purge_source(), "and a failure still says which column of which table it was");

			// The id list the deletes are keyed on begins with a value no account can hold, and
			// the whole block is skipped unless something real was added to it. Either one on
			// its own is what keeps an empty purge from becoming a delete of every row.
			assert_contains('$uid_list = array(-1);', purge_source(), "the id list starts on a value no account has");
			assert_contains('if (count($uid_list) > 1)', purge_source(), "and the purge runs only once an account is in it");
			assert_contains('$uid_list_str = implode(",", $uid_list);', purge_source(),
				"the statement list is that same list");
		},
		"the purge deletes what the map names and nothing else" => function () {
			purge_case(function (mysqli $db, array $ids) {
				$dying = $ids["dying"];
				$clean = $ids["clean"];
				$map = purge_map();

				$before = array();
				foreach ($map as $table => $columns)
				{
					foreach ($columns as $column)
					{
						$before["$table.$column"] = array(
							"dying" => purge_count($db, $table, $column, $dying),
							"clean" => purge_count($db, $table, $column, $clean),
						);
					}
				}

				foreach ($before as $pair => $counts)
				{
					assert_true($counts["dying"] > 0, "$pair has a row of the account being purged");
					assert_true($counts["clean"] > 0, "$pair has a row that must survive it");
				}

				$uid_list_str = implode(",", array(-1, $dying));

				foreach ($map as $table => $columns)
				{
					foreach ((array) $columns as $column)
					{
						purge_run($db, purge_delete($table, $column, $uid_list_str));
					}
				}

				foreach ($map as $table => $columns)
				{
					foreach ($columns as $column)
					{
						assert_same(0, purge_count($db, $table, $column, $dying),
							"$table.$column kept no row of the purged account");
						assert_same($before["$table.$column"]["clean"], purge_count($db, $table, $column, $clean),
							"$table.$column left the account that never touched it alone");
					}
				}

				// The fUID entry is the one a single column per table cannot express: this row
				// names the purged account on the far side of the relation only
				assert_same(0, (int) purge_run($db, "SELECT count(*) AS c FROM friend_list
					WHERE UID = " . (int) $ids["other"] . " AND fUID = " . $dying)[0]["c"],
					"a friendship seen from the other side is dropped too");

				// bbs_msg is not in the map at all: a letter outlives whichever account goes,
				// on either side of it, so all four seeded rows still stand here
				assert_same(3, (int) purge_run($db, "SELECT count(*) AS c FROM bbs_msg
					WHERE fromUID = $dying OR toUID = $dying")[0]["c"],
					"the purge leaves every letter naming the account where it was");

				// and the sweep leaves them too: nobody on either side put any of them in the trash
				purge_run($db, purge_mail_sweep());

				assert_same(3, (int) purge_run($db, "SELECT count(*) AS c FROM bbs_msg
					WHERE fromUID = $dying OR toUID = $dying")[0]["c"],
					"a letter whose readers are gone is still not the sweep's to take");
				assert_same(1, (int) purge_run($db, "SELECT count(*) AS c FROM bbs_msg
					WHERE content = 'zzpurge-keep'")[0]["c"],
					"and the bystanders are untouched by both statements");

				assert_same(0, purge_count($db, "user_list", "UID", $dying), "the account row itself is gone");
				assert_same(1, purge_count($db, "user_list", "UID", $ids["other"]),
					"while the account that only knew it is intact");
				assert_same(1, purge_count($db, "user_list", "UID", $clean), "and so is the bystander");
			});
		},
		// The whole release table. A side lets go of a letter by trashing it, or by no longer
		// existing; the letter goes when both sides have let go and it is past the retention age.
		// Read state is not part of it - an unread letter both parties threw away is gone either way.
		"a letter goes only when each side has let go of it, and not one claim sooner" => function () {
			purge_case(function (mysqli $db, array $ids) {
				$retention = purge_mail_retention();
				$aged = (int) $retention + 30;
				$alive = $ids["other"];
				$gone = $ids["dying"];

				// tag => from, to, new, deleted, s_deleted, aged, kept
				$table = array(
					"both-trashed-read" => array($alive, $alive, 0, 1, 1, true, false),
					"both-trashed-unread" => array($alive, $alive, 1, 1, 1, true, false),
					"recipient-trashed-only" => array($alive, $alive, 0, 1, 0, true, true),
					"sender-trashed-only" => array($alive, $alive, 0, 0, 1, true, true),
					"neither-trashed" => array($alive, $alive, 0, 0, 0, true, true),
					"both-trashed-inside-window" => array($alive, $alive, 0, 1, 1, false, true),
					"recipient-gone-sender-trashed" => array($alive, $gone, 1, 0, 1, true, false),
					"recipient-gone-sender-kept" => array($alive, $gone, 0, 0, 0, true, true),
					"sender-gone-recipient-trashed" => array($gone, $alive, 1, 1, 0, true, false),
					"sender-gone-recipient-kept" => array($gone, $alive, 0, 0, 0, true, true),
					"both-gone-nobody-trashed" => array($gone, $gone, 1, 0, 0, true, false),
				);

				foreach ($table as $tag => $row)
				{
					list($from, $to, $new, $deleted, $s_deleted, $aged_row) = $row;
					$days = $aged_row ? $aged : 1;

					bbs_q_exec($db, "INSERT INTO bbs_msg(fromUID, toUID, subject, content, type, send_dt, send_ip, new, deleted, s_deleted)
							VALUES(?, ?, '', ?, 'private', SUBDATE(NOW(), INTERVAL $days DAY), '10.20.30.9', ?, ?, ?)",
							array($from, $to, $tag, $new, $deleted, $s_deleted));
					assert_same(1, (int) bbs_q_value($db, "SELECT COUNT(*) FROM bbs_msg WHERE content = ?", array($tag)),
						"$tag is seeded, so the sweep below measures it");
				}

				// the accounts the "gone" rows name stop existing, which is what the purge does
				bbs_q_exec($db, "DELETE FROM user_list WHERE UID = ?", array($gone));
				assert_same(0, (int) bbs_q_value($db, "SELECT COUNT(*) FROM user_list WHERE UID = ?", array($gone)),
					"the account some letters still name is gone");

				purge_run($db, purge_mail_sweep());

				foreach ($table as $tag => $row)
				{
					$left = (int) bbs_q_value($db, "SELECT COUNT(*) FROM bbs_msg WHERE content = ?", array($tag));
					$want = $row[6] ? 1 : 0;

					assert_same($want, $left, $row[6]
						? "$tag keeps a claim or sits inside the window, so the sweep must leave it"
						: "$tag is released by both sides and aged, so the sweep takes it");
				}
			});
		},
		// last, because it ends the transaction the cases above ran inside
		"the transaction is rolled back, so lbbs keeps the rows it had" => function () {
			$db = purge_db();

			$db->query("ROLLBACK");

			foreach ($GLOBALS["purge_baseline"] as $table => $before)
			{
				$after = (int) $db->query("SELECT COUNT(*) c FROM `$table`")->fetch_assoc()["c"];
				assert_same($before, $after, "row count of $table is unchanged");
			}

			foreach (array("user_list" => "username", "user_pubinfo" => "email", "bbs_msg" => "content")
				as $table => $column)
			{
				assert_same(0, (int) $db->query("SELECT COUNT(*) c FROM `$table` WHERE $column LIKE '" .
					PURGE_MARK . "%'")->fetch_assoc()["c"], "no seeded row survived in $table");
			}
		},
	);
