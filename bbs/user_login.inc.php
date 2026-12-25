<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
require_once __DIR__ . "/../lib/db_query.inc.php";
require_once __DIR__ . "/../lib/common.inc.php";
require_once __DIR__ . "/user_priv.inc.php";

function load_user_info($uid, $db_conn)
{
	global $BBS_life_immortal;
	global $BBS_timezone;

	$sql = "SELECT life, upload_limit, UNIX_TIMESTAMP(last_login_dt) AS last_login_dt, user_timezone
			FROM user_pubinfo WHERE UID = $uid";
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		echo (bbs_db_error_logged("Read data error: ", mysqli_error($db_conn)));
		exit();
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$life = $row["life"];
		$last_login_dt = $row["last_login_dt"];
		$_SESSION["BBS_user_tz"] = new DateTimeZone($row["user_timezone"] != "" ? $row["user_timezone"] : $BBS_timezone);
	}
	else
	{
		mysqli_free_result($rs);
		return (-1); //Data not found
	}

	// Free the result set before any early return so no read is left open
	mysqli_free_result($rs);

	if (!in_array($life, $BBS_life_immortal) &&
		time() - $last_login_dt > 60 * 60 * 24 * $life)
	{
		return (-3); //Dead
	}

	$_SESSION["BBS_priv"]->loadpriv($uid, $db_conn);

	$stat = stat(__DIR__ . "/doc/eula.txt");
	if ($stat !== false)
	{
		$BBS_eula_tm = $stat["mtime"];
	}
	else
	{
		$BBS_eula_tm = 0;
	}

	if ($last_login_dt < $BBS_eula_tm)
	{
		return (-2); //require update agreement first
	}

	return 0;
}
