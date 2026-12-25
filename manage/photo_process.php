<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	require_once __DIR__ . "/../bbs/session_init.inc.php";

	force_login();

	// A moderated photo is a write, so it arrives from the list page as a form
	bbs_guard_write();

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		),
	);

	$p_id = (isset($_POST["p_id"]) ? intval($_POST["p_id"]) : 0);
	$enable = (isset($_POST["enable"]) && $_POST["enable"] == "1");

	if (!$_SESSION["BBS_priv"]->checklevel(P_ADMIN_M | P_ADMIN_S))
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有权限";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($enable)
	{
		$sql = "UPDATE user_pubinfo SET photo_enable = 1 WHERE UID = $p_id
				AND photo = 999 AND photo_enable = 0 AND photo_ext <> ''";
	}
	else
	{
		$sql = "UPDATE user_pubinfo SET photo_ext = '' WHERE UID = $p_id
				AND photo = 999 AND photo_enable = 0 AND photo_ext <> ''";
	}

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Update photo error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	mysqli_close($db_conn);

	header("Location: photo_list.php");
