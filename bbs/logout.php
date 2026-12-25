<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";

	// +1 exp for every 5 minutes online since last logout
	// but at most 1 hour worth of exp can be gained in Web session
	$sql = "UPDATE user_pubinfo SET exp = exp + FLOOR(LEAST(TIMESTAMPDIFF(
			SECOND, GREATEST(last_login_dt, IF(last_logout_dt IS NULL, last_login_dt, last_logout_dt)), NOW()
			) / 60 / 5, 12)), last_logout_dt = NOW()
			WHERE UID = ?";
	try
	{
		bbs_q_exec($db_conn, $sql, array(intval($_SESSION["BBS_uid"])));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Update user_pubinfo error: ", $e->getMessage(), $e->sql));
		exit();
	}

	$sql = "DELETE FROM user_online WHERE SID = ?";
	try
	{
		bbs_q_exec($db_conn, $sql, array(session_sid()));
	}
	catch (BbsDbError $e)
	{
		echo (bbs_db_error_logged("Delete online user error: ", $e->getMessage(), $e->sql));
		exit();
	}

	mysqli_close($db_conn);

	session_unset();
	session_destroy();

	header("Location: index.php");
