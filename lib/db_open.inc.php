<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// bbs_q_exec below, and BbsDbError for the failure branch. The guard in that file
	// makes this cheap when a page has already required it.
	require_once __DIR__ . "/db_query.inc.php";

	include __DIR__ . "/../conf/db_conn.conf.php";

	function db_open($sql_charset = "utf8")
	{
		global $DB_hostname, $DB_username, $DB_password, $DB_database, $DB_session_timezone;

		mysqli_report(MYSQLI_REPORT_OFF);

		// An address that answers nothing used to hold the worker for the driver's own
		// connect timeout, measured at 60 s, and every request to a page makes the trip
		// again. The handle is built here instead of with the constructor because the
		// option has to be set before the connect.
		$mysqli = mysqli_init();
		$mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);

		if (!@$mysqli->real_connect($DB_hostname, $DB_username, $DB_password, $DB_database))
		{
			// The driver text names the account and the host it was tried on, so it
			// goes to the error log. The caller ends the request on the NULL return.
			error_log("bbs: Mysqli connection error: " . $mysqli->connect_error);
			return NULL;
		}

		$mysqli->set_charset($sql_charset);
		if ($mysqli->errno) {
			error_log("bbs: Set charset error: " . $mysqli->error);
		}

		if (isset($DB_session_timezone))
		{
			// The value comes from the configuration, but it still sits in a quoted
			// position, and a zone the server does not know is a reason to log rather
			// than to answer a page with driver text
			try
			{
				bbs_q_exec($mysqli, "SET time_zone = ?", array($DB_session_timezone));
			}
			catch (BbsDbError $e)
			{
				error_log("bbs: Set session time zone error: " . $e->getMessage());
			}
		}

		return $mysqli;
	}

	if (!isset($db_conn))
	{
		$db_conn = db_open();

		if ($db_conn == NULL)
		{
			exit();
		}
	}
