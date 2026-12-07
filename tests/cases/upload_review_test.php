<?php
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
	);
