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

	// The attachment review queue has to show every file that is waiting, whatever became of the
	// account that uploaded it. A file nobody can see is a file nobody can approve or delete, and the
	// uploader is not the file's existence: an account can be purged, and a row can carry a UID that
	// was never an account at all.
	//
	// The board database is opened here to read only. Nothing in this file writes to it, and the
	// statement under test is taken from the shipped page rather than restated here, so changing the
	// page changes what is executed.

	chdir(BBS_DIR);

	require_once BBS_ROOT . "/lib/db_query.inc.php";
	require_once BBS_ROOT . "/lib/db_open.inc.php";
	require_once BBS_ROOT . "/conf/db_conn.conf.php";

	mysqli_report(MYSQLI_REPORT_OFF);

	const REVIEW_MARK = "（已升天用户）";
	const REVIEW_DB = "lbbs";
	const REVIEW_USER = "zzreview";

	function review_run(mysqli $db, string $sql)
	{
		$rs = $db->query($sql);
		if ($rs === false)
		{
			fail_test("the case statement failed: " . $db->error . " <= " . $sql);
		}

		return $rs;
	}

	// the schema a case may write to, checked the way the other lbbs cases check it
	function review_db() : mysqli
	{
		global $DB_hostname, $DB_username, $DB_password;

		$conn = @new mysqli($DB_hostname, $DB_username, $DB_password, REVIEW_DB);
		if ($conn->connect_errno)
		{
			skip_test("no " . REVIEW_DB . " test schema: " . $conn->connect_error);
		}

		if (REVIEW_DB != $conn->query("SELECT DATABASE()")->fetch_row()[0])
		{
			fail_test("the case connection is not on " . REVIEW_DB);
		}

		$conn->set_charset("utf8");

		return $conn;
	}

	// one account with a file waiting, and one file waiting whose UID matches no account; the
	// second is what a purged uploader leaves behind, and what an anomalous insert produced
	function review_seed(mysqli $db) : array
	{
		// a UID inside mediumint that no account owns, which is what a purged uploader leaves behind
		$gone_uid = 8388607;

		review_run($db, "DELETE FROM upload_file WHERE UID IN (SELECT UID FROM user_list WHERE username = '" .
			REVIEW_USER . "') OR UID = " . $gone_uid);
		review_run($db, "DELETE FROM user_list WHERE username = '" . REVIEW_USER . "'");

		$claimed = review_run($db, "SELECT count(*) FROM user_list WHERE UID = " . $gone_uid);
		$busy = intval($claimed->fetch_row()[0]);
		$claimed->free();

		if ($busy > 0)
		{
			fail_test("UID " . $gone_uid . " is taken by an account in the test schema; pick another");
		}

		review_run($db, "INSERT INTO user_list(username, password, temp_password, enable, verified, p_login) " .
			"VALUES('" . REVIEW_USER . "', MD5('pw123456'), '', 1, 1, 1)");

		$live_uid = intval($db->insert_id);

		review_run($db, "INSERT INTO upload_file(ref_AID, UID, size, filename, `check`, deny, deleted) " .
			"VALUES(1, $live_uid, 10, 'zzreview-live.gif', 0, 0, 0)");
		$live_aid = intval($db->insert_id);

		review_run($db, "INSERT INTO upload_file(ref_AID, UID, size, filename, `check`, deny, deleted) " .
			"VALUES(1, $gone_uid, 10, 'zzreview-gone.gif', 0, 0, 0)");
		$gone_aid = intval($db->insert_id);

		$orphans = review_run($db, "SELECT count(*) FROM upload_file LEFT JOIN user_list ON " .
			"upload_file.UID = user_list.UID WHERE upload_file.AID IN ($live_aid, $gone_aid) " .
			"AND user_list.UID IS NULL");
		$missing = intval($orphans->fetch_row()[0]);
		$orphans->free();

		assert_same(1, $missing, "exactly one of the two seeded files has no uploader account: $missing");

		return array("live_aid" => $live_aid, "gone_aid" => $gone_aid, "gone_uid" => $gone_uid);
	}


	function review_source() : string
	{
		$text = file_get_contents(BBS_ROOT . "/manage/upload_list.php");
		assert_true($text !== false, "manage/upload_list.php is readable");

		return $text;
	}

	// the query as the shipped page holds it, so the assertions below and the rows counted further
	// down are about the same statement
	function review_sql() : string
	{
		$text = review_source();

		$at = strpos($text, '$sql = "SELECT upload_file.*');
		assert_true($at !== false, "the review page keeps its query in a literal that starts as expected");

		$end = strpos($text, '";', $at);
		assert_true($end !== false, "and that literal still ends");

		$sql = substr($text, $at + strlen('$sql = "'), $end - $at - strlen('$sql = "'));

		assert_true(str_contains($sql, "FROM upload_file"), "the literal is the upload_file query: " . $sql);

		return $sql;
	}

	function review_rows(mysqli $db, string $sql) : array
	{
		$rs = mysqli_query($db, $sql);
		if ($rs == false)
		{
			fail_test("the review query did not run: " . mysqli_error($db));
		}

		$rows = array();

		while ($row = mysqli_fetch_assoc($rs))
		{
			array_push($rows, $row);
		}

		mysqli_free_result($rs);

		return $rows;
	}

	return array(
		// the shape of the join, read off the shipped page
		"the review list joins the uploader in from the left" => function () {
			$text = review_source();

			assert_contains("LEFT JOIN user_list ON upload_file.UID = user_list.UID", $text,
				"an uploader that is gone must not take the file out of the list");
			assert_true(stripos($text, "INNER JOIN user_list") === false,
				"and the inner join is not left behind anywhere in the page");
			assert_contains("IFNULL(username, '" . REVIEW_MARK . "') AS username", $text,
				"a missing uploader is named rather than printed blank");
		},

		// the property that matters: nothing waiting for review is hidden
		"every file waiting for review is listed" => function () {
			global $db_conn;

			$sql = review_sql();
			$rows = review_rows($db_conn, $sql);

			$waiting = mysqli_query($db_conn,
				"SELECT count(*) FROM upload_file WHERE `check` = 0 AND deleted = 0");
			assert_true($waiting != false, "the count of waiting files must run: " . mysqli_error($db_conn));

			$count = intval(mysqli_fetch_row($waiting)[0]);
			mysqli_free_result($waiting);

			assert_same($count, count($rows),
				"the queue lists every file that is waiting: $count waiting, " . count($rows) . " listed");

			$orphans = mysqli_query($db_conn,
				"SELECT count(*) FROM upload_file LEFT JOIN user_list ON upload_file.UID = user_list.UID " .
				"WHERE upload_file.`check` = 0 AND upload_file.deleted = 0 AND user_list.UID IS NULL");
			assert_true($orphans != false, "the orphan count must run: " . mysqli_error($db_conn));

			$missing = intval(mysqli_fetch_row($orphans)[0]);
			mysqli_free_result($orphans);

			if ($count == 0)
			{
				// nothing is waiting, so the two counts above agree without the join being asked to
				// prove anything - the shape of the join is still pinned by the case before this one
				skip_test("no file is waiting for review on this deployment");
			}

			$marked = 0;
			$detail = array();

			foreach ($rows as $row)
			{
				if ($row["username"] === REVIEW_MARK)
				{
					$marked++;
				}

				array_push($detail, "aid " . $row["AID"] . " of article " . $row["ref_AID"] .
					" by UID " . $row["UID"] . " as " . $row["username"]);
			}

			assert_same($missing, $marked,
				"every file whose uploader is gone is listed with the marker: $missing expected, " .
				$marked . " listed - " . implode("; ", $detail));

			assert_true(count($rows) > 0, "the queue is not empty: " . count($rows) . " waiting");
		},

		// a live queue can be empty, and then the counts above agree without the join being asked to
		// prove anything. The two shapes the queue has to survive are therefore seeded here: a file
		// whose uploader is an account, and a file whose uploader is not. They go into lbbs, the one
		// schema a case may write to, inside a transaction this case rolls back.
		"a seeded queue lists the file whose uploader is gone" => function () {
			$db = review_db();

			review_run($db, "SET autocommit=0");
			review_run($db, "BEGIN");

			$seed = review_seed($db);
			$rows = review_rows($db, review_sql());

			$found = array();

			foreach ($rows as $row)
			{
				$found[intval($row["AID"])] = $row["username"];
			}

			assert_true(isset($found[$seed["live_aid"]]), "the file of a living uploader is listed");
			assert_same(REVIEW_USER, $found[$seed["live_aid"]] ?? "", "under its own name");

			assert_true(isset($found[$seed["gone_aid"]]),
				"and the file whose uploader is no account is listed as well - this is the row an " .
				"inner join dropped, which is how the real queue went silent");
			assert_same(REVIEW_MARK, $found[$seed["gone_aid"]] ?? "", "named with the marker, not blank");

			review_run($db, "ROLLBACK");
			$db->close();
		},
	);
