<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/theme.inc.php";

	force_login();

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	$upload_limit = 0;
	$upload_used = 0;
	$files = array();

	$sql = "SELECT upload_limit FROM user_pubinfo WHERE UID = " . $_SESSION["BBS_uid"];
	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query upload limit error: ", mysqli_error($db_conn));
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$upload_limit = $row["upload_limit"];
	}
	mysqli_free_result($rs);

	$sql = "SELECT * FROM upload_file WHERE UID = " . $_SESSION["BBS_uid"] .
			" AND deleted = 0 ORDER BY AID DESC";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query upload file error: ", mysqli_error($db_conn));
		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	while ($row = mysqli_fetch_array($rs))
	{
		$upload_used += $row["size"];

		$files[] = array(
			"aid" => $row["AID"],
			"filename" => $row["filename"],
			"size" => $row["size"],
			"checked" => $row["check"],
			"denied" => $row["deny"],
		);
	}
	mysqli_free_result($rs);

	mysqli_close($db_conn);

	$result_set["data"] = array(
		"files" => $files,
		"free_mb" => round(($upload_limit - $upload_used) / 1024 / 1024, 1),
		"total_mb" => round($upload_limit / 1024 / 1024, 1),
	);

	// Output with theme view
	$theme_view_file = get_theme_file("view/upload_manage", $_SESSION["BBS_theme_name"]);
	if ($theme_view_file == null)
	{
		exit(json_encode($result_set)); // Output data in Json
	}
	include $theme_view_file;
