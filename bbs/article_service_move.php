<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/../lib/db_query.inc.php";
	require_once __DIR__ . "/../lib/db_open.inc.php";
	require_once __DIR__ . "/article_op.inc.php";
	require_once __DIR__ . "/session_init.inc.php";
	require_once __DIR__ . "/../lib/origin.inc.php";
	bbs_guard_write_origin();

	$data = json_decode(file_get_contents("php://input"), true);

	$id = (isset($data["id"]) ? intval($data["id"]) : 0);
	$sid_set = (isset($data["sid"]) ? intval($data["sid"]) : 0);

	$result_set = array(
		"return" => array(
			"code" => 0,
			"message" => "",
			"errorFields" => array(),
		)
	);

	header("Content-Type:application/json; charset=utf-8");

	if (!isset($_SESSION["BBS_uid"]) || $_SESSION["BBS_uid"] == 0)
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有登录";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Begin transaction
	$rs = mysqli_query($db_conn, "SET autocommit=0");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$rs = mysqli_query($db_conn, "BEGIN");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Check topic
	$sql = "SELECT UID, SID, excerption FROM bbs
			WHERE AID = $id AND TID = 0 AND visible FOR UPDATE";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query article error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$uid = $row["UID"];
		$sid = $row["SID"];
		$excerption = $row["excerption"];
	}
	else
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "文章不存在";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}
	mysqli_free_result($rs);

	if ($sid_set <= 0 || $sid_set == $sid)
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "未选择版块";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Check section
	$sql = "SELECT title FROM section_config WHERE SID = $sid_set AND enable";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Query section error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	if ($row = mysqli_fetch_array($rs))
	{
		$section_title = $row["title"];
	}
	else
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "版块不存在";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}
	mysqli_free_result($rs);

	if ($excerption ||
		!$_SESSION["BBS_priv"]->checkpriv($sid_set, S_POST) ||
		!$_SESSION["BBS_priv"]->checkpriv($sid, S_POST | S_MAN_S))
	{
		$result_set["return"]["code"] = -1;
		$result_set["return"]["message"] = "没有权限";

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	$sql = "UPDATE bbs SET old_SID = $sid, SID = $sid_set WHERE AID = $id OR TID = $id";

	$rs = mysqli_query($db_conn, $sql);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Move article error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Subtract exp
	$rs = user_exp_change($uid, -10, $db_conn);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Change exp error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Send alarm message
	$msg_content = "您所发表的[article $id]$id" .
		"[/url]号文章，与所在版块主题不符，现已被移至“" . $section_title . "”版块。" .
		"[align right]执行人：[user " . $_SESSION["BBS_uid"] . "]" .
		$_SESSION["BBS_username"] . "[/user][/align]";

	try
	{
		bbs_q_exec($db_conn, "INSERT INTO bbs_msg(fromUID, toUID, subject, content, type, send_dt, send_ip)
				VALUES(?, ?, '', ?, 'sysop', NOW(), ?)",
			array(intval($BBS_sys_uid), intval($uid), $msg_content, client_addr()));
	}
	catch (BbsDbError $e)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Insert msg error: ", $e->getMessage(), $e->sql);

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	//Add log
	$rs = article_op_log($id, $_SESSION["BBS_uid"], "T", client_addr(), $db_conn);
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Add log error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	// Commit transaction
	$rs = mysqli_query($db_conn, "COMMIT");
	if ($rs == false)
	{
		$result_set["return"]["code"] = -2;
		$result_set["return"]["message"] = bbs_db_error_logged("Mysqli error: ", mysqli_error($db_conn));

		mysqli_close($db_conn);
		exit(json_encode($result_set));
	}

	mysqli_close($db_conn);
	exit(json_encode($result_set));
