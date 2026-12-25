<?php
/*
 * SPDX-FileCopyrightText: 2001-2026 Ling YE <leaflet@leafok.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
	require_once __DIR__ . "/bootstrap.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/check_sub.inc.php";

	$result_set = bbs_result_set();

	$uid = (isset($_POST["uid"]) ? intval($_POST["uid"]) : 0);
	$subject = (isset($_POST["subject"]) && is_string($_POST["subject"]) ? trim($_POST["subject"]) : "");
	$content = (isset($_POST["content"]) ? $_POST["content"] : "");

	// Keeps the message each step used to report for a driver failure
	$err_prefix = "Query user error: ";

	bbs_check_write_origin($result_set);

	// Validate input data
	if ($_SESSION["BBS_uid"] == 0)
	{
		bbs_fail($result_set, -1, "没有登录");
	}

	if (!$_SESSION["BBS_priv"]->checkpriv(0, S_MSG) || $uid == $BBS_sys_uid)
	{
		bbs_fail($result_set, -1, "没有权限");
	}

	$err_msg = "";
	$r_subject = split_line($subject, "", $BBS_subject_width_limit, 1);
	if ($subject != $r_subject)
	{
		$err_msg = "主题超长已截断";
		array_push($result_set["return"]["errorFields"], array(
			"id" => "subject",
			"errMsg" => "超长已截断",
			"updateValue" => $r_subject,
		));
	}

	$bw_count = 0;
	$r_subject = check_badwords($subject, "****", $bw_count);
	if ($bw_count > 0)
	{
		$err_msg = "主题不符合要求";
		array_push($result_set["return"]["errorFields"], array(
			"id" => "subject",
			"errMsg" => "已过滤",
			"updateValue" => $r_subject,
		));
	}

	$content = str_replace("\r\n", "\n", $content);
	$r_content = split_line($content, "", $BBS_content_width_limit, $BBS_content_line_limit);
	if ($content != $r_content)
	{
		$err_msg = "内容超长已截断";
		array_push($result_set["return"]["errorFields"], array(
			"id" => "content",
			"errMsg" => "超长已截断",
			"updateValue" => $r_content,
		));
	}

	$bw_count = 0;
	$r_content = check_badwords($content, "****", $bw_count);
	if ($bw_count > 0)
	{
		$err_msg = "内容不符合要求";
		array_push($result_set["return"]["errorFields"], array(
			"id" => "content",
			"errMsg" => "已过滤",
			"updateValue" => $r_content,
		));
	}

	if ($err_msg != "")
	{
		bbs_fail($result_set, -1, $err_msg);
	}

	try
	{
		// The recipient has to exist before anything is written
		if (bbs_q_value($db_conn, "SELECT UID FROM user_list WHERE UID = ?", array($uid)) === null)
		{
			bbs_fail($result_set, -1, "用户不存在");
		}

		$err_prefix = "Insert msg error: ";
		bbs_q_exec($db_conn,
			"INSERT INTO bbs_msg(fromUID, toUID, subject, content, type, send_dt, send_ip) VALUES(?, ?, ?, ?, 'private', NOW(), ?)",
			array($_SESSION["BBS_uid"], $uid, $subject, $content, client_addr()));
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, $err_prefix, $e);
	}

	bbs_json($result_set);
