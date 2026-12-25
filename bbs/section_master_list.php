<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		),
		"data" => array(
			"masters" => array(),
		),
	);

	$sql = "SELECT username, section_config.title, begin_dt, end_dt, major, last_login_dt
			FROM section_master INNER JOIN section_config ON section_master.SID = section_config.SID
			INNER JOIN user_list ON section_master.UID = user_list.UID
			INNER JOIN user_pubinfo ON section_master.UID = user_pubinfo.UID
			WHERE section_master.enable AND section_config.enable AND (NOW() BETWEEN begin_dt AND end_dt)
			ORDER BY user_list.UID, begin_dt, MID";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query data error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	while ($row = mysqli_fetch_array($rs))
	{
		array_push($result_set["data"]["masters"], array(
			"username" => $row["username"],
			"section_title" => $row["title"],
			"major" => $row["major"],
			"begin_dt" => (new DateTimeImmutable($row["begin_dt"]))->setTimezone($_SESSION["BBS_user_tz"])->format("Y年m月d日"),
			"end_dt" => (new DateTimeImmutable($row["end_dt"]))->setTimezone($_SESSION["BBS_user_tz"])->format("Y年m月d日"),
			"days_left" => (new DateTimeImmutable($row["last_login_dt"]))->diff(new DateTimeImmutable("now"))->days,
		));
	}
	mysqli_free_result($rs);

	mysqli_close($db_conn);

	// Output with theme view
	$theme_view_file = get_theme_file("view/section_master_list", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
