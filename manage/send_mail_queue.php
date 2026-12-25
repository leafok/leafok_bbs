<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	// Batch job: must never be reachable over HTTP
	if (PHP_SAPI != "cli")
	{
		http_response_code(403);
		exit();
	}

	if (isset($_SERVER["argv"]))
	{
		chdir(dirname($_SERVER["argv"][0]));
	}

	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/common.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/send_mail.inc.php";

	if (send_mail_do($db_conn) < 0)
	{
		error_log("bbs: Send mail error");
		echo "Send mail error\n";
		mysqli_close($db_conn);
		exit(1);
	}

	mysqli_close($db_conn);
	exit(0);
