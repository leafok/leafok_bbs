<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	$data = json_decode(file_get_contents("php://input"), true);

	$sent = (isset($data["sent"]) && $data["sent"] == "1");
	$msg_id = (isset($data["delete_msg_id"]) && is_array($data["delete_msg_id"]) ? $data["delete_msg_id"] : array());

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	header("Content-Type:application/json; charset=utf-8");

	if ($_SESSION["BBS_uid"] == 0)
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有登录";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$msg_id_list = array(-1);
	foreach($msg_id as $mid)
	{
		array_push($msg_id_list, intval($mid));
	}

	if (count($msg_id_list) == 1)
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有选中信件";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}
	else
	{
		$sql = "UPDATE bbs_msg SET " . ($sent ? "s_deleted" : "deleted") . " = 1 WHERE MID IN (" .
				implode(",", $msg_id_list) .
				") AND " . ($sent ? "fromUID" : "toUID") . " = " . $_SESSION["BBS_uid"] .
				" AND " . ($sent ? "s_deleted" : "deleted") . " = 0";

		$rs = mysqli_query($db_conn, $sql);
		if ($rs == false)
		{
			$result_set["return"]["code"] = -2;
			$result_set["return"]["message"] = bbs_db_error_logged("Delete message error: ", mysqli_error($db_conn));

			mysqli_close($db_conn);
			exit(json_encode($result_set));
		}
	}

	mysqli_close($db_conn);
	exit(json_encode($result_set));
