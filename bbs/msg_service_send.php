<?php
	require_once __DIR__ . "/bootstrap.inc.php";
	require_once __DIR__ . "/../lib/str_process.inc.php";
	require_once __DIR__ . "/check_sub.inc.php";

	$result_set = bbs_result_set();

	$uid = (isset($_POST["uid"]) ? intval($_POST["uid"]) : 0);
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

	$content = split_line($content, "", 256, 10);

	$bw_count = 0;
	$r_content = check_badwords($content, "****", $bw_count);
	if ($bw_count > 0)
	{
		bbs_fail($result_set, -1, "内容不符合要求");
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
			"INSERT INTO bbs_msg(fromUID, toUID, content, send_dt, send_ip) VALUES(?, ?, ?, NOW(), ?)",
			array($_SESSION["BBS_uid"], $uid, $content, client_addr()));
	}
	catch (BbsDbError $e)
	{
		bbs_fail_db($result_set, $err_prefix, $e);
	}

	bbs_json($result_set);
