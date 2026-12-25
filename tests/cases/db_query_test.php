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

	// ../conf/db_conn.conf.php is resolved from the working directory
	chdir(BBS_DIR);

	require_once BBS_ROOT . "/lib/db_open.inc.php";
	require_once BBS_ROOT . "/lib/db_query.inc.php";

	// Reads only: the one statement that changes anything runs on a temporary
	// table, which belongs to this connection and disappears with it
	function db_query_conn() : mysqli
	{
		static $conn = null;

		if ($conn == null)
		{
			$conn = db_open();
		}

		return $conn;
	}

	return array(
		"bbs_q returns the same rows as the same statement without parameters" => function () {
			$db = db_query_conn();

			$text = array();
			$rs = mysqli_query($db, "SELECT AID, title FROM bbs WHERE SID = 4 AND TID = 0 ORDER BY AID LIMIT 5");
			while ($rs != false && $row = mysqli_fetch_array($rs, MYSQLI_ASSOC))
			{
				array_push($text, $row["AID"] . "|" . $row["title"]);
			}
			if ($rs != false)
			{
				mysqli_free_result($rs);
			}

			$bound = array();
			foreach (bbs_q($db, "SELECT AID, title FROM bbs WHERE SID = ? AND TID = 0 ORDER BY AID LIMIT 5", array(4)) as $row)
			{
				array_push($bound, $row["AID"] . "|" . $row["title"]);
			}

			assert_same($text, $bound, "the rows are identical");
			assert_true(count($bound) > 0, "the sample section has articles to compare");

			// get_result() would report AID with the column's own type, while the text
			// protocol these statements replace always yielded strings. bbs_q keeps the
			// old shape because the values reach json_encode and string comparisons.
			$typed = bbs_q($db, "SELECT AID FROM bbs WHERE SID = ? ORDER BY AID LIMIT 1", array(4));
			$plain = mysqli_fetch_array(mysqli_query($db,
				"SELECT AID FROM bbs WHERE SID = 4 ORDER BY AID LIMIT 1"), MYSQLI_ASSOC);

			assert_same($plain["AID"], $typed[0]["AID"], "an integer column keeps the text protocol's string type");
			assert_true(is_string($typed[0]["AID"]), "the value is a string, not an int");
		},
		"bbs_q_value reads the first column of the first row" => function () {
			$db = db_query_conn();

			$count = bbs_q_value($db, "SELECT count(*) FROM bbs WHERE SID = ?", array(4));
			$plain = mysqli_fetch_array(mysqli_query($db, "SELECT count(*) AS c FROM bbs WHERE SID = 4"))["c"];

			assert_same((string) $plain, (string) $count, "the count matches the unparameterized one");
		},
		"an empty result is an empty list, a null row and a null value" => function () {
			$db = db_query_conn();

			// No article can have a negative section id
			assert_same(array(), bbs_q($db, "SELECT AID FROM bbs WHERE SID = ?", array(-1)),
				"no rows comes back as an empty array");
			assert_same(null, bbs_q_one($db, "SELECT AID FROM bbs WHERE SID = ?", array(-1)),
				"no row comes back as null");
			assert_same(null, bbs_q_value($db, "SELECT AID FROM bbs WHERE SID = ?", array(-1)),
				"no value comes back as null");
		},
		"bbs_q_one returns the first row" => function () {
			$db = db_query_conn();

			$row = bbs_q_one($db, "SELECT SID, title FROM bbs WHERE SID = ? AND TID = 0 ORDER BY AID LIMIT 2", array(4));

			assert_true(is_array($row), "a row is returned");
			assert_same(array("SID", "title"), array_keys($row), "only the requested columns come back");
		},
		"a quote in a parameter is data, not syntax" => function () {
			$db = db_query_conn();

			// Interpolated, this would have closed the string literal and matched
			// every row of the table
			$rows = bbs_q($db, "SELECT AID FROM bbs WHERE title LIKE ?", array("%' OR 1=1 --%"));

			assert_same(array(), $rows, "the injection shaped pattern matches no title");
		},
		"a failed statement raises BbsDbError and keeps the statement out of the message" => function () {
			$db = db_query_conn();
			$sql = "SELECT * FROM this_table_does_not_exist WHERE SID = ?";

			try
			{
				bbs_q($db, $sql, array(1));
				fail_test("a missing table must raise");
			}
			catch (BbsDbError $e)
			{
				assert_true($e->getMessage() !== "", "the driver error is reported");
				assert_not_contains("SELECT", $e->getMessage(), "the statement is not in the client visible message");
				assert_same($sql, $e->sql, "the statement is kept for the log");
			}
		},
		"a mismatched parameter count is an error, not a fatal" => function () {
			$db = db_query_conn();

			try
			{
				bbs_q($db, "SELECT AID FROM bbs WHERE SID = ?", array());
				fail_test("a missing parameter must raise");
			}
			catch (BbsDbError $e)
			{
				assert_contains("Wrong number of parameters", $e->getMessage(), "reported as a driver failure");
			}
		},
		"a value the driver cannot bind is refused" => function () {
			$db = db_query_conn();

			// The driver would render these as the text "Array" or "Object id #n",
			// so the statement would match nothing instead of saying it was asked
			// wrongly
			foreach (array("array" => array(1), "object" => new stdClass()) as $kind => $param)
			{
				try
				{
					bbs_q($db, "SELECT AID FROM bbs WHERE SID = ?", array($param));
					fail_test("an unbindable " . $kind . " must raise");
				}
				catch (BbsDbError $e)
				{
					assert_contains("Unsupported parameter type: " . $kind, $e->getMessage(),
						"the " . $kind . " is named in the failure");
				}
			}
		},
		"bbs_q_exec reports affected rows and the inserted id" => function () {
			$db = db_query_conn();

			bbs_q_exec($db, "CREATE TEMPORARY TABLE bbs_q_test (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, tag VARCHAR(20))");

			try
			{
				assert_same(1, bbs_q_exec($db, "INSERT INTO bbs_q_test (tag) VALUES (?)", array("first")),
					"an insert reports the row it added");
				assert_same(1, bbs_insert_id($db), "the auto increment id is reported");

				assert_same(2, bbs_q_exec($db, "INSERT INTO bbs_q_test (tag) VALUES (?), (?)", array("a", "b")),
					"a multi row insert reports both rows");
				assert_same(3, bbs_q_exec($db, "UPDATE bbs_q_test SET tag = ?", array("all")),
					"an update reports the rows it changed");
				assert_same(0, bbs_q_exec($db, "UPDATE bbs_q_test SET tag = ? WHERE id = ?", array("none", 999)),
					"an update that matches nothing reports zero");
				assert_same(3, bbs_q_exec($db, "DELETE FROM bbs_q_test WHERE id > ?", array(0)),
					"a delete reports the rows it removed");
			}
			finally
			{
				bbs_q_exec($db, "DROP TEMPORARY TABLE bbs_q_test");
			}
		},
		"a float parameter is bound as a number" => function () {
			$db = db_query_conn();

			assert_same("1.5", (string) bbs_q_value($db, "SELECT ? AS v", array(1.5)),
				"a float survives the type mapping");
			assert_same("7", (string) bbs_q_value($db, "SELECT ? AS v", array(7)),
				"an int survives the type mapping");
			assert_same("x'y", (string) bbs_q_value($db, "SELECT ? AS v", array("x'y")),
				"a string with a quote comes back unchanged");
			assert_same("1", bbs_q_value($db, "SELECT 1 = ?", array(true)),
				"a flag binds as the number the column holds");
			assert_same("1", bbs_q_value($db, "SELECT ? IS NULL", array(null)),
				"an absent value stays absent instead of becoming an empty string");
		},
		// The batch jobs report on stdout, which cron redirects; what they must never
		// carry there is the driver text
		"bbs_cli_db_error prints the step and sends the driver text to the log" => function () {
			$db = db_query_conn();

			$log = tempnam(sys_get_temp_dir(), "bbs_cli_log_");
			$previous = ini_set("error_log", $log);

			$stdout = "";
			try
			{
				// A failing statement, the same shape the batch scripts hit: the table
				// name is what must not reach stdout
				mysqli_query($db, "SELECT * FROM this_table_does_not_exist");

				ob_start();
				bbs_cli_db_error("Query section error: ", $db);
				$stdout = (string) ob_get_clean();
			}
			finally
			{
				ini_set("error_log", $previous === false ? "" : $previous);
			}

			assert_same("Query section error\n", $stdout, "stdout carries the step alone");
			assert_not_contains("this_table_does_not_exist", $stdout, "the table name is not printed");
			assert_not_contains("Mysqli", $stdout, "no driver wording is printed");

			$logged = (string) file_get_contents($log);
			unlink($log);

			assert_contains("bbs: Query section error:", $logged, "the log line names the step");
			assert_contains("doesn", $logged, "and keeps the driver text for the operator");
		},
		// Opening the connection is the one place that used to answer the client with what
		// the server said. The text names the account it was tried on, so the invariant is
		// that nothing is printed at all, in every failure shape.
		"a connection that fails says nothing to the client and everything to the log" => function () {
			$text = (string) file_get_contents(BBS_ROOT . "/lib/db_open.inc.php");

			// The file connects as it is included, so the copy under test keeps the
			// function and drops that block
			$cut = strpos($text, 'if (!isset($db_conn))');
			assert_true($cut !== false, "the copy is cut where the connect-on-include block begins");

			$copy = str_replace('__DIR__ . "/db_query.inc.php"', var_export(BBS_ROOT . "/lib/db_query.inc.php", true), $text);
			$copy = str_replace('__DIR__ . "/../conf/db_conn.conf.php"', var_export(BBS_ROOT . "/conf/db_conn.conf.php", true), $copy);

			$probe = tempnam(sys_get_temp_dir(), "db_open_probe_");
			$log = tempnam(sys_get_temp_dir(), "db_open_log_");
			assert_true($probe !== false && file_put_contents($probe, $copy) !== false, "the copy was written");

			$cases = array(
				"absent user" => 'global $DB_username; $DB_username = "bbs_no_such_user_zz";',
				"absent database" => 'global $DB_database; $DB_database = "zz_no_such_db_zz";',
				// a zone the server refuses, which is the branch that used to echo
				"unknown time zone" => 'global $DB_session_timezone; $DB_session_timezone = "zz/not_a_zone";',
				// TEST-NET-1 answers nothing, which is the shape that used to hold the
				// worker for the driver's own connect timeout, measured at 60 s here. A
				// network that refuses the address outright makes this case cheap rather
				// than wrong, and the shape case is what keeps the option in place.
				"unreachable host" => 'global $DB_hostname; $DB_hostname = "192.0.2.1";',
			);

			foreach ($cases as $name => $override)
			{
				// A fresh process per case: the globals are read inside the function and
				// one failed connection must not carry into the next shape
				$code = 'require ' . var_export($probe, true) . '; ' . $override .
					' ini_set("error_log", ' . var_export($log, true) . '); $c = db_open();';

				$out = array();
				$status = 0;
				$started = microtime(true);
				exec("timeout 20 " . escapeshellarg(PHP_BINARY) . " -r " . escapeshellarg($code) . " 2>/dev/null", $out, $status);
				$elapsed = microtime(true) - $started;

				assert_same(0, $status, $name . ": the probe ends on its own: " . $status);
				assert_true($elapsed < 15, $name . ": the probe ends inside its budget: " . round($elapsed, 1) . " s");

				// Only the byte count, never the body: what used to be printed names the
				// account the connection was attempted with
				assert_same(0, strlen(implode("\n", $out)), $name . ": nothing reaches the client");
			}

			$logged = (string) file_get_contents($log);
			unlink($probe);
			unlink($log);

			assert_contains("bbs: Mysqli connection error:", $logged, "the refused connection is logged with what the server said");
			assert_contains("bbs: Set session time zone error:", $logged, "and so is the zone the server does not know");
			assert_not_contains("Mysqli error:", $logged, "the old wording is gone from the layer");
		},
		// Unbounded, the wait is the driver's own connect timeout, measured here at 60 s
		// against an address that answers nothing, and every request to the site queues.
		"the connection bounds how long establishing it may take" => function () {
			$flat = (string) preg_replace('/\s+/', " ", (string) file_get_contents(BBS_ROOT . "/lib/db_open.inc.php"));

			$option = '/->options\s*\(\s*MYSQLI_OPT_CONNECT_TIMEOUT\s*,\s*(\d+)\s*\)/';
			$connect = '/->real_connect\s*\(/';

			// The shape this file carried before, so both patterns are known to be able to
			// miss a handle that was opened without an option
			$old = '$mysqli = @new mysqli($DB_hostname, $DB_username, $DB_password, $DB_database);';
			assert_same(0, preg_match($option, $old, $unused), "a bare constructor carries no timeout");
			assert_same(0, preg_match($connect, $old, $unused), "and has no separate connect to be ordered against");

			assert_same(1, preg_match($option, $flat, $found, PREG_OFFSET_CAPTURE), "the connect timeout is set");
			$seconds = (int) $found[1][0];
			assert_true($seconds > 0 && $seconds <= 10, "and stays inside a page budget: " . $seconds);

			// An option handed to the handle after it connected does nothing at all
			preg_match($connect, $flat, $at, PREG_OFFSET_CAPTURE);
			assert_true($at[0][1] > $found[0][1], "the option is applied before the connect, not after");
		},
		// The layer is the only door. A page that opens its own connection would sit out
		// the unbounded wait whatever this file does, so the count of doors is pinned.
		"no application file opens a connection beside the layer" => function () {
			$hits = array();
			$scanned = 0;

			// www/ is left out with the other ignored paths: a connection opened there is real, but
			// it is not code this repository ships, so it cannot be pinned from a checkout
			foreach (array("bbs", "lib", "manage", "scripts", "stat", "export_xml", "gen_ex") as $dir)
			{
				if (!is_dir(BBS_ROOT . "/" . $dir))
				{
					continue;
				}

				foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BBS_ROOT . "/" . $dir)) as $fi)
				{
					if ($fi->isDir() || strcasecmp(substr($fi->getFilename(), -4), ".php") != 0)
					{
						continue;
					}

					$scanned++;
					if ($fi->getPathname() == BBS_ROOT . "/lib/db_open.inc.php")
					{
						continue;
					}

					if (preg_match('/new\s+mysqli\s*\(|mysqli_connect\s*\(|mysqli_init\s*\(/', (string) file_get_contents($fi->getPathname())))
					{
						$hits[] = substr($fi->getPathname(), strlen(BBS_ROOT) + 1);
					}
				}
			}

			assert_true($scanned > 140, "the scan covers the application sources: " . $scanned . " files");
			assert_same(array(), $hits, "connections opened outside the layer: " . implode(", ", $hits));
		},
		"the session time zone travels as a parameter and not as built text" => function () {
			$db = db_query_conn();
			$wanted = $GLOBALS["DB_session_timezone"] ?? "";

			assert_true(is_string($wanted) && $wanted !== "", "the configuration names a session zone");
			assert_same(0, strcasecmp((string) bbs_q_value($db, "SELECT @@session.time_zone AS tz"), (string) $wanted),
				"and the connected session runs in it");

			$built = '/SET time_zone = \x27" *\./';
			$bound = '/SET time_zone = \?/';

			// The shape the file carried before, so the pattern is known to be able to fail
			$old = '$mysqli->query("SET time_zone = \'" . $DB_session_timezone . "\'");';
			assert_same(1, preg_match($built, $old, $unused), "a value built into the quoted position is detected");
			assert_same(0, preg_match($bound, $old, $unused), "and it is not mistaken for a placeholder");

			$flat = (string) preg_replace('/\s+/', " ", (string) file_get_contents(BBS_ROOT . "/lib/db_open.inc.php"));

			assert_same(0, preg_match($built, $flat, $unused), "the layer builds no value into that position");
			assert_same(1, preg_match($bound, $flat, $unused), "the statement keeps a placeholder there");
		},
	);
